<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Booking;

use App\Time;

defined('APP_ROOT') or exit;

/**
 * Erzeugt die Daten (Y-m-d, Ortszeit) wiederkehrender Termine.
 *
 * Muster (alle Wochentage nach ISO: 1 = Montag … 7 = Sonntag):
 *   ['type' => 'weekly',  'interval' => 1..4, 'weekdays' => [1,3], 'until' => 'Y-m-d' | 'count' => n]
 *   ['type' => 'monthly', 'nth' => 1..4 | 5 (letzter), 'weekday' => 1..7, 'until' => … | 'count' => …]
 */
final class Occurrences
{
    public const MAX_COUNT = 100;

    /**
     * @param array<string,mixed> $rule
     * @return list<string> Daten ab $startDate (einschließlich), höchstens bis $lastDate und höchstens MAX_COUNT
     */
    public static function dates(string $startDate, array $rule, string $lastDate): array
    {
        $until = isset($rule['until']) ? min((string)$rule['until'], $lastDate) : $lastDate;
        $limit = min(isset($rule['count']) ? max(1, (int)$rule['count']) : self::MAX_COUNT, self::MAX_COUNT);
        $out = [];

        if (($rule['type'] ?? '') === 'weekly') {
            $interval = max(1, min(4, (int)($rule['interval'] ?? 1)));
            $weekdays = array_values(array_unique(array_map('intval', (array)($rule['weekdays'] ?? []))));
            sort($weekdays);
            if ($weekdays === []) {
                return [];
            }
            $monday = Time::addDays($startDate, -((int)(new \DateTimeImmutable($startDate))->format('N') - 1));
            for ($k = 0; $k < 700; $k++) {
                $week = Time::addDays($monday, 7 * $interval * $k);
                if ($week > $until) {
                    break;
                }
                foreach ($weekdays as $wd) {
                    $d = Time::addDays($week, $wd - 1);
                    if ($d < $startDate) {
                        continue;
                    }
                    if ($d > $until) {
                        return $out;
                    }
                    $out[] = $d;
                    if (count($out) >= $limit) {
                        return $out;
                    }
                }
            }
            return $out;
        }

        if (($rule['type'] ?? '') === 'monthly') {
            $nth = (int)($rule['nth'] ?? 1);
            $wd = (int)($rule['weekday'] ?? 1);
            if ($nth < 1 || $nth > 5 || $wd < 1 || $wd > 7) {
                return [];
            }
            $first = (new \DateTimeImmutable($startDate))->modify('first day of this month');
            for ($m = 0; $m < 120; $m++) {
                $d = self::nthWeekday($first->modify('+' . $m . ' months'), $nth, $wd);
                if ($d < $startDate) {
                    continue;
                }
                if ($d > $until) {
                    break;
                }
                $out[] = $d;
                if (count($out) >= $limit) {
                    break;
                }
            }
        }
        return $out;
    }

    /** n-ter (1–4) oder letzter (5) Wochentag des Monats, dessen erster Tag übergeben wird. */
    private static function nthWeekday(\DateTimeImmutable $firstOfMonth, int $nth, int $weekday): string
    {
        if ($nth === 5) {
            $d = $firstOfMonth->modify('last day of this month');
            while ((int)$d->format('N') !== $weekday) {
                $d = $d->modify('-1 day');
            }
            return $d->format('Y-m-d');
        }
        $d = $firstOfMonth;
        while ((int)$d->format('N') !== $weekday) {
            $d = $d->modify('+1 day');
        }
        return $d->modify('+' . (7 * ($nth - 1)) . ' days')->format('Y-m-d');
    }
}
