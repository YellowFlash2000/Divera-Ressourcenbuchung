<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Booking;

use App\Db;
use App\Request;
use App\Settings;
use App\Time;
use App\Validate;

defined('APP_ROOT') or exit;

/** Liest und prüft die Angaben des Buchungsformulars (Nutzer und Admins) und erzeugt daraus die Einzeltermine. */
final class Form
{
    /**
     * @param array<string,mixed> $post meist $_POST
     * @return array{v:array<string,mixed>,errors:list<string>,rule:?array<string,mixed>,occurrences:list<array{date:string,start:string,end:string}>,resourceIds:list<int>}
     */
    public static function parse(array $post, bool $admin, ?int $now = null, bool $allowPastStart = false): array
    {
        $now ??= time();
        $get = static function (string $k) use ($post): string {
            $v = $post[$k] ?? '';
            return is_string($v) ? Request::clean($v) : '';
        };
        $errors = [];

        $v = [
            'purpose'    => Validate::collapse($get('purpose')),
            'name'       => Validate::collapse($get('name')),
            'email'      => strtolower(trim($get('email'))),
            'start_date' => self::date($get('start_date')),
            'start_time' => trim($get('start_time')),
            'end_date'   => self::date($get('end_date')),
            'end_time'   => trim($get('end_time')),
            'all_day'    => $get('all_day') === '1' ? '1' : '0',
            'divera_event' => preg_match('/^\d{1,12}$/', $get('divera_event')) === 1 ? $get('divera_event') : '',
            'rec_type'   => in_array($get('rec_type'), ['weekly', 'monthly'], true) ? $get('rec_type') : 'none',
            'rec_interval' => (string)max(1, min(4, (int)$get('rec_interval') ?: 1)),
            'rec_nth'    => (string)(int)($get('rec_nth') ?: 1),
            'rec_weekday' => (string)(int)($get('rec_weekday') ?: 1),
            'rec_end'    => $get('rec_end') === 'count' ? 'count' : 'until',
            'rec_until'  => self::date($get('rec_until')),
            'rec_count'  => (string)max(1, min(Occurrences::MAX_COUNT, (int)$get('rec_count') ?: 10)),
        ];
        $weekdays = [];
        foreach ((array)($post['rec_weekdays'] ?? []) as $w) {
            if (is_string($w) && preg_match('/^[1-7]$/', $w)) {
                $weekdays[] = (int)$w;
            }
        }
        $v['rec_weekdays'] = array_values(array_unique($weekdays));
        sort($v['rec_weekdays']);

        $resourceIds = [];
        foreach ((array)($post['resources'] ?? []) as $r) {
            if (is_string($r) && ctype_digit($r) && strlen($r) < 10) {
                $resourceIds[] = (int)$r;
            }
        }
        $resourceIds = array_values(array_unique($resourceIds));
        sort($resourceIds);
        $v['resources'] = $resourceIds;

        // --- Zweck, Kontakt -----------------------------------------------------------------------------
        if ($v['purpose'] === '' || mb_strlen($v['purpose']) > 150) {
            $errors[] = 'Bitte einen Zweck mit höchstens 150 Zeichen eingeben.';
        }
        if (preg_match('/[\x00-\x1F\x7F]/u', $v['purpose'])) {
            $errors[] = 'Der Zweck enthält ungültige Zeichen.';
        }
        if (!$admin) {
            if ($v['name'] === '' || mb_strlen($v['name']) > 100) {
                $errors[] = 'Bitte Ihren Namen eingeben (höchstens 100 Zeichen).';
            }
            if (!Validate::email($v['email'])) {
                $errors[] = 'Bitte eine gültige E-Mail-Adresse eingeben.';
            }
        } else {
            if ($v['email'] !== '' && !Validate::email($v['email'])) {
                $errors[] = 'Die E-Mail-Adresse ist ungültig.';
            }
            if (mb_strlen($v['name']) > 100) {
                $errors[] = 'Der Name darf höchstens 100 Zeichen lang sein.';
            }
        }

        // --- Ressourcen ---------------------------------------------------------------------------------
        if ($resourceIds === []) {
            $errors[] = 'Bitte mindestens eine Ressource auswählen.';
        } else {
            $found = Db::all('SELECT id, active FROM resources WHERE id IN (' . implode(',', array_map('intval', $resourceIds)) . ')');
            if (count($found) !== count($resourceIds)) {
                $errors[] = 'Eine ausgewählte Ressource gibt es nicht.';
            }
            foreach ($found as $row) {
                if ((int)$row['active'] !== 1) {
                    $errors[] = 'Eine ausgewählte Ressource ist deaktiviert und kann nicht gebucht werden.';
                    break;
                }
            }
        }

        // --- Zeiten -------------------------------------------------------------------------------------
        $allDay = $v['all_day'] === '1';
        if ($v['end_date'] === '') {
            $v['end_date'] = $v['start_date'];
        }
        if ($v['start_date'] === '') {
            $errors[] = 'Bitte ein Datum für den Beginn angeben.';
        }
        if (!$allDay) {
            foreach (['start_time' => 'Beginn', 'end_time' => 'Ende'] as $k => $label) {
                if (!Time::onGrid($v[$k])) {
                    $errors[] = 'Die Uhrzeit für ' . $label . ' muss im 30-Minuten-Raster liegen (z. B. 19:00 oder 19:30).';
                }
            }
        } else {
            $v['start_time'] = $v['end_time'] = '';
        }

        $rule = null;
        $occurrences = [];
        if ($errors === [] || ($v['start_date'] !== '' && ($allDay || (Time::onGrid($v['start_time']) && Time::onGrid($v['end_time']))))) {
            $span = Time::daysBetween($v['start_date'], $v['end_date']);
            if ($span < 0) {
                $errors[] = 'Das Ende darf nicht vor dem Beginn liegen.';
            } elseif (!$allDay && $span === 0 && $v['end_time'] <= $v['start_time']) {
                $errors[] = 'Das Ende muss nach dem Beginn liegen.';
            } else {
                $today = gmdate('Y-m-d', $now);
                $lastDate = $admin
                    ? Time::addDays($today, 365 * 5)
                    : (new \DateTimeImmutable($today))->modify('+' . Settings::int('max_lead_months') . ' months')->format('Y-m-d');

                if ($v['rec_type'] !== 'none') {
                    [$rule, $ruleErrors] = self::rule($v);
                    array_push($errors, ...$ruleErrors);
                }
                if ($errors === []) {
                    $occurrences = Planner::occurrences($v['start_date'], $v['start_time'], $v['end_date'], $v['end_time'], $allDay, $rule, $lastDate);
                    if ($occurrences === []) {
                        $errors[] = $rule === null
                            ? 'Dieser Zeitpunkt liegt nicht im erlaubten Zeitraum.'
                            : 'Nach diesen Angaben gibt es keine Buchung im erlaubten Zeitraum.';
                    }
                }
                if ($errors === [] && !$admin) {
                    array_push($errors, ...self::userLimits($occurrences, $now, $allowPastStart));
                }
            }
        }

        return ['v' => $v, 'errors' => array_values(array_unique($errors)), 'rule' => $rule, 'occurrences' => $occurrences, 'resourceIds' => $resourceIds];
    }

    /** Grenzen für Nutzer (Admins sind davon ausgenommen). @return list<string> */
    public static function userLimits(array $occurrences, int $now, bool $allowPastStart = false): array
    {
        $errors = [];
        $maxSeconds = Settings::int('max_duration_days') * 86400;
        $earliest = gmdate('Y-m-d H:i:s', intdiv($now, 1800) * 1800);
        foreach ($occurrences as $o) {
            if (!$allowPastStart && $o['start'] < $earliest) {
                $errors[] = 'Der Beginn darf nicht in der Vergangenheit liegen.';
                break;
            }
        }
        $first = $occurrences[0] ?? null;
        if ($first !== null && strtotime($first['end'] . ' UTC') - strtotime($first['start'] . ' UTC') > $maxSeconds) {
            $errors[] = 'Eine Buchung darf höchstens ' . Settings::int('max_duration_days') . ' Tage dauern.';
        }
        return $errors;
    }

    /** @return array{0:?array<string,mixed>,1:list<string>} */
    private static function rule(array $v): array
    {
        $errors = [];
        $rule = ['type' => $v['rec_type']];
        if ($v['rec_type'] === 'weekly') {
            $rule['interval'] = (int)$v['rec_interval'];
            $rule['weekdays'] = $v['rec_weekdays'];
            if ($v['rec_weekdays'] === []) {
                $errors[] = 'Bitte mindestens einen Wochentag für die Wiederholung auswählen.';
            }
        } else {
            $nth = (int)$v['rec_nth'];
            $wd = (int)$v['rec_weekday'];
            if ($nth < 1 || $nth > 5 || $wd < 1 || $wd > 7) {
                $errors[] = 'Bitte die monatliche Wiederholung vollständig angeben.';
            }
            $rule['nth'] = $nth;
            $rule['weekday'] = $wd;
        }
        if ($v['rec_end'] === 'count') {
            $rule['count'] = (int)$v['rec_count'];
        } else {
            if ($v['rec_until'] === '') {
                $errors[] = 'Bitte angeben, bis wann die Wiederholung gilt (Datum oder Anzahl).';
            } elseif ($v['rec_until'] < $v['start_date']) {
                $errors[] = 'Das Enddatum der Wiederholung liegt vor der ersten Buchung.';
            }
            $rule['until'] = $v['rec_until'];
        }
        return [$rule, $errors];
    }

    /** Akzeptiert JJJJ-MM-TT und TT.MM.JJJJ, liefert JJJJ-MM-TT oder einen leeren Text. */
    public static function date(string $raw): string
    {
        $raw = trim($raw);
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $raw, $m)) {
            $raw = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return '';
        }
        return $raw;
    }
}
