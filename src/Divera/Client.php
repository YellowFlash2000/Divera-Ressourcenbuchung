<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Divera;

use App\Time;

defined('APP_ROOT') or exit;

/**
 * Ruft Termine bei Divera 24/7 ab (GET /api/v2/events?accesskey=…) und bereitet sie für die Anzeige auf.
 *
 * Sicherheit: nur HTTPS, nur Hosts unter divera247.com, keine Weiterleitungen, Zeit- und Größenbegrenzung. Der Zugangsschlüssel
 * steht nur in der Abrufadresse (so verlangt es Divera), wird nirgends protokolliert und aus jeder Fehlermeldung entfernt.
 * Es werden nur die Felder übernommen, die für die Anzeige nötig sind; Personenangaben (Autor, Empfänger, Rückmeldungen) nicht.
 */
final class Client
{
    public const TIMEOUT = 8;
    public const MAX_BYTES = 2097152;
    public const MAX_EVENTS = 2000;

    public static function validHost(string $host): bool
    {
        return strlen($host) <= 100 && (bool)preg_match('/^(?:[a-z0-9-]+\.)*divera247\.com$/i', $host);
    }

    /**
     * @param ?callable(string):array{status:int,body:string,error:string,truncated:bool} $transport nur für Tests
     * @return array{ok:bool,error:string,status:int,events:list<array<string,mixed>>,stats:array<string,int>}
     */
    public static function fetch(string $host, string $key, bool $withText, ?callable $transport = null): array
    {
        $fail = static fn(string $e, int $status = 0): array => ['ok' => false, 'error' => $e, 'status' => $status, 'events' => [], 'stats' => []];
        if (!self::validHost($host)) {
            return $fail('Der Divera-Server muss zu divera247.com gehören.');
        }
        if ($key === '' || strlen($key) > 200 || preg_match('/\s/', $key)) {
            return $fail('Es ist kein gültiger Zugangsschlüssel hinterlegt.');
        }
        if ($transport === null && !function_exists('curl_init')) {
            return $fail('Die PHP-Erweiterung cURL fehlt, Divera kann nicht abgerufen werden.');
        }
        $url = 'https://' . strtolower($host) . '/api/v2/events?accesskey=' . rawurlencode($key);
        $res = $transport !== null ? $transport($url) : self::http($url);
        $mask = static fn(string $s): string => str_replace([$key, rawurlencode($key)], '***', $s);

        if ($res['error'] !== '') {
            return $fail('Verbindung zu Divera fehlgeschlagen: ' . mb_substr($mask($res['error']), 0, 200));
        }
        if ($res['truncated']) {
            return $fail('Die Antwort von Divera ist größer als ' . intdiv(self::MAX_BYTES, 1048576) . ' MB und wurde nicht verarbeitet.', $res['status']);
        }
        $status = $res['status'];
        if ($status === 401 || $status === 403) {
            return $fail('Divera lehnt den Zugangsschlüssel ab (HTTP ' . $status . '). Bitte Schlüssel und Rechte des Divera-Benutzers prüfen.', $status);
        }
        if ($status === 404) {
            return $fail('Divera kennt diese Adresse nicht (HTTP 404). Bitte den Divera-Server prüfen.', $status);
        }
        if ($status === 429) {
            return $fail('Divera begrenzt die Abrufe (HTTP 429). Die Anwendung versucht es später erneut.', $status);
        }
        if ($status >= 300) {
            return $fail('Divera antwortet mit einem Fehler (HTTP ' . $status . ').', $status);
        }
        $parsed = self::parse($res['body'], $withText);
        $parsed['status'] = $status;
        return $parsed;
    }

    /**
     * Wandelt die JSON-Antwort in Termine um. Fehlerhafte Einträge werden übersprungen und gezählt, nicht gemeldet.
     *
     * @return array{ok:bool,error:string,status:int,events:list<array<string,mixed>>,stats:array<string,int>}
     */
    public static function parse(string $body, bool $withText): array
    {
        $empty = ['total' => 0, 'used' => 0, 'deleted' => 0, 'archived' => 0, 'invalid' => 0, 'hidden' => 0, 'fullday' => 0];
        $json = json_decode($body, true);
        if (!is_array($json) || !isset($json['data']) || !is_array($json['data']) || ($json['success'] ?? true) === false) {
            return ['ok' => false, 'error' => 'Die Antwort von Divera hat ein unerwartetes Format.', 'status' => 0, 'events' => [], 'stats' => $empty];
        }
        $items = $json['data']['items'] ?? null;   // fehlt die Liste ganz, ist die Antwort unbrauchbar (die alten Termine bleiben dann stehen)
        if (!is_array($items)) {
            return ['ok' => false, 'error' => 'Die Antwort von Divera enthält keine Terminliste.', 'status' => 0, 'events' => [], 'stats' => $empty];
        }
        $stats = $empty;
        $events = [];
        foreach ($items as $key => $it) {
            $stats['total']++;
            if (!is_array($it)) {
                $stats['invalid']++;
                continue;
            }
            if (!empty($it['deleted'])) {
                $stats['deleted']++;
                continue;
            }
            if (!empty($it['archive'])) {
                $stats['archived']++;
                continue;
            }
            $id = $it['id'] ?? $key;
            $title = is_string($it['title'] ?? null) ? trim((string)preg_replace('/\s+/u', ' ', $it['title'])) : '';
            $start = $it['start'] ?? null;
            $end = $it['end'] ?? $start;
            if (!is_numeric($id) || (int)$id <= 0 || $title === '' || !is_numeric($start) || (int)$start <= 0 || !is_numeric($end) || isset($events[(int)$id])) {
                $stats['invalid']++;
                continue;
            }
            $fullday = !empty($it['fullday']);
            [$startsAt, $endsAt] = self::times((int)$start, (int)$end, $fullday);
            if (!empty($it['hidden'])) {
                $stats['hidden']++;   // Bedeutung unklar: wird gezählt, aber nicht ausgewertet
            }
            if ($fullday) {
                $stats['fullday']++;
            }
            $text = $withText && is_string($it['text'] ?? null) ? trim(str_replace("\r", '', $it['text'])) : '';
            $addr = is_string($it['address'] ?? null) ? trim((string)preg_replace('/\s+/u', ' ', $it['address'])) : '';
            $events[(int)$id] = [
                'id'          => (int)$id,
                'title'       => mb_substr($title, 0, 200),
                'description' => $text === '' ? null : mb_substr($text, 0, 1000),
                'address'     => $addr === '' ? null : mb_substr($addr, 0, 200),
                'starts_at'   => $startsAt,
                'ends_at'     => $endsAt,
                'all_day'     => $fullday ? 1 : 0,
            ];
            $stats['used']++;
            if (count($events) >= self::MAX_EVENTS) {
                break;
            }
        }
        return ['ok' => true, 'error' => '', 'status' => 0, 'events' => array_values($events), 'stats' => $stats];
    }

    /**
     * Unix-Zeiten (UTC) in unsere Speicherform. Ganztägig heißt bei uns: 00:00 Uhr des ersten Tages bis 00:00 Uhr nach dem letzten
     * Tag. Ein Ende genau um Mitternacht gilt als „bis einschließlich Vortag“, jede andere Uhrzeit als letzter Tag.
     *
     * @return array{0:string,1:string}
     */
    public static function times(int $start, int $end, bool $fullday): array
    {
        $startsAt = gmdate('Y-m-d H:i:s', $start);
        $endsAt = gmdate('Y-m-d H:i:s', $end);
        if ($fullday) {
            $s = Time::toLocal($startsAt);
            $e = Time::toLocal($endsAt);
            if ($s !== null && $e !== null) {
                $first = $s->format('Y-m-d');
                $last = $e->format('H:i:s') === '00:00:00' ? Time::addDays($e->format('Y-m-d'), -1) : $e->format('Y-m-d');
                if ($last < $first) {
                    $last = $first;
                }
                return [Time::localToUtc($first) ?? $startsAt, Time::localToUtc(Time::addDays($last, 1)) ?? $endsAt];
            }
        }
        if ($endsAt <= $startsAt) {
            $endsAt = gmdate('Y-m-d H:i:s', $start + 1800);
        }
        return [$startsAt, $endsAt];
    }

    /** @return array{status:int,body:string,error:string,truncated:bool} */
    private static function http(string $url): array
    {
        $r = ['status' => 0, 'body' => '', 'error' => '', 'truncated' => false];
        $buf = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => 'Ressourcenbuchung',
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_WRITEFUNCTION  => static function ($c, string $chunk) use (&$buf, &$r): int {
                $buf .= $chunk;
                if (strlen($buf) > self::MAX_BYTES) {
                    $r['truncated'] = true;
                    return 0;
                }
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $r['status'] = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($ok === false && !$r['truncated']) {
            $r['error'] = curl_error($ch) . ' (Code ' . curl_errno($ch) . ')';
        }
        curl_close($ch);
        $r['body'] = $r['truncated'] ? '' : $buf;
        return $r;
    }
}
