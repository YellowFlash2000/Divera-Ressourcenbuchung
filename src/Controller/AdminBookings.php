<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Controller;

use App\Audit;
use App\Auth;
use App\Booking\BookingMail;
use App\Booking\Form;
use App\Booking\Planner;
use App\Booking\Repository;
use App\Booking\Service;
use App\Db;
use App\Divera\Events;
use App\Flash;
use App\Request;
use App\Time;
use App\View;

defined('APP_ROOT') or exit;

/** Buchungen im Verwaltungsbereich: ansehen, anlegen, ändern, löschen, überschreiben. */
final class AdminBookings
{
    private const PER_PAGE = 50;

    public static function index(): void
    {
        $q = trim(is_string($_GET['q'] ?? null) ? Request::clean((string)$_GET['q']) : '');
        $past = ($_GET['alt'] ?? '') === '1';
        $divera = in_array($_GET['divera'] ?? '', ['1', '0'], true) ? (string)$_GET['divera'] : '';   // '' = alle, 1 = nur Divera, 0 = ohne Divera
        $where = [];
        $params = [];
        if (!$past) {
            $where[] = 'b.ends_at > ?';
            $params[] = Time::nowUtc();
        }
        if ($divera === '1') {
            $where[] = 'b.divera_event_id IS NOT NULL';
        } elseif ($divera === '0') {
            $where[] = 'b.divera_event_id IS NULL';
        }
        if ($q !== '') {
            $like = '%' . strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $where[] = "(b.purpose LIKE ? ESCAPE '!' OR s.contact_name LIKE ? ESCAPE '!' OR s.contact_email LIKE ? ESCAPE '!')";
            array_push($params, $like, $like, $like);
        }
        $cond = $where === [] ? '1=1' : implode(' AND ', $where);
        $total = (int)Db::value('SELECT COUNT(*) FROM bookings b JOIN booking_series s ON s.id = b.series_id WHERE ' . $cond, $params);
        $pages = max(1, (int)ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int)($_GET['seite'] ?? 1)));
        $rows = Db::all(
            // nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string (SQL-Bedingung aus festen Teilen mit Platzhaltern, Werte als Parameter; LIMIT/OFFSET sind Zahlen.)
            'SELECT b.id, b.series_id, b.purpose, b.starts_at, b.ends_at, b.all_day, b.divera_event_id, b.divera_title, (SELECT COUNT(*) FROM divera_events d WHERE d.divera_id = b.divera_event_id) AS divera_present, s.contact_name, s.contact_email, s.created_by_user, '
            . '(SELECT COUNT(*) FROM bookings x WHERE x.series_id = b.series_id) AS series_count '
            . 'FROM bookings b JOIN booking_series s ON s.id = b.series_id WHERE ' . $cond
            . ' ORDER BY b.starts_at, b.id LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
            $params
        );
        View::render('admin/bookings', [
            'title' => 'Buchungen', 'nav' => 'bookings', 'rows' => Repository::withResources($rows),
            'q' => $q, 'past' => $past, 'divera' => $divera,
            'diveraFilter' => \App\Divera\Events::enabled() || (int)Db::value('SELECT COUNT(*) FROM bookings WHERE divera_event_id IS NOT NULL') > 0, 'page' => $page, 'pages' => $pages, 'total' => $total, 'now' => Time::nowUtc(),
        ]);
    }

    public static function createForm(): void
    {
        $v = Book::defaults();
        $v['rec_end'] = 'count';
        if (self::diveraSource($_GET['quelle'] ?? null)) {
            self::showDiveraForm(['name' => '', 'email' => '', 'resources' => [], 'divera_ids' => []], [], 200);
            return;
        }
        self::showForm('new', null, $v, [], 200);
    }

    public static function create(): void
    {
        if (self::diveraSource($_POST['quelle'] ?? null)) {
            self::createFromDivera();
            return;
        }
        $f = Form::parse($_POST, true);
        if ($f['errors'] !== []) {
            self::showForm('new', null, $f['v'], $f['errors'], 422);
            return;
        }
        $allDay = $f['v']['all_day'] === '1';
        $preview = Service::preview($f['occurrences'], $f['resourceIds']);
        $conflicts = array_filter($preview, static fn(array $p): bool => $p['conflicts'] !== [] || $p['own']);
        $confirm = Request::post('confirm');
        $reason = Request::post('reason');
        $mode = 'strict';

        if ($conflicts !== []) {
            if ($confirm === 'skip') {
                $mode = 'skip';
            } elseif ($confirm === 'override') {
                if (trim($reason) === '' || mb_strlen($reason) > 500) {
                    self::conflictPage('new', null, $f, $preview, ['Bitte eine Begründung (höchstens 500 Zeichen) angeben.']);
                    return;
                }
                $mode = 'override';
            } else {
                self::conflictPage('new', null, $f, $preview, []);
                return;
            }
        }

        $admin = Auth::requireAdmin();
        $result = Service::create(
            ['token_hash' => null, 'name' => $f['v']['name'] ?: null, 'email' => $f['v']['email'] ?: null, 'recurrence' => $f['rule'], 'user_id' => (int)$admin['id']],
            $f['v']['purpose'], $allDay, $f['occurrences'], $f['resourceIds'], $mode
        );
        if (!$result['ok']) {
            self::showForm('new', null, $f['v'], [$result['error'] === 'conflict' ? 'Inzwischen hat sich die Belegung geändert. Bitte erneut prüfen.' : $result['error']], 409);
            return;
        }
        $n = count($result['bookingIds']);
        $names = self::resourceNames($f['resourceIds']);
        $detail = $f['v']['purpose'] . ' (' . implode(', ', $names) . '), ' . $n . ' Buchung(en), erster: ' . Planner::describe($f['occurrences'][0]['start'], $f['occurrences'][0]['end'], $allDay, true);
        if ($mode === 'override' && $result['notices'] !== []) {
            Audit::log('termin_ueberschrieben', $detail . '; Begründung: ' . $reason . '; betroffene Ersteller informiert: ' . count($result['notices']));
            $failed = BookingMail::sendNotices($result['notices'], trim($reason), (string)$admin['display_name']);
            if ($failed > 0) {
                Flash::add('warn', $failed . ' Hinweis-Mail(s) an betroffene Ersteller konnten nicht gesendet werden.');
            }
        } elseif ($mode === 'override') {
            Audit::log('termin_ueberschrieben', $detail . '; Begründung: ' . $reason . '; Ersteller ohne E-Mail-Adresse');
        } else {
            Audit::log('termin_angelegt', $detail);
        }
        Flash::add('ok', $n === 1 ? 'Die Buchung wurde angelegt.' : $n . ' Buchungen wurden angelegt' . ($result['skipped'] ? ' (' . count($result['skipped']) . ' wegen Konflikten übersprungen).' : '.'));
        redirect(url('/admin/buchungen'));
    }

    public static function editForm(int $id): void
    {
        $b = self::find($id);
        self::showForm('edit', $b, Manage::valuesOf($b), [], 200);
    }

    public static function update(int $id): void
    {
        $admin = Auth::requireAdmin();
        $b = self::find($id);
        $post = $_POST;
        $post['name'] = (string)($b['contact_name'] ?? '');
        $post['email'] = (string)($b['contact_email'] ?? '');
        unset($post['rec_type']);
        $f = Form::parse($post, true);
        if ($f['errors'] !== []) {
            self::showForm('edit', $b, $f['v'], $f['errors'], 422);
            return;
        }
        $allDay = $f['v']['all_day'] === '1';
        $occ = $f['occurrences'][0];
        $conflicts = Repository::conflicts($f['resourceIds'], $occ['start'], $occ['end'], $id);
        $mode = 'strict';
        $reason = Request::post('reason');
        if ($conflicts !== []) {
            $preview = [['occ' => $occ, 'conflicts' => $conflicts, 'own' => false]];
            if (Request::post('confirm') !== 'override') {
                self::conflictPage('edit', $b, $f, $preview, []);
                return;
            }
            if (trim($reason) === '' || mb_strlen($reason) > 500) {
                self::conflictPage('edit', $b, $f, $preview, ['Bitte eine Begründung (höchstens 500 Zeichen) angeben.']);
                return;
            }
            $mode = 'override';
        }
        $r = Service::update($id, $f['v']['purpose'], $allDay, $occ['start'], $occ['end'], $f['resourceIds'], $mode);
        if (!$r['ok']) {
            self::showForm('edit', $b, $f['v'], [$r['error'] === 'conflict' ? 'Inzwischen hat sich die Belegung geändert. Bitte erneut prüfen.' : $r['error']], 409);
            return;
        }
        $oldNames = array_map(static fn(array $x): string => (string)$x['name'], $b['resources']);
        $changes = Audit::diff(
            ['Zweck' => (string)$b['purpose'], 'Zeitraum' => Planner::describe((string)$b['starts_at'], (string)$b['ends_at'], (int)$b['all_day'] === 1, true), 'Ressourcen' => implode(', ', $oldNames)],
            ['Zweck' => $f['v']['purpose'], 'Zeitraum' => Planner::describe($occ['start'], $occ['end'], $allDay, true), 'Ressourcen' => implode(', ', self::resourceNames($f['resourceIds']))]
        );
        $detail = 'Buchung ' . $b['purpose'] . ' – ' . ($changes !== '' ? $changes : 'keine inhaltliche Änderung');
        if ($mode === 'override') {
            Audit::log('termin_ueberschrieben', $detail . '; Begründung: ' . $reason . '; betroffene Ersteller informiert: ' . count($r['notices']));
            $failed = BookingMail::sendNotices($r['notices'], trim($reason), (string)$admin['display_name']);
            if ($failed > 0) {
                Flash::add('warn', $failed . ' Hinweis-Mail(s) an betroffene Ersteller konnten nicht gesendet werden.');
            }
        } else {
            Audit::log('termin_geaendert', $detail);
        }
        Flash::add('ok', 'Die Buchung wurde gespeichert.');
        redirect(url('/admin/buchungen'));
    }

    public static function delete(int $id): void
    {
        $admin = Auth::requireAdmin();
        $b = self::find($id);
        $scope = Request::post('scope') === 'series' ? 'series' : 'one';
        $reason = trim(Request::post('reason'));
        $hasMail = !empty($b['contact_email']);
        if ($hasMail && ($reason === '' || mb_strlen($reason) > 500)) {
            Flash::add('error', 'Bitte eine Begründung (höchstens 500 Zeichen) angeben. Der Ersteller wird per E-Mail informiert.');
            redirect(url('/admin/buchungen/' . $id));
        }
        $targets = $scope === 'series' ? Repository::seriesBookings((int)$b['series_id']) : [$b];
        foreach ($targets as $t) {
            Service::delete((int)$t['id']);
        }
        $when = Planner::describe((string)$b['starts_at'], (string)$b['ends_at'], (int)$b['all_day'] === 1, true);
        Audit::log('termin_geloescht', $b['purpose'] . ', ' . $when . ', ' . count($targets) . ' Buchung(en)' . ($reason !== '' ? '; Begründung: ' . $reason : ''));
        if ($hasMail) {
            $names = array_map(static fn(array $r): string => (string)$r['name'], $b['resources']);
            [$ok] = BookingMail::adminNotice([
                'email' => (string)$b['contact_email'], 'name' => (string)($b['contact_name'] ?? ''), 'purpose' => (string)$b['purpose'],
                'start' => (string)$b['starts_at'], 'end' => (string)$b['ends_at'], 'all_day' => (int)$b['all_day'] === 1,
                'resources' => $names, 'deleted' => true, 'count' => count($targets),
            ], $reason, (string)$admin['display_name']);
            if (!$ok) {
                Flash::add('warn', 'Die Hinweis-Mail an den Ersteller konnte nicht gesendet werden.');
            }
        }
        Flash::add('ok', count($targets) === 1 ? 'Die Buchung wurde gelöscht.' : count($targets) . ' Buchungen wurden gelöscht.');
        redirect(url('/admin/buchungen'));
    }

    public static function free(): void
    {
        $id = is_string($_GET['id'] ?? null) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : null;
        Availability::respond($id);
    }

    // --- Buchungen aus Divera-Terminen ------------------------------------------------------------------

    /** Mehrere Divera-Termine auf einmal buchen: Zweck, Zeiten und Verknüpfung kommen unverändert aus Divera. */
    private static function createFromDivera(): void
    {
        $admin = Auth::requireAdmin();
        $v = self::diveraValues($_POST);
        $errors = [];
        if ($v['name'] !== '' && mb_strlen($v['name']) > 100) {
            $errors[] = 'Der Name darf höchstens 100 Zeichen lang sein.';
        }
        if ($v['email'] !== '' && !\App\Validate::email($v['email'])) {
            $errors[] = 'Die E-Mail-Adresse ist ungültig.';
        }
        $resourceIds = $v['resources'];
        if ($resourceIds === []) {
            $errors[] = 'Bitte mindestens eine Ressource auswählen.';
        } else {
            // nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string (Es werden nur mit intval() umgewandelte Zahlen eingesetzt.)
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
        $occurrences = [];
        if ($v['divera_ids'] === []) {
            $errors[] = 'Bitte mindestens einen Divera-Termin auswählen.';
        }
        $now = Time::nowUtc();
        foreach ($v['divera_ids'] as $id) {
            $e = Events::find($id);
            if ($e === null) {
                $errors[] = 'Ein ausgewählter Divera-Termin ist nicht mehr vorhanden. Bitte die Auswahl prüfen.';
                break;
            }
            if ((string)$e['ends_at'] <= $now) {
                $errors[] = 'Der Divera-Termin „' . (string)$e['title'] . '“ ist bereits beendet.';
                continue;
            }
            $start = Time::toLocal((string)$e['starts_at']);
            $title = trim((string)$e['title']);
            $occurrences[] = [
                'date' => $start !== null ? $start->format('Y-m-d') : '', 'start' => (string)$e['starts_at'], 'end' => (string)$e['ends_at'],
                'purpose' => mb_substr($title !== '' ? $title : 'Divera-Termin', 0, 150), 'all_day' => (int)$e['all_day'] === 1,
                'divera_id' => (int)$e['divera_id'], 'divera_title' => mb_substr($title, 0, 190),
            ];
        }
        if ($errors !== []) {
            self::showDiveraForm($v, $errors, 422);
            return;
        }
        usort($occurrences, static fn(array $a, array $b): int => [$a['start'], $a['divera_id']] <=> [$b['start'], $b['divera_id']]);

        $preview = Service::preview($occurrences, $resourceIds);
        $conflicts = array_filter($preview, static fn(array $p): bool => $p['conflicts'] !== [] || $p['own']);
        $confirm = Request::post('confirm');
        $reason = Request::post('reason');
        $mode = 'strict';
        if ($conflicts !== []) {
            if ($confirm === 'skip') {
                $mode = 'skip';
            } elseif ($confirm === 'override') {
                if (trim($reason) === '' || mb_strlen($reason) > 500) {
                    self::diveraConflictPage($v, $preview, ['Bitte eine Begründung (höchstens 500 Zeichen) angeben.']);
                    return;
                }
                $mode = 'override';
            } else {
                self::diveraConflictPage($v, $preview, []);
                return;
            }
        }

        $result = Service::create(
            ['token_hash' => null, 'name' => $v['name'] ?: null, 'email' => $v['email'] ?: null, 'recurrence' => null, 'user_id' => (int)$admin['id']],
            '', false, $occurrences, $resourceIds, $mode
        );
        if (!$result['ok']) {
            self::showDiveraForm($v, [$result['error'] === 'conflict' ? 'Inzwischen hat sich die Belegung geändert. Bitte erneut prüfen.' : $result['error']], 409);
            return;
        }
        $n = count($result['bookingIds']);
        $titles = array_map(static fn(array $o): string => (string)$o['purpose'], $occurrences);
        $detail = 'Aus Divera-Terminen: ' . implode('; ', array_slice($titles, 0, 3)) . (count($titles) > 3 ? ' u. a.' : '')
            . ' (' . implode(', ', self::resourceNames($resourceIds)) . '), ' . $n . ' Buchung(en), erster: '
            . Planner::describe($occurrences[0]['start'], $occurrences[0]['end'], (bool)$occurrences[0]['all_day'], true);
        if ($mode === 'override' && $result['notices'] !== []) {
            Audit::log('termin_ueberschrieben', $detail . '; Begründung: ' . $reason . '; betroffene Ersteller informiert: ' . count($result['notices']));
            $failed = BookingMail::sendNotices($result['notices'], trim($reason), (string)$admin['display_name']);
            if ($failed > 0) {
                Flash::add('warn', $failed . ' Hinweis-Mail(s) an betroffene Ersteller konnten nicht gesendet werden.');
            }
        } elseif ($mode === 'override') {
            Audit::log('termin_ueberschrieben', $detail . '; Begründung: ' . $reason . '; Ersteller ohne E-Mail-Adresse');
        } else {
            Audit::log('termin_angelegt', $detail);
        }
        Flash::add('ok', $n === 1 ? 'Die Buchung wurde angelegt.' : $n . ' Buchungen wurden angelegt' . ($result['skipped'] ? ' (' . count($result['skipped']) . ' wegen Konflikten übersprungen).' : '.'));
        redirect(url('/admin/buchungen'));
    }

    /** Ist die Quelle „Divera-Termine“ gewählt (und die Anbindung eingerichtet)? */
    private static function diveraSource(mixed $value): bool
    {
        return $value === 'divera' && Events::enabled();
    }

    /**
     * @param array<string,mixed> $post
     * @return array{name:string,email:string,resources:list<int>,divera_ids:list<int>}
     */
    private static function diveraValues(array $post): array
    {
        $ids = [];
        foreach ((array)($post['divera_ids'] ?? []) as $x) {
            if (is_string($x) && preg_match('/^\d{1,12}$/', $x) === 1) {
                $ids[(int)$x] = (int)$x;
            }
        }
        $res = [];
        foreach ((array)($post['resources'] ?? []) as $x) {
            if (is_string($x) && ctype_digit($x) && strlen($x) < 10) {
                $res[(int)$x] = (int)$x;
            }
        }
        $res = array_values($res);
        sort($res);
        $text = static fn(string $k): string => is_string($post[$k] ?? null) ? Request::clean((string)$post[$k]) : '';
        return [
            'name' => \App\Validate::collapse($text('name')), 'email' => strtolower(trim($text('email'))),
            'resources' => $res, 'divera_ids' => array_values($ids),
        ];
    }

    /** @param array<string,mixed> $v @param list<string> $errors */
    private static function showDiveraForm(array $v, array $errors, int $status): void
    {
        $v += ['name' => '', 'email' => '', 'resources' => [], 'divera_ids' => []];
        $choices = Events::adminChoices(Time::nowUtc());
        View::render('admin/booking_form', [
            'title' => 'Buchung anlegen', 'nav' => 'bookings', 'mode' => 'new', 'b' => null, 'v' => $v, 'errors' => $errors,
            'resources' => Repository::activeResources(), 'busy' => [], 'source' => 'divera',
            'choices' => $choices, 'choicesFull' => count($choices) >= 1000, 'now' => Time::nowUtc(),
        ], $status);
    }

    /** @param array<string,mixed> $v @param list<array<string,mixed>> $preview @param list<string> $errors */
    private static function diveraConflictPage(array $v, array $preview, array $errors): void
    {
        View::render('admin/divera_conflicts', [
            'title' => 'Konflikte', 'nav' => 'bookings', 'v' => $v, 'preview' => $preview, 'errors' => $errors,
            'allDay' => false, 'free' => count(array_filter($preview, static fn(array $p): bool => $p['conflicts'] === [] && !$p['own'])),
        ], $errors === [] ? 200 : 422);
    }

    // --- intern ---------------------------------------------------------------------------------------

    /** @return array<string,mixed> */
    private static function find(int $id): array
    {
        $b = Repository::find($id);
        if ($b === null) {
            Flash::add('error', 'Diese Buchung existiert nicht (mehr).');
            redirect(url('/admin/buchungen'));
        }
        return $b;
    }

    /** @param list<int> $ids @return list<string> */
    private static function resourceNames(array $ids): array
    {
        $names = [];
        foreach (Db::all('SELECT id, name FROM resources ORDER BY sort_order, name') as $r) {
            if (in_array((int)$r['id'], $ids, true)) {
                $names[] = (string)$r['name'];
            }
        }
        return $names;
    }

    /** @param array<string,mixed> $v @param list<string> $errors */
    private static function showForm(string $mode, ?array $b, array $v, array $errors, int $status): void
    {
        View::render('admin/booking_form', [
            'title' => $mode === 'new' ? 'Buchung anlegen' : 'Buchung bearbeiten', 'nav' => 'bookings',
            'mode' => $mode, 'b' => $b, 'v' => $v, 'errors' => $errors,
            'resources' => Repository::activeResources(), 'busy' => [],
        ], $status);
    }

    /** Warnung mit allen betroffenen Buchungen, Begründung und ausdrücklicher Bestätigung. */
    private static function conflictPage(string $mode, ?array $b, array $f, array $preview, array $errors): void
    {
        View::render('admin/booking_conflicts', [
            'title' => 'Konflikte', 'nav' => 'bookings', 'mode' => $mode, 'b' => $b, 'f' => $f, 'v' => $f['v'], 'preview' => $preview,
            'errors' => $errors, 'allDay' => $f['v']['all_day'] === '1', 'isSeries' => $f['rule'] !== null,
            'free' => count(array_filter($preview, static fn(array $p): bool => $p['conflicts'] === [] && !$p['own'])),
        ], $errors === [] ? 200 : 422);
    }
}
