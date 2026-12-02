<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Booking;

use App\Db;
use App\Time;

defined('APP_ROOT') or exit;

/**
 * Schreibende Vorgänge: Anlegen, Ändern, Löschen von Terminen.
 *
 * Prüfung und Speichern laufen in einer Transaktion. Zuerst werden die betroffenen Ressourcen in aufsteigender
 * ID-Reihenfolge gesperrt (SELECT … FOR UPDATE), dann wird geprüft und eingefügt. So können zwei gleichzeitige
 * Buchungen dieselbe Ressource nicht beide bekommen und es gibt keine Verklemmungen.
 *
 * Modi: 'strict' = alles oder nichts, 'skip' = nur freie Termine einer Serie buchen,
 *       'override' = Admin: kollidierende Ressourcen bei bestehenden Terminen entfernen.
 */
final class Service
{
    /**
     * Vorschau ohne Speichern: je Termin die Kollisionen (auch mit früheren Terminen derselben Serie).
     *
     * @param list<array{date:string,start:string,end:string}> $occurrences
     * @param list<int> $resourceIds
     * @return list<array{occ:array{date:string,start:string,end:string},conflicts:list<array<string,mixed>>,own:bool}>
     */
    public static function preview(array $occurrences, array $resourceIds): array
    {
        $out = [];
        $accepted = [];
        foreach ($occurrences as $occ) {
            $conflicts = Repository::conflicts($resourceIds, $occ['start'], $occ['end']);
            $own = false;
            foreach ($accepted as $a) {
                if ($a['start'] < $occ['end'] && $a['end'] > $occ['start']) {
                    $own = true;
                }
            }
            if ($conflicts === [] && !$own) {
                $accepted[] = $occ;
            }
            $out[] = ['occ' => $occ, 'conflicts' => $conflicts, 'own' => $own];
        }
        return $out;
    }

    /**
     * Legt eine Serie (oder einen Einzeltermin) an.
     *
     * @param array{token_hash:?string,name:?string,email:?string,recurrence:?array<string,mixed>,user_id:?int,divera_event_id?:?int,divera_title?:?string} $series
     * Jeder Termin darf einen eigenen Zweck (`purpose`), Ganztag-Wert (`all_day`) und eine Verknüpfung mit einem
     * Divera-Termin (`divera_id`, `divera_title`) tragen; fehlt das, gelten die Werte der Serie bzw. der Parameter.
     *
     * @param list<array{date:string,start:string,end:string,purpose?:string,all_day?:bool,divera_id?:?int,divera_title?:?string}> $occurrences
     * @param list<int> $resourceIds
     * @return array{ok:bool,error:string,seriesId:?int,bookingIds:list<int>,skipped:list<array{occ:array{date:string,start:string,end:string},conflicts:list<array<string,mixed>>}>,notices:list<array<string,mixed>>}
     */
    public static function create(array $series, string $purpose, bool $allDay, array $occurrences, array $resourceIds, string $mode): array
    {
        return Db::transaction(static function () use ($series, $purpose, $allDay, $occurrences, $resourceIds, $mode): array {
            $result = ['ok' => true, 'error' => '', 'seriesId' => null, 'bookingIds' => [], 'skipped' => [], 'notices' => []];
            if (!self::lock($resourceIds)) {
                return ['ok' => false, 'error' => 'Eine der gewählten Ressourcen ist nicht (mehr) buchbar.'] + $result;
            }

            // Zuerst alles prüfen (bei "strict" darf nichts gespeichert werden), dann einfügen.
            $plan = [];
            $taken = [];
            foreach ($occurrences as $occ) {
                $conflicts = Repository::conflicts($resourceIds, $occ['start'], $occ['end']);
                foreach ($taken as $t) {
                    if ($t['start'] < $occ['end'] && $t['end'] > $occ['start']) {
                        $conflicts[] = ['own' => true, 'purpose' => $t['purpose'] ?? $purpose, 'starts_at' => $t['start'], 'ends_at' => $t['end'], 'booking_id' => 0, 'resource_name' => ''];
                        break;
                    }
                }
                if ($conflicts !== [] && $mode === 'strict') {
                    return ['ok' => false, 'error' => 'conflict', 'skipped' => [['occ' => $occ, 'conflicts' => $conflicts]]] + $result;
                }
                $hasOwn = (bool)array_filter($conflicts, static fn(array $c): bool => !empty($c['own']));
                if ($conflicts !== [] && ($mode === 'skip' || $hasOwn)) {
                    $result['skipped'][] = ['occ' => $occ, 'conflicts' => $conflicts];
                    continue;
                }
                $plan[] = [$occ, $mode === 'override' ? array_values(array_filter($conflicts, static fn(array $c): bool => empty($c['own']))) : []];
                $taken[] = $occ;
            }
            if ($plan === []) {
                return ['ok' => false, 'error' => 'Es ist keine Buchung frei.'] + $result;
            }

            $now = Time::nowUtc();
            $seriesId = Db::insert(
                'INSERT INTO booking_series (edit_token_hash, contact_name, contact_email, recurrence, created_by_user, created_at) VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $series['token_hash'], $series['name'], $series['email'],
                    $series['recurrence'] === null ? null : json_encode($series['recurrence'], JSON_UNESCAPED_UNICODE),
                    $series['user_id'], $now,
                ]
            );
            $result['seriesId'] = $seriesId;
            foreach ($plan as [$occ, $overridden]) {
                if ($overridden !== []) {
                    $result['notices'] = array_merge($result['notices'], self::override($overridden));
                }
                $bookingId = Db::insert(
                    'INSERT INTO bookings (series_id, purpose, starts_at, ends_at, all_day, divera_event_id, divera_title, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $seriesId, $occ['purpose'] ?? $purpose, $occ['start'], $occ['end'], ($occ['all_day'] ?? $allDay) ? 1 : 0,
                        $occ['divera_id'] ?? $series['divera_event_id'] ?? null, $occ['divera_title'] ?? $series['divera_title'] ?? null, $now, $now,
                    ]
                );
                foreach ($resourceIds as $rid) {
                    Db::run('INSERT INTO booking_resources (booking_id, resource_id) VALUES (?, ?)', [$bookingId, $rid]);
                }
                $result['bookingIds'][] = $bookingId;
            }
            return $result;
        });
    }

    /**
     * Ändert einen Termin (Zweck, Zeiten, Ressourcen).
     *
     * @param list<int> $resourceIds
     * @return array{ok:bool,error:string,conflicts:list<array<string,mixed>>,notices:list<array<string,mixed>>}
     */
    public static function update(int $bookingId, string $purpose, bool $allDay, string $start, string $end, array $resourceIds, string $mode): array
    {
        return Db::transaction(static function () use ($bookingId, $purpose, $allDay, $start, $end, $resourceIds, $mode): array {
            $result = ['ok' => true, 'error' => '', 'conflicts' => [], 'notices' => []];
            if (Repository::find($bookingId) === null) {
                return ['ok' => false, 'error' => 'Die Buchung existiert nicht mehr.'] + $result;
            }
            if (!self::lock($resourceIds)) {
                return ['ok' => false, 'error' => 'Eine der gewählten Ressourcen ist nicht (mehr) buchbar.'] + $result;
            }
            $conflicts = Repository::conflicts($resourceIds, $start, $end, $bookingId);
            if ($conflicts !== [] && $mode !== 'override') {
                return ['ok' => false, 'error' => 'conflict', 'conflicts' => $conflicts] + $result;
            }
            if ($conflicts !== []) {
                $result['notices'] = self::override($conflicts);
            }
            Db::run(
                'UPDATE bookings SET purpose = ?, starts_at = ?, ends_at = ?, all_day = ?, updated_at = ? WHERE id = ?',
                [$purpose, $start, $end, $allDay ? 1 : 0, Time::nowUtc(), $bookingId]
            );
            Db::run('DELETE FROM booking_resources WHERE booking_id = ?', [$bookingId]);
            foreach ($resourceIds as $rid) {
                Db::run('INSERT INTO booking_resources (booking_id, resource_id) VALUES (?, ?)', [$bookingId, $rid]);
            }
            return $result;
        });
    }

    /** Löscht einen Termin; eine Serie ohne Termine wird mit gelöscht (und damit Name und E-Mail-Adresse). */
    public static function delete(int $bookingId): void
    {
        Db::transaction(static function () use ($bookingId): void {
            $row = Db::one('SELECT series_id FROM bookings WHERE id = ?', [$bookingId]);
            if ($row === null) {
                return;
            }
            self::removeBooking($bookingId, (int)$row['series_id']);
        });
    }

    /**
     * Sperrt die Ressourcen in aufsteigender Reihenfolge und prüft, ob sie buchbar (aktiv) sind.
     *
     * @param list<int> $resourceIds
     */
    private static function lock(array $resourceIds): bool
    {
        $ids = array_values(array_unique(array_map('intval', $resourceIds)));
        sort($ids);
        if ($ids === []) {
            return false;
        }
        $sqlite = Db::pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $rows = Db::all('SELECT id, active FROM resources WHERE id IN (' . implode(',', $ids) . ') ORDER BY id' . ($sqlite ? '' : ' FOR UPDATE'));
        if (count($rows) !== count($ids)) {
            return false;
        }
        foreach ($rows as $row) {
            if ((int)$row['active'] !== 1) {
                return false;
            }
        }
        return true;
    }

    /**
     * Entfernt die kollidierenden Ressourcen von den bestehenden Terminen (kein Kürzen oder Teilen von Zeiten).
     * Bleibt keine Ressource übrig, wird der Termin gelöscht.
     *
     * @param list<array<string,mixed>> $conflicts Zeilen aus Repository::conflicts()
     * @return list<array<string,mixed>> Hinweise für die Ersteller (nur mit E-Mail-Adresse)
     */
    private static function override(array $conflicts): array
    {
        $notices = [];
        $byBooking = [];
        foreach ($conflicts as $c) {
            $byBooking[(int)$c['booking_id']][] = $c;
        }
        foreach ($byBooking as $bookingId => $rows) {
            foreach ($rows as $c) {
                Db::run('DELETE FROM booking_resources WHERE booking_id = ? AND resource_id = ?', [$bookingId, $c['resource_id']]);
            }
            $left = (int)Db::value('SELECT COUNT(*) FROM booking_resources WHERE booking_id = ?', [$bookingId]);
            $deleted = $left === 0;
            if ($deleted) {
                self::removeBooking($bookingId, (int)$rows[0]['series_id']);
            }
            if (!empty($rows[0]['contact_email'])) {
                $notices[] = [
                    'email'     => (string)$rows[0]['contact_email'],
                    'name'      => (string)($rows[0]['contact_name'] ?? ''),
                    'purpose'   => (string)$rows[0]['purpose'],
                    'start'     => (string)$rows[0]['starts_at'],
                    'end'       => (string)$rows[0]['ends_at'],
                    'all_day'   => (int)$rows[0]['all_day'] === 1,
                    'resources' => array_values(array_unique(array_map(static fn(array $r): string => (string)$r['resource_name'], $rows))),
                    'deleted'   => $deleted,
                ];
            }
        }
        return $notices;
    }

    private static function removeBooking(int $bookingId, int $seriesId): void
    {
        Db::run('DELETE FROM booking_resources WHERE booking_id = ?', [$bookingId]);
        Db::run('DELETE FROM bookings WHERE id = ?', [$bookingId]);
        if ((int)Db::value('SELECT COUNT(*) FROM bookings WHERE series_id = ?', [$seriesId]) === 0) {
            Db::run('DELETE FROM booking_series WHERE id = ?', [$seriesId]);
        }
    }
}
