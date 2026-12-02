<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/**
 * Zeiten werden in UTC gespeichert (Format "Y-m-d H:i:s") und in Europa/Berlin angezeigt.
 */
final class Time
{
    public const LOCAL_TZ = 'Europe/Berlin';

    public static function nowUtc(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    public static function toLocal(string $utc): ?\DateTimeImmutable
    {
        try {
            return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone(self::LOCAL_TZ));
        } catch (\Exception) {
            return null;
        }
    }

    /** Formatiert einen UTC-Zeitstempel in Ortszeit, Standard "TT.MM.JJJJ HH:MM". */
    public static function fmt(?string $utc, string $format = 'd.m.Y H:i'): string
    {
        if ($utc === null || $utc === '') {
            return '–';
        }
        $dt = self::toLocal($utc);
        return $dt === null ? '–' : $dt->format($format);
    }

    /**
     * Ortszeit (Datum "Y-m-d", Uhrzeit "H:i") nach UTC. Eine Uhrzeit, die es wegen der Zeitumstellung nicht gibt,
     * rückt auf die nächste gültige Zeit vor. Null bei ungültigen Angaben.
     */
    public static function localToUtc(string $date, string $time = '00:00'): ?string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            return null;
        }
        $parts = array_map('intval', explode('-', $date));
        if (!checkdate($parts[1], $parts[2], $parts[0])) {
            return null;
        }
        try {
            $dt = new \DateTimeImmutable($date . ' ' . $time . ':00', new \DateTimeZone(self::LOCAL_TZ));
        } catch (\Exception) {
            return null;
        }
        return $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** Liegt die Uhrzeit ("H:i") im 30-Minuten-Raster? */
    public static function onGrid(string $time): bool
    {
        return (bool)preg_match('/^([01]\d|2[0-3]):(00|30)$/', $time);
    }

    /** Datum (Y-m-d) plus/minus Tage, rein kalendarisch. */
    public static function addDays(string $date, int $days): string
    {
        return (new \DateTimeImmutable($date, new \DateTimeZone('UTC')))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    /** Anzahl Kalendertage zwischen zwei Daten (Y-m-d). */
    public static function daysBetween(string $from, string $to): int
    {
        $a = new \DateTimeImmutable($from, new \DateTimeZone('UTC'));
        $b = new \DateTimeImmutable($to, new \DateTimeZone('UTC'));
        return (int)$a->diff($b)->format('%r%a');
    }

    private const WEEKDAYS = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];

    /** Kurzer Wochentag (Mo … So) eines Datums in Ortszeit. */
    public static function weekday(string $utc): string
    {
        $dt = self::toLocal($utc);
        return $dt === null ? '' : self::WEEKDAYS[(int)$dt->format('N') - 1];
    }
}
