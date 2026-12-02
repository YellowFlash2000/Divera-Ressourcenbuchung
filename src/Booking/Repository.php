<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Booking;

use App\Db;

defined('APP_ROOT') or exit;

/** Lesende Abfragen rund um Buchungen. */
final class Repository
{
    /**
     * Termine, die sich mit dem Zeitraum auf mindestens einer der Ressourcen überschneiden.
     * Halboffene Intervalle: Ein Termin, der genau dann endet, wenn der andere beginnt, kollidiert nicht.
     *
     * @param list<int> $resourceIds
     * @return list<array<string,mixed>> je kollidierender Ressource eine Zeile
     */
    public static function conflicts(array $resourceIds, string $start, string $end, ?int $ignoreBookingId = null): array
    {
        if ($resourceIds === []) {
            return [];
        }
        $in = implode(',', array_map('intval', $resourceIds));
        return Db::all(
            'SELECT b.id AS booking_id, b.series_id, b.purpose, b.starts_at, b.ends_at, b.all_day, '
            . 'r.id AS resource_id, r.name AS resource_name, s.contact_name, s.contact_email '
            . 'FROM bookings b '
            . 'JOIN booking_resources br ON br.booking_id = b.id '
            . 'JOIN resources r ON r.id = br.resource_id '
            . 'JOIN booking_series s ON s.id = b.series_id '
            . 'WHERE br.resource_id IN (' . $in . ') AND b.starts_at < ? AND b.ends_at > ? AND b.id <> ? '
            . 'ORDER BY b.starts_at, r.sort_order, r.name',
            [$end, $start, $ignoreBookingId ?? 0]
        );
    }

    /**
     * Ressourcen, die im Zeitraum belegt sind.
     *
     * @return list<int>
     */
    public static function busyResourceIds(string $start, string $end, ?int $ignoreBookingId = null): array
    {
        $rows = Db::all(
            'SELECT DISTINCT br.resource_id FROM bookings b JOIN booking_resources br ON br.booking_id = b.id '
            . 'WHERE b.starts_at < ? AND b.ends_at > ? AND b.id <> ?',
            [$end, $start, $ignoreBookingId ?? 0]
        );
        return array_map(static fn(array $r): int => (int)$r['resource_id'], $rows);
    }

    /** @return list<array<string,mixed>> aktive Ressourcen: Räume zuerst, dann nach Reihenfolge */
    public static function activeResources(): array
    {
        return Db::all(
            "SELECT id, name, kind, icon, description, short_code FROM resources WHERE active = 1 "
            . "ORDER BY CASE kind WHEN 'raum' THEN 0 ELSE 1 END, sort_order, name"
        );
    }

    /**
     * Fügt den Terminen ihre Ressourcen hinzu (Schlüssel "resources": Liste aus id, name, icon, kind).
     *
     * @param list<array<string,mixed>> $bookings
     * @return list<array<string,mixed>>
     */
    public static function withResources(array $bookings): array
    {
        if ($bookings === []) {
            return [];
        }
        $ids = implode(',', array_map(static fn(array $b): int => (int)$b['id'], $bookings));
        $map = [];
        foreach (Db::all(
            'SELECT br.booking_id, r.id, r.name, r.icon, r.kind FROM booking_resources br JOIN resources r ON r.id = br.resource_id '
            . 'WHERE br.booking_id IN (' . $ids . ") ORDER BY CASE r.kind WHEN 'raum' THEN 0 ELSE 1 END, r.sort_order, r.name"
        ) as $row) {
            $map[(int)$row['booking_id']][] = $row;
        }
        foreach ($bookings as &$b) {
            $b['resources'] = $map[(int)$b['id']] ?? [];
        }
        return $bookings;
    }

    /**
     * Laufende und künftige Termine (Ende nach $now). $limit = null: ohne Begrenzung.
     *
     * @return list<array<string,mixed>>
     */
    public static function upcoming(string $now, ?string $before, ?int $limit, int $offset = 0, ?int $resourceId = null): array
    {
        [$where, $params] = self::upcomingWhere($now, $before, $resourceId);
        return self::withResources(Db::all(
            'SELECT b.id, b.series_id, b.purpose, b.starts_at, b.ends_at, b.all_day, b.divera_event_id, b.divera_title FROM bookings b WHERE ' . $where
            . ' ORDER BY b.starts_at, b.id' . ($limit !== null ? ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset : ''),
            $params
        ));
    }

    public static function countUpcoming(string $now, ?string $before = null, ?int $resourceId = null): int
    {
        [$where, $params] = self::upcomingWhere($now, $before, $resourceId);
        return (int)Db::value('SELECT COUNT(*) FROM bookings b WHERE ' . $where, $params);
    }

    /** @return array{0:string,1:list<mixed>} */
    private static function upcomingWhere(string $now, ?string $before, ?int $resourceId): array
    {
        $where = 'b.ends_at > ?';
        $params = [$now];
        if ($before !== null) {
            $where .= ' AND b.starts_at < ?';
            $params[] = $before;
        }
        if ($resourceId !== null) {
            $where .= ' AND EXISTS (SELECT 1 FROM booking_resources x WHERE x.booking_id = b.id AND x.resource_id = ?)';
            $params[] = $resourceId;
        }
        return [$where, $params];
    }

    /** @return array<string,mixed>|null Termin samt Serie und Ressourcen */
    public static function find(int $id): ?array
    {
        $row = Db::one(
            'SELECT b.id, b.series_id, b.purpose, b.starts_at, b.ends_at, b.all_day, b.divera_event_id, b.divera_title, s.contact_name, s.contact_email, s.edit_token_hash, s.recurrence '
            . 'FROM bookings b JOIN booking_series s ON s.id = b.series_id WHERE b.id = ?',
            [$id]
        );
        if ($row === null) {
            return null;
        }
        return self::withResources([$row])[0];
    }

    /** @return list<array<string,mixed>> alle Termine einer Serie, nach Beginn */
    public static function seriesBookings(int $seriesId): array
    {
        return self::withResources(Db::all(
            'SELECT id, series_id, purpose, starts_at, ends_at, all_day, divera_event_id, divera_title FROM bookings WHERE series_id = ? ORDER BY starts_at, id',
            [$seriesId]
        ));
    }

    /** @return array<string,mixed>|null */
    public static function seriesByToken(string $token): ?array
    {
        return Db::one('SELECT * FROM booking_series WHERE edit_token_hash = ?', [hash('sha256', $token)]);
    }
}
