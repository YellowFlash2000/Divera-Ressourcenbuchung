<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Controller;

use App\Access;
use App\Audit;
use App\Auth;
use App\Booking\BookingMail;
use App\Booking\Form;
use App\Booking\Planner;
use App\Booking\Repository;
use App\Divera\Events;
use App\Booking\Service;
use App\RateLimiter;
use App\Request;
use App\Security;
use App\Settings;
use App\Time;
use App\View;

defined('APP_ROOT') or exit;

/** Buchungsformular, Bestätigung und Gesamtliste für Nutzer mit Zugangslink. */
final class Book
{
    private const HOUR = 3600;
    private const PER_PAGE = 50;

    /** Vorbelegte Formularwerte. @return array<string,mixed> */
    public static function defaults(): array
    {
        $today = Time::fmt(Time::nowUtc(), 'Y-m-d');
        return [
            'purpose' => '', 'name' => '', 'email' => '',
            'start_date' => $today, 'start_time' => '19:00',
            'end_date' => $today, 'end_time' => '21:00', 'all_day' => '0',
            'rec_type' => 'none', 'rec_interval' => '1', 'rec_nth' => '1', 'rec_weekday' => '1',
            'rec_end' => 'count', 'rec_until' => '', 'rec_count' => '10',
            'rec_weekdays' => [], 'resources' => [], 'divera_event' => '',
        ];
    }

    public static function form(): void
    {
        $v = self::defaults();
        $id = is_string($_GET['divera'] ?? null) && ctype_digit($_GET['divera']) && strlen($_GET['divera']) <= 12 ? (int)$_GET['divera'] : 0;
        $event = $id > 0 && Events::enabled() ? Events::find($id) : null;
        if ($event !== null) {
            $v = array_merge($v, Events::formValues($event), ['divera_event' => (string)$id]);
        }
        self::showForm($v, [], 200);
    }

    /**
     * Prüft die Wahl eines Divera-Termins. Liefert den Termin (oder null) und eine Fehlermeldung.
     *
     * @return array{0:?array<string,mixed>,1:?string}
     */
    private static function diveraChoice(array $post): array
    {
        $raw = $post['divera_event'] ?? '';
        if (!is_string($raw) || $raw === '') {
            return [null, null];
        }
        if (!preg_match('/^\d{1,12}$/', $raw) || !Events::enabled()) {
            return [null, 'Der gewählte Divera-Termin ist ungültig.'];
        }
        $event = Events::find((int)$raw);
        if ($event === null) {
            return [null, 'Der gewählte Divera-Termin ist nicht mehr vorhanden (Divera hat ihn gelöscht oder geändert). Bitte noch einmal wählen oder ohne Divera-Termin buchen.'];
        }
        return [$event, null];
    }

    public static function submit(): void
    {
        if (Request::post('website') !== '') {
            View::page('public/message', ['title' => 'Anfrage abgelehnt', 'message' => 'Die Anfrage konnte nicht verarbeitet werden.', 'publicNav' => 'buchen', 'canNavigate' => true], 400);
            return;
        }
        $ipBucket = 'book:' . Security::ipHash();
        if (RateLimiter::count($ipBucket, self::HOUR) >= Settings::int('booking_limit_ip')) {
            View::page('public/message', ['title' => 'Zu viele Buchungen', 'message' => 'Von diesem Anschluss aus wurden in der letzten Stunde sehr viele Buchungen angelegt. Bitte versuchen Sie es später erneut.', 'publicNav' => 'buchen', 'canNavigate' => true], 429);
            return;
        }

        [$event, $diveraError] = self::diveraChoice($_POST);
        $post = $_POST;
        if ($event !== null) {
            $post['rec_type'] = 'none';   // Zu einem Divera-Termin gibt es nur Einzelbuchungen
        }
        $f = Form::parse($post, false);
        if ($diveraError !== null) {
            $f['errors'][] = $diveraError;
            $f['v']['divera_event'] = '';
        }
        if ($f['errors'] !== []) {
            self::showForm($f['v'], $f['errors'], 422);
            return;
        }
        $mailBucket = 'bookmail:' . substr(hash('sha256', $f['v']['email']), 0, 32);
        if (RateLimiter::count($mailBucket, self::HOUR) >= Settings::int('booking_limit_mail')) {
            self::showForm($f['v'], ['Für diese E-Mail-Adresse wurden in der letzten Stunde schon mehrere Buchungen bestätigt. Bitte versuchen Sie es später erneut.'], 429);
            return;
        }

        $isSeries = $f['rule'] !== null;
        $confirm = Request::post('confirm');
        if ($isSeries && $confirm === '') {
            self::showPreview($f);
            return;
        }

        $token = Security::token(32);
        $mode = $confirm === 'skip' ? 'skip' : 'strict';
        $allDay = $f['v']['all_day'] === '1';
        $result = Service::create(
            ['token_hash' => hash('sha256', $token), 'name' => $f['v']['name'], 'email' => $f['v']['email'], 'recurrence' => $f['rule'], 'user_id' => null]
            + ($event !== null ? ['divera_event_id' => (int)$event['divera_id'], 'divera_title' => (string)$event['title']] : []),
            $f['v']['purpose'], $allDay, $f['occurrences'], $f['resourceIds'], $mode
        );
        if (!$result['ok']) {
            if ($result['error'] === 'conflict' || $isSeries) {
                if ($isSeries) {
                    self::showPreview($f, ['Inzwischen hat sich die Belegung geändert. Bitte prüfen Sie die Vorschau noch einmal.']);
                    return;
                }
                $c = $result['skipped'][0]['conflicts'][0] ?? null;
                $msg = $c === null
                    ? 'Die Ressource ist im gewählten Zeitraum schon belegt.'
                    : 'Die Ressource „' . $c['resource_name'] . '“ ist im gewählten Zeitraum schon belegt (' . $c['purpose'] . ', ' . Planner::describe((string)$c['starts_at'], (string)$c['ends_at'], (int)$c['all_day'] === 1) . '). Es wurde nichts gebucht.';
                self::showForm($f['v'], [$msg], 409, $f['occurrences'][0] ?? null);
                return;
            }
            self::showForm($f['v'], [$result['error']], 422);
            return;
        }

        RateLimiter::hit($ipBucket, self::HOUR);
        RateLimiter::hit($mailBucket, self::HOUR);

        $booked = array_values(array_filter($f['occurrences'], static function (array $o) use ($result): bool {
            return !in_array($o['start'], array_map(static fn(array $s): string => $s['occ']['start'], $result['skipped']), true);
        }));
        $names = [];
        foreach (Repository::activeResources() as $r) {
            if (in_array((int)$r['id'], $f['resourceIds'], true)) {
                $names[] = (string)$r['name'];
            }
        }
        Audit::log('buchung_angelegt', $f['v']['purpose'] . ' (' . implode(', ', $names) . '), ' . count($booked) . ' Buchung(en)' . ($booked !== [] ? ', erster: ' . Planner::describe($booked[0]['start'], $booked[0]['end'], $allDay, true) : '') . ($result['skipped'] !== [] ? ', ' . count($result['skipped']) . ' wegen Konflikten übersprungen' : '') . ($event !== null ? ', zu Divera-Termin „' . $event['title'] . '“ (Nr. ' . $event['divera_id'] . ')' : ''), Audit::booker($f['v']['name']));
        $editUrl = absUrl('/t/' . $token);
        [$mailOk] = BookingMail::confirmation($f['v']['email'], $f['v']['name'], $f['v']['purpose'], $allDay, $booked, $names, $f['rule'], $editUrl, count($result['skipped']));

        $_SESSION['done'] = [
            'url' => $editUrl, 'count' => count($booked), 'skipped' => count($result['skipped']), 'mail' => $mailOk,
            'email' => $f['v']['email'], 'purpose' => $f['v']['purpose'], 'names' => $names, 'allDay' => $allDay,
            'first' => $booked[0] ?? null, 'rule' => Planner::describeRule($f['rule']),
        ];
        redirect(url('/buchen/fertig'));
    }

    /** Zurück zum Formular mit den bisherigen Eingaben (von der Vorschau aus). */
    public static function back(): void
    {
        self::showForm(Form::parse($_POST, false)['v'], [], 200);
    }

    public static function done(): void
    {
        $d = $_SESSION['done'] ?? null;
        if (!is_array($d)) {
            redirect(url('/buchen'));
        }
        View::page('booking/done', ['title' => 'Buchung angelegt', 'publicNav' => 'buchen', 'canNavigate' => true, 'd' => $d]);
    }

    public static function free(): void
    {
        if (!Access::valid() || !Access::canBook()) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo '{"busy":[]}';
            return;
        }
        Availability::respond();
    }

    public static function all(): void
    {
        $now = Time::nowUtc();
        $before = null;   // „Alle Einträge“ hat kein Enddatum (Blättern über die Seiten)
        $bookBefore = (new \DateTimeImmutable($now, new \DateTimeZone('UTC')))->modify('+' . Settings::int('max_lead_months') . ' months')->format('Y-m-d H:i:s');
        $resources = Repository::activeResources();
        $filter = isset($_GET['res']) && is_string($_GET['res']) && ctype_digit($_GET['res']) ? (int)$_GET['res'] : null;
        if ($filter !== null && !in_array($filter, array_map(static fn(array $r): int => (int)$r['id'], $resources), true)) {
            $filter = null;
        }
        $page = max(1, isset($_GET['seite']) && is_string($_GET['seite']) ? (int)$_GET['seite'] : 1);

        // Divera-Termine ohne Buchung: Voreinstellung aus den Einstellungen, per Haken in dieser Ansicht umschaltbar.
        // Bei einem Ressourcenfilter entfallen sie, weil sie keine Ressourcen haben.
        $diveraAvailable = Events::enabled() && Settings::bool('divera_show_all');
        $diveraParam = $_GET['divera'] ?? null;
        $showDivera = $diveraAvailable && $filter === null && ($diveraParam === null || $diveraParam === '' ? true : $diveraParam === '1');
        if (isset($_GET['filter']) && $diveraParam === null) {
            $showDivera = false;   // Formular abgeschickt, Haken nicht gesetzt
        }

        $total = Repository::countUpcoming($now, $before, $filter);
        if ($showDivera) {
            $total += Events::countUnbooked($now, $before);
        }
        $pages = max(1, (int)ceil($total / self::PER_PAGE));
        $page = min($page, $pages);
        if ($showDivera) {
            $head = $page * self::PER_PAGE;
            $merged = Events::merge(Repository::upcoming($now, $before, $head, 0, $filter), Events::upcomingUnbooked($now, $before, $head));
            $items = array_slice($merged, ($page - 1) * self::PER_PAGE, self::PER_PAGE);
        } else {
            $items = Repository::upcoming($now, $before, self::PER_PAGE, ($page - 1) * self::PER_PAGE, $filter);
        }

        View::page('booking/all', [
            'title' => 'Alle Einträge', 'publicNav' => 'alle', 'canNavigate' => true,
            'items' => $items, 'resources' => $resources, 'filter' => $filter, 'diveraAvailable' => $diveraAvailable, 'showDivera' => $showDivera,
            'showText' => Settings::bool('divera_show_text'), 'canBook' => Access::canBook(), 'bookBefore' => $bookBefore,
            'page' => $page, 'pages' => $pages, 'total' => $total, 'now' => $now,
        ]);
    }

    /**
     * Auswahl der kommenden Divera-Termine fürs Formular (leer, wenn Divera aus ist).
     *
     * @return list<array{id:int,label:string,vals:array<string,string>}>
     */
    private static function diveraOptions(string $selected): array
    {
        if (!Events::enabled()) {
            return [];
        }
        $now = Time::nowUtc();
        $before = (new \DateTimeImmutable($now, new \DateTimeZone('UTC')))->modify('+' . Settings::int('max_lead_months') . ' months')->format('Y-m-d H:i:s');
        $out = [];
        foreach (Events::selectable($now, $before) as $e) {
            $out[] = [
                'id' => (int)$e['divera_id'],
                'label' => Planner::describe((string)$e['starts_at'], (string)$e['ends_at'], (int)$e['all_day'] === 1) . ': ' . mb_strimwidth((string)$e['title'], 0, 60, '…'),
                'vals' => Events::formValues($e),
            ];
        }
        return $out;
    }

    /** @param array<string,mixed> $v @param list<string> $errors */
    private static function showForm(array $v, array $errors, int $status, ?array $occ = null): void
    {
        $busy = [];
        if ($occ !== null) {
            $busy = Repository::busyResourceIds($occ['start'], $occ['end']);
        }
        View::page('booking/form', [
            'title' => 'Neue Buchung', 'publicNav' => 'buchen', 'canNavigate' => true,
            'v' => $v, 'errors' => $errors, 'resources' => Repository::activeResources(), 'busy' => $busy,
            'diveraOptions' => self::diveraOptions((string)($v['divera_event'] ?? '')),
        ], $status);
    }

    /** @param array<string,mixed> $f Ergebnis von Form::parse @param list<string> $errors */
    private static function showPreview(array $f, array $errors = []): void
    {
        $preview = Service::preview($f['occurrences'], $f['resourceIds']);
        $free = count(array_filter($preview, static fn(array $p): bool => $p['conflicts'] === [] && !$p['own']));
        View::page('booking/confirm', [
            'title' => 'Buchungen prüfen', 'publicNav' => 'buchen', 'canNavigate' => true,
            'v' => $f['v'], 'errors' => $errors, 'preview' => $preview, 'free' => $free, 'allDay' => $f['v']['all_day'] === '1',
            'rule' => Planner::describeRule($f['rule']),
            'resourceNames' => array_values(array_map(static fn(array $r): string => (string)$r['name'], array_filter(Repository::activeResources(), static fn(array $r): bool => in_array((int)$r['id'], $f['resourceIds'], true)))),
        ]);
    }
}
