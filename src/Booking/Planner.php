<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Booking;

use App\Time;

defined('APP_ROOT') or exit;

/** Macht aus Datum, Uhrzeiten und Wiederholungsmuster die Einzeltermine in UTC. */
final class Planner
{
    /**
     * Die Uhrzeit bleibt in Ortszeit gleich (19:00 bleibt 19:00 nach der Zeitumstellung).
     * Ganztägige Termine reichen von 00:00 Uhr des ersten Tages bis 00:00 Uhr nach dem letzten Tag.
     *
     * @param ?array<string,mixed> $rule
     * @return list<array{date:string,start:string,end:string}>
     */
    public static function occurrences(string $startDate, string $startTime, string $endDate, string $endTime, bool $allDay, ?array $rule, string $lastDate): array
    {
        $span = Time::daysBetween($startDate, $endDate);
        $dates = $rule === null
            ? ($startDate <= $lastDate ? [$startDate] : [])
            : Occurrences::dates($startDate, $rule, $lastDate);

        $out = [];
        foreach ($dates as $d) {
            $start = Time::localToUtc($d, $allDay ? '00:00' : $startTime);
            $end = $allDay
                ? Time::localToUtc(Time::addDays($d, $span + 1), '00:00')
                : Time::localToUtc(Time::addDays($d, $span), $endTime);
            if ($start === null || $end === null || $end <= $start) {
                continue;
            }
            $out[] = ['date' => $d, 'start' => $start, 'end' => $end];
        }
        return $out;
    }

    /** Zeitraum eines Termins als lesbarer Text, z. B. "Mo 16.11. 19:00 – 21:30", "Mo 16.11., ganztägig". */
    public static function describe(string $startUtc, string $endUtc, bool $allDay, bool $withYear = false): string
    {
        $s = Time::toLocal($startUtc);
        $e = Time::toLocal($endUtc);
        if ($s === null || $e === null) {
            return '–';
        }
        $dateFmt = $withYear ? 'd.m.Y' : 'd.m.';
        $sd = Time::weekday($startUtc) . ' ' . $s->format($dateFmt);
        if ($allDay) {
            $last = $e->modify('-1 minute');
            if ($last->format('Y-m-d') === $s->format('Y-m-d')) {
                return $sd . ', ganztägig';
            }
            return $sd . ' – ' . Time::weekday($last->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')) . ' ' . $last->format($dateFmt) . ', ganztägig';
        }
        if ($s->format('Y-m-d') === $e->format('Y-m-d')) {
            return $sd . ' ' . $s->format('H:i') . ' – ' . $e->format('H:i');
        }
        return $sd . ' ' . $s->format('H:i') . ' – ' . Time::weekday($endUtc) . ' ' . $e->format($dateFmt) . ' ' . $e->format('H:i');
    }

    /**
     * Zeitangabe für die Listenansicht in zwei Teilen, an Divera angelehnt: Tag ("Heute", "Morgen" oder "Do., 26.11.26") und
     * Zeit ("18:00 – 23:00", "ganztägig", "15:00 – 27.11.26, 18:00"). Heute und Morgen richten sich nach $nowUtc.
     *
     * @return array{d:string,t:string}
     */
    public static function listWhen(string $startUtc, string $endUtc, bool $allDay, string $nowUtc): array
    {
        $s = Time::toLocal($startUtc);
        $e = Time::toLocal($endUtc);
        $n = Time::toLocal($nowUtc);
        if ($s === null || $e === null || $n === null) {
            return ['d' => '–', 't' => ''];
        }
        $names = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
        $label = static function (\DateTimeImmutable $d) use ($n, $names): string {
            $day = $d->format('Y-m-d');
            if ($day === $n->format('Y-m-d')) {
                return 'Heute';
            }
            if ($day === $n->modify('+1 day')->format('Y-m-d')) {
                return 'Morgen';
            }
            return $names[(int)$d->format('N') - 1] . '., ' . $d->format('d.m.y');
        };
        $d = $label($s);
        if ($allDay) {
            $last = $e->modify('-1 minute');
            if ($last->format('Y-m-d') <= $s->format('Y-m-d')) {
                return ['d' => $d, 't' => 'ganztägig'];
            }
            return ['d' => $d, 't' => 'ganztägig bis ' . $names[(int)$last->format('N') - 1] . '., ' . $last->format('d.m.y')];
        }
        if ($s->format('Y-m-d') === $e->format('Y-m-d')) {
            return ['d' => $d, 't' => $s->format('H:i') . ' – ' . $e->format('H:i')];
        }
        return ['d' => $d, 't' => $s->format('H:i') . ' – ' . $e->format('d.m.y') . ', ' . $e->format('H:i')];
    }

    /** Wiederholungsregel als Text, z. B. "jede Woche am Mo, Mi, bis 31.12.2026". */
    public static function describeRule(?array $rule): string
    {
        if ($rule === null) {
            return '';
        }
        $days = ['', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
        if (($rule['type'] ?? '') === 'weekly') {
            $n = (int)($rule['interval'] ?? 1);
            $text = ($n === 1 ? 'jede Woche' : 'alle ' . $n . ' Wochen') . ' am ' . implode(', ', array_map(static fn($d): string => $days[(int)$d] ?? '', (array)($rule['weekdays'] ?? [])));
        } else {
            $nth = (int)($rule['nth'] ?? 1);
            $text = 'jeden ' . ($nth === 5 ? 'letzten' : $nth . '.') . ' ' . ($days[(int)($rule['weekday'] ?? 1)] ?? '') . ' im Monat';
        }
        if (!empty($rule['until'])) {
            $text .= ', bis ' . date('d.m.Y', (int)strtotime((string)$rule['until']));
        } elseif (!empty($rule['count'])) {
            $text .= ', ' . (int)$rule['count'] . ' Buchungen';
        }
        return $text;
    }
}
