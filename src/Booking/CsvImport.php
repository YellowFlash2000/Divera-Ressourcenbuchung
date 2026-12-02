<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Booking;

use App\Db;
use App\Time;
use App\Validate;

defined('APP_ROOT') or exit;

/** CSV-Import bestehender Buchungen (nur für Admins): Einlesen mit Vorschau, danach Speichern. */
final class CsvImport
{
    public const MAX_BYTES = 1048576;
    public const MAX_ROWS = 500;

    public const TEMPLATE = "Datum;Beginn;Ende;Zweck;Ressourcen;Enddatum\r\n"
        . "18.11.2026;19:00;21:30;Übungsdienst;Schulungsraum+LF 20;\r\n"
        . "19.11.2026;ganztägig;;TÜV;MTW;\r\n"
        . "20.11.2026;18:00;10:00;Zeltlager-Aufbau;Fahrzeughalle;21.11.2026\r\n";

    /**
     * Liest den Dateiinhalt und prüft jede Zeile (ohne zu speichern).
     *
     * @return array{fatal:?string,delimiter:string,rows:list<array<string,mixed>>}
     */
    public static function parse(string $content, ?int $now = null): array
    {
        $now ??= time();
        $out = ['fatal' => null, 'delimiter' => ';', 'rows' => []];
        if (strlen($content) > self::MAX_BYTES) {
            return ['fatal' => 'Die Datei ist größer als 1 MB.'] + $out;
        }
        $content = (string)preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $content = str_replace("\0", '', $content);
        $firstLine = strtok(ltrim($content), "\n") ?: '';
        $counts = [';' => substr_count($firstLine, ';'), ',' => substr_count($firstLine, ','), "\t" => substr_count($firstLine, "\t")];
        arsort($counts);
        $delim = (string)array_key_first($counts);
        $out['delimiter'] = $delim;

        $h = fopen('php://temp', 'r+');
        fwrite($h, $content);
        rewind($h);
        $header = null;
        $records = [];
        $line = 0;
        while (($rec = fgetcsv($h, 0, $delim, '"', '')) !== false) {
            $line++;
            if ($rec === [null] || $rec === [] || trim(implode('', array_map('strval', $rec))) === '') {
                continue;
            }
            if ($header === null) {
                $header = $rec;
                continue;
            }
            $records[] = [$line, $rec];
            if (count($records) > self::MAX_ROWS) {
                fclose($h);
                return ['fatal' => 'Die Datei enthält mehr als ' . self::MAX_ROWS . ' Zeilen.'] + $out;
            }
        }
        fclose($h);
        if ($header === null) {
            return ['fatal' => 'Die Datei ist leer.'] + $out;
        }

        $cols = [];
        foreach ($header as $i => $name) {
            $key = strtr(mb_strtolower(trim((string)$name)), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
            $key = match ($key) {
                'datum' => 'date', 'beginn', 'start' => 'start', 'ende' => 'end', 'zweck' => 'purpose',
                'ressourcen', 'ressource' => 'resources', 'enddatum' => 'end_date', default => '',
            };
            if ($key !== '' && !isset($cols[$key])) {
                $cols[$key] = $i;
            }
        }
        $missing = array_diff(['date', 'start', 'end', 'purpose', 'resources'], array_keys($cols));
        if ($missing !== []) {
            $names = ['date' => 'Datum', 'start' => 'Beginn', 'end' => 'Ende', 'purpose' => 'Zweck', 'resources' => 'Ressourcen'];
            return ['fatal' => 'In der ersten Zeile fehlen die Spalten: ' . implode(', ', array_map(static fn($k) => $names[$k], $missing)) . '.'] + $out;
        }

        $lookup = self::resourceLookup();
        $accepted = [];
        foreach ($records as [$line, $rec]) {
            $get = static fn(string $k): string => isset($cols[$k]) ? trim((string)($rec[$cols[$k]] ?? '')) : '';
            $row = self::parseRow($line, $get, $lookup, $now);
            if ($row['status'] === 'ready') {
                $row = self::checkConflicts($row, $accepted);
                if ($row['status'] === 'ready') {
                    $accepted[] = $row;
                }
            }
            $out['rows'][] = $row;
        }
        return $out;
    }

    /** @return array<string,array{id:int,active:bool,name:string}> */
    private static function resourceLookup(): array
    {
        $byCode = [];
        $byName = [];
        foreach (Db::all('SELECT id, name, short_code, active FROM resources') as $r) {
            $entry = ['id' => (int)$r['id'], 'active' => (int)$r['active'] === 1, 'name' => (string)$r['name']];
            if ($r['short_code'] !== null && $r['short_code'] !== '') {
                $byCode[mb_strtolower((string)$r['short_code'])] = $entry;
            }
            $byName[mb_strtolower(Validate::collapse((string)$r['name']))] = $entry;
        }
        return ['code' => $byCode, 'name' => $byName];
    }

    /** @return array<string,mixed> */
    private static function parseRow(int $line, callable $get, array $lookup, int $now): array
    {
        $row = ['line' => $line, 'status' => 'error', 'message' => '', 'purpose' => Validate::collapse($get('purpose')), 'all_day' => false,
            'start' => '', 'end' => '', 'resource_ids' => [], 'resource_names' => [], 'conflict' => ''];
        $err = static function (string $m) use (&$row): array {
            $row['message'] = $m;
            return $row;
        };

        $date = Form::date($get('date'));
        if ($date === '') {
            return $err('Datum ungültig (erwartet TT.MM.JJJJ oder JJJJ-MM-TT).');
        }
        $endDate = $get('end_date') === '' ? $date : Form::date($get('end_date'));
        if ($endDate === '') {
            return $err('Enddatum ungültig.');
        }
        if ($row['purpose'] === '' || mb_strlen($row['purpose']) > 150 || preg_match('/[\x00-\x1F\x7F]/u', $row['purpose'])) {
            return $err('Zweck fehlt oder ist länger als 150 Zeichen.');
        }

        $startRaw = mb_strtolower($get('start'));
        $allDay = in_array($startRaw, ['ganztägig', 'ganztaegig', 'ganztags'], true);
        $row['all_day'] = $allDay;
        if ($allDay) {
            $start = Time::localToUtc($date, '00:00');
            $end = Time::localToUtc(Time::addDays($endDate, 1), '00:00');
            if (Time::daysBetween($date, $endDate) < 0) {
                return $err('Das Enddatum liegt vor dem Datum.');
            }
        } else {
            $st = self::time($get('start'));
            $en = self::time($get('end'));
            if ($st === null || $en === null) {
                return $err('Beginn und Ende müssen im 30-Minuten-Raster liegen (z. B. 19:00 oder 19:30), oder Beginn „ganztägig“.');
            }
            $start = Time::localToUtc($date, $st);
            $end = Time::localToUtc($endDate, $en);
        }
        if ($start === null || $end === null || $end <= $start) {
            return $err('Das Ende muss nach dem Beginn liegen.');
        }
        $row['start'] = $start;
        $row['end'] = $end;

        $ids = [];
        $names = [];
        foreach (explode('+', $get('resources')) as $part) {
            $part = Validate::collapse($part);
            if ($part === '') {
                continue;
            }
            $key = mb_strtolower($part);
            $hit = $lookup['code'][$key] ?? $lookup['name'][$key] ?? null;
            if ($hit === null) {
                return $err('Unbekannte Ressource: „' . $part . '“.');
            }
            if (!$hit['active']) {
                return $err('Die Ressource „' . $hit['name'] . '“ ist deaktiviert.');
            }
            $ids[$hit['id']] = $hit['id'];
            $names[$hit['id']] = $hit['name'];
        }
        if ($ids === []) {
            return $err('Keine Ressource angegeben.');
        }
        $row['resource_ids'] = array_values($ids);
        $row['resource_names'] = array_values($names);

        if ($end <= gmdate('Y-m-d H:i:s', $now)) {
            $row['status'] = 'past';
            $row['message'] = 'Liegt in der Vergangenheit und wird übersprungen.';
            return $row;
        }
        $row['status'] = 'ready';
        return $row;
    }

    private static function time(string $raw): ?string
    {
        $raw = trim($raw);
        if (preg_match('/^(\d{1,2}):(\d{2})(:00)?$/', $raw, $m)) {
            $raw = sprintf('%02d:%s', (int)$m[1], $m[2]);
        }
        return Time::onGrid($raw) ? $raw : null;
    }

    /** @param list<array<string,mixed>> $accepted @return array<string,mixed> */
    private static function checkConflicts(array $row, array $accepted): array
    {
        $db = Repository::conflicts($row['resource_ids'], $row['start'], $row['end']);
        if ($db !== []) {
            $c = $db[0];
            $row['status'] = 'conflict';
            $row['message'] = 'Konflikt mit bestehender Buchung: ' . $c['resource_name'] . ', „' . $c['purpose'] . '“, ' . Planner::describe((string)$c['starts_at'], (string)$c['ends_at'], (int)$c['all_day'] === 1, true) . '.';
            return $row;
        }
        foreach ($accepted as $a) {
            if ($a['start'] < $row['end'] && $a['end'] > $row['start'] && array_intersect($a['resource_ids'], $row['resource_ids']) !== []) {
                $row['status'] = 'conflict';
                $row['message'] = 'Konflikt mit Zeile ' . $a['line'] . ' dieser Datei („' . $a['purpose'] . '“).';
                return $row;
            }
        }
        return $row;
    }

    /**
     * Speichert die bereiten Zeilen. Jede Zeile wird mit denselben Sperren und Prüfungen wie eine normale Buchung angelegt.
     *
     * @param list<array<string,mixed>> $rows
     * @param string $mode 'skip' (Konfliktzeilen überspringen) oder 'abort' (nichts importieren, wenn Konflikte vorhanden sind)
     * @return array{aborted:bool,created:int,conflicts:int,errors:int,past:int}
     */
    public static function run(array $rows, string $mode, int $adminId): array
    {
        $count = static fn(string $s): int => count(array_filter($rows, static fn(array $r): bool => $r['status'] === $s));
        $res = ['aborted' => false, 'created' => 0, 'conflicts' => $count('conflict'), 'errors' => $count('error'), 'past' => $count('past')];
        if ($mode === 'abort' && $res['conflicts'] > 0) {
            $res['aborted'] = true;
            return $res;
        }
        foreach ($rows as $r) {
            if ($r['status'] !== 'ready') {
                continue;
            }
            $x = Service::create(
                ['token_hash' => null, 'name' => null, 'email' => null, 'recurrence' => null, 'user_id' => $adminId],
                (string)$r['purpose'], (bool)$r['all_day'], [['date' => '', 'start' => $r['start'], 'end' => $r['end']]], $r['resource_ids'], 'strict'
            );
            if ($x['ok']) {
                $res['created']++;
            } else {
                $res['conflicts']++;
            }
        }
        return $res;
    }
}
