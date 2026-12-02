<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Controller;

use App\Audit;
use App\Auth;
use App\Booking\Form;
use App\Db;
use App\Booking\Planner;
use App\Booking\Repository;
use App\Booking\Service;
use App\RateLimiter;
use App\Request;
use App\Security;
use App\Time;
use App\View;

defined('APP_ROOT') or exit;

/** Seiten unter dem persönlichen Bearbeitungslink /t/<token> (ohne Cookie und Sitzung). */
final class Manage
{
    private const BAD_LIMIT = 10;
    private const BAD_WINDOW = 900;

    public static function overview(string $token): void
    {
        $series = self::load($token);
        $bookings = Repository::seriesBookings((int)$series['id']);
        $messages = [
            'geaendert' => ['ok', 'Die Änderung wurde gespeichert.'],
            'geloescht' => ['ok', 'Die Buchung wurde gelöscht.'],
            'teilweise' => ['warn', 'Die Änderung wurde gespeichert. Einige Buchungen blieben unverändert, weil die Ressource dort belegt ist.'],
        ];
        $m = is_string($_GET['m'] ?? null) ? (string)$_GET['m'] : '';
        View::page('manage/overview', [
            'title' => 'Ihre Buchungen', 'token' => $token, 'series' => $series, 'bookings' => $bookings, 'now' => Time::nowUtc(),
            'rule' => Planner::describeRule(json_decode((string)($series['recurrence'] ?? ''), true) ?: null),
            'notice' => $messages[$m] ?? null,
        ]);
    }

    public static function editForm(string $token, int $id): void
    {
        $series = self::load($token);
        $b = self::booking($series, $id);
        if (self::blocked($b)) {
            return;
        }
        self::showForm($token, $series, $b, self::valuesOf($b), [], 200);
    }

    public static function update(string $token, int $id): void
    {
        $series = self::load($token);
        $b = self::booking($series, $id);
        if (self::blocked($b)) {
            return;
        }
        $now = Time::nowUtc();
        $running = $b['starts_at'] <= $now;
        $post = $_POST;
        $post['name'] = (string)$series['contact_name'];
        $post['email'] = (string)$series['contact_email'];
        unset($post['rec_type']);
        if ($running) {
            $orig = self::valuesOf($b);
            $post['start_date'] = $orig['start_date'];
            $post['start_time'] = $orig['start_time'];
        }
        $f = Form::parse($post, false, null, $running);
        if ($f['errors'] !== []) {
            self::showForm($token, $series, $b, $f['v'], $f['errors'], 422);
            return;
        }
        $allDay = $f['v']['all_day'] === '1';
        $occ = $f['occurrences'][0];
        $following = Request::post('scope') === 'following';

        if (!$following) {
            $r = Service::update($id, $f['v']['purpose'], $allDay, $occ['start'], $occ['end'], $f['resourceIds'], 'strict');
            if (!$r['ok']) {
                self::showForm($token, $series, $b, $f['v'], [self::conflictMessage($r)], $r['error'] === 'conflict' ? 409 : 422, $occ);
                return;
            }
            self::auditChange($series, $b, $f['v']['purpose'], $occ, $allDay, $f['resourceIds'], '');
            redirect(url('/t/' . $token, ['m' => 'geaendert']));
        }

        // "Dieser und alle folgenden": jede spätere, noch nicht beendete Buchung behält sein Datum.
        $span = Time::daysBetween($f['v']['start_date'], $f['v']['end_date']);
        $plan = [[$id, $occ]];
        foreach (Repository::seriesBookings((int)$series['id']) as $other) {
            if ((int)$other['id'] === $id || $other['starts_at'] < $b['starts_at'] || $other['ends_at'] <= $now) {
                continue;
            }
            $d = Time::fmt((string)$other['starts_at'], 'Y-m-d');
            $o = Planner::occurrences($d, $f['v']['start_time'], Time::addDays($d, $span), $f['v']['end_time'], $allDay, null, '9999-12-31')[0] ?? null;
            if ($o !== null) {
                $plan[] = [(int)$other['id'], $o];
            }
        }
        $blocked = [];
        foreach ($plan as [$bid, $o]) {
            $c = Repository::conflicts($f['resourceIds'], $o['start'], $o['end'], $bid);
            if ($c !== []) {
                $blocked[$bid] = $c;
            }
        }
        if (isset($blocked[$id])) {
            self::showForm($token, $series, $b, $f['v'], ['Für diese Buchung ist die Ressource „' . $blocked[$id][0]['resource_name'] . '“ im gewählten Zeitraum schon belegt. Es wurde nichts geändert.'], 409, $occ);
            return;
        }
        if ($blocked !== [] && Request::post('confirm') !== 'yes') {
            View::page('manage/confirm', [
                'title' => 'Änderung prüfen', 'token' => $token, 'id' => $id, 'v' => $f['v'], 'allDay' => $allDay,
                'plan' => $plan, 'blocked' => $blocked,
            ]);
            return;
        }
        $failed = 0;
        foreach ($plan as [$bid, $o]) {
            $r = Service::update($bid, $f['v']['purpose'], $allDay, $o['start'], $o['end'], $f['resourceIds'], 'strict');
            if (!$r['ok']) {
                $failed++;
            }
        }
        self::auditChange($series, $b, $f['v']['purpose'], $occ, $allDay, $f['resourceIds'], 'dieser und folgende, ' . (count($plan) - $failed) . ' von ' . count($plan) . ' Buchungen geändert');
        redirect(url('/t/' . $token, ['m' => $failed > 0 ? 'teilweise' : 'geaendert']));
    }

    public static function delete(string $token): void
    {
        $series = self::load($token);
        $scope = Request::post('scope');
        $all = Repository::seriesBookings((int)$series['id']);
        $targets = [];
        if ($scope === 'all') {
            $targets = $all;
        } else {
            $id = ctype_digit(Request::post('id')) ? (int)Request::post('id') : 0;
            $b = self::booking($series, $id);
            foreach ($all as $o) {
                if ((int)$o['id'] === $id || ($scope === 'following' && $o['starts_at'] >= $b['starts_at'])) {
                    $targets[] = $o;
                }
            }
        }
        foreach ($targets as $t) {
            Service::delete((int)$t['id']);
        }
        $first = $targets[0] ?? null;
        if ($first !== null) {
            Audit::log('buchung_geloescht', $first['purpose'] . ', ' . Planner::describe((string)$first['starts_at'], (string)$first['ends_at'], (int)$first['all_day'] === 1, true) . ', ' . count($targets) . ' Buchung(en)', Audit::booker((string)$series['contact_name']));
        }
        if (Repository::seriesBookings((int)$series['id']) === []) {
            View::page('manage/gone', ['title' => 'Buchungen gelöscht', 'count' => count($targets)]);
            return;
        }
        redirect(url('/t/' . $token, ['m' => 'geloescht']));
    }

    public static function free(string $token): void
    {
        $series = self::load($token);
        $id = is_string($_GET['id'] ?? null) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : null;
        if ($id !== null) {
            self::booking($series, $id);
        }
        Availability::respond($id);
    }

    // --- intern ---------------------------------------------------------------------------------------

    /** @return array<string,mixed> die Serie zum Token; sonst immer dieselbe neutrale Seite */
    private static function load(string $token): array
    {
        $bucket = 'badtok:' . Security::ipHash();
        if (RateLimiter::count($bucket, self::BAD_WINDOW) >= self::BAD_LIMIT) {
            View::page('public/message', ['title' => 'Zu viele Versuche', 'message' => 'Bitte warten Sie einige Minuten und versuchen Sie es dann erneut.'], 429);
            exit;
        }
        $series = Repository::seriesByToken($token);
        if ($series === null) {
            RateLimiter::hit($bucket, self::BAD_WINDOW);
            self::invalid();
        }
        Auth::deriveCsrfFrom($token);
        return $series;
    }

    private static function invalid(): never
    {
        View::page('public/message', [
            'title'   => 'Link nicht gültig',
            'message' => 'Dieser Link ist ungültig, oder die Buchungen wurden schon gelöscht.',
        ], 404);
        exit;
    }

    /** @return array<string,mixed> */
    /** Protokolliert eine Änderung durch Buchende als „vorher → nachher“. */
    private static function auditChange(array $series, array $b, string $purpose, array $occ, bool $allDay, array $resourceIds, string $note): void
    {
        $oldNames = array_map(static fn(array $x): string => (string)$x['name'], $b['resources'] ?? []);
        $newNames = [];
        foreach (Repository::activeResources() as $r) {
            if (in_array((int)$r['id'], $resourceIds, true)) {
                $newNames[] = (string)$r['name'];
            }
        }
        $changes = Audit::diff(
            ['Zweck' => (string)$b['purpose'], 'Zeitraum' => Planner::describe((string)$b['starts_at'], (string)$b['ends_at'], (int)$b['all_day'] === 1, true), 'Ressourcen' => implode(', ', $oldNames)],
            ['Zweck' => $purpose, 'Zeitraum' => Planner::describe($occ['start'], $occ['end'], $allDay, true), 'Ressourcen' => implode(', ', $newNames)]
        );
        Audit::log('buchung_geaendert', 'Buchung ' . $b['purpose'] . ' – ' . ($changes !== '' ? $changes : 'keine inhaltliche Änderung') . ($note !== '' ? '; ' . $note : ''), Audit::booker((string)$series['contact_name']));
    }

    private static function booking(array $series, int $id): array
    {
        $b = Repository::find($id);
        if ($b === null || (int)$b['series_id'] !== (int)$series['id']) {
            self::invalid();
        }
        return $b;
    }

    /** Beendete Buchungen lassen sich nicht ändern. */
    private static function blocked(array $b): bool
    {
        if ($b['ends_at'] > Time::nowUtc()) {
            return false;
        }
        View::page('public/message', ['title' => 'Buchung beendet', 'message' => 'Diese Buchung ist bereits beendet und kann nicht mehr geändert werden.'], 409);
        return true;
    }

    /** Formularwerte einer bestehenden Buchung (Ortszeit). @return array<string,mixed> */
    public static function valuesOf(array $b): array
    {
        $allDay = (int)$b['all_day'] === 1;
        $endLocal = Time::toLocal((string)$b['ends_at']);
        $endDate = $allDay && $endLocal !== null ? $endLocal->modify('-1 minute')->format('Y-m-d') : Time::fmt((string)$b['ends_at'], 'Y-m-d');
        return [
            'purpose' => (string)$b['purpose'], 'name' => (string)($b['contact_name'] ?? ''), 'email' => (string)($b['contact_email'] ?? ''),
            'start_date' => Time::fmt((string)$b['starts_at'], 'Y-m-d'), 'start_time' => $allDay ? '19:00' : Time::fmt((string)$b['starts_at'], 'H:i'),
            'end_date' => $endDate, 'end_time' => $allDay ? '21:00' : Time::fmt((string)$b['ends_at'], 'H:i'), 'all_day' => $allDay ? '1' : '0',
            'rec_type' => 'none', 'rec_interval' => '1', 'rec_nth' => '1', 'rec_weekday' => '1', 'rec_end' => 'count', 'rec_until' => '', 'rec_count' => '10',
            'rec_weekdays' => [], 'resources' => array_map(static fn(array $r): int => (int)$r['id'], $b['resources']),
        ];
    }

    private static function conflictMessage(array $r): string
    {
        if ($r['error'] !== 'conflict') {
            return $r['error'];
        }
        $c = $r['conflicts'][0] ?? null;
        return $c === null ? 'Die Ressource ist im gewählten Zeitraum belegt.'
            : 'Die Ressource „' . $c['resource_name'] . '“ ist im gewählten Zeitraum schon belegt (' . $c['purpose'] . ', ' . Planner::describe((string)$c['starts_at'], (string)$c['ends_at'], (int)$c['all_day'] === 1) . '). Es wurde nichts geändert.';
    }

    /** @param array<string,mixed> $v @param list<string> $errors */
    private static function showForm(string $token, array $series, array $b, array $v, array $errors, int $status, ?array $occ = null): void
    {
        $busy = $occ !== null ? Repository::busyResourceIds($occ['start'], $occ['end'], (int)$b['id']) : [];
        $siblings = (int)Db::value('SELECT COUNT(*) FROM bookings WHERE series_id = ? AND starts_at > ? AND ends_at > ?', [$series['id'], $b['starts_at'], Time::nowUtc()]);
        View::page('manage/edit', [
            'title' => 'Buchung ändern', 'token' => $token, 'b' => $b, 'v' => $v, 'errors' => $errors,
            'resources' => Repository::activeResources(), 'busy' => $busy, 'running' => $b['starts_at'] <= Time::nowUtc(),
            'hasFollowing' => $siblings > 0,
        ], $status);
    }
}
