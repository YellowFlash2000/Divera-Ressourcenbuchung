<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Controller;

use App\AccountMail;
use App\Audit;
use App\Auth;
use App\Db;
use App\Flash;
use App\Request;
use App\Time;
use App\Validate;
use App\View;

defined('APP_ROOT') or exit;

/** Benutzerverwaltung: Alle Benutzer haben alle Rechte. */
final class Users
{
    public static function index(array $old = [], array $errors = [], int $status = 200): void
    {
        $me = Auth::requireAdmin();

        View::render('admin/users', [
            'title'  => 'Benutzer',
            'nav'    => 'users',
            'users'  => Db::all('SELECT id, email, display_name, last_login_at, locked_until, password_hash FROM users ORDER BY display_name, email'),
            'old'    => $old,
            'errors' => $errors,
            'now'    => Time::nowUtc(),
            'meId'   => (int)$me['id'],
        ], $status);
    }

    public static function create(): void
    {

        [$email, $e1] = Validate::emailAddress(Request::post('email'));
        [$display, $e2] = Validate::displayName(Request::post('display_name'));
        $errors = array_values(array_filter([$e1, $e2]));

        if ($e1 === null && Db::value('SELECT 1 FROM users WHERE LOWER(email) = LOWER(?)', [$email]) !== null) {
            $errors[] = 'Zu dieser E-Mail-Adresse gibt es schon einen Benutzer.';
        }
        if ($errors) {
            self::index(['email' => $email, 'display_name' => $display], $errors, 422);
            return;
        }

        $id = Db::insert(
            'INSERT INTO users (email, display_name, password_hash, created_at) VALUES (?, ?, NULL, ?)',
            [$email, $display, Time::nowUtc()]
        );
        Audit::log('benutzer_angelegt', 'Benutzer: ' . $email);

        [$ok, $info, $link] = AccountMail::sendInvitation(['id' => $id, 'email' => $email, 'display_name' => $display]);
        if ($ok) {
            Flash::add('ok', 'Der Benutzer „' . $display . '“ wurde angelegt. Eine E-Mail mit dem Einladungslink (7 Tage gültig) ist unterwegs.');
        } else {
            Flash::add('warn', 'Der Benutzer „' . $display . '“ wurde angelegt, die Einladung konnte aber nicht verschickt werden: ' . $info
                . ' Geben Sie dem Benutzer diesen Link selbst weiter (7 Tage gültig, nur einmal verwendbar): ' . $link);
        }
        redirect(url('/admin/benutzer'));
    }

    /** Schickt dem Benutzer einen Link zum Festlegen des Passworts: eine neue Einladung (7 Tage), solange noch kein Passwort vergeben ist, sonst einen Reset-Link. */
    public static function sendLink(int $id): void
    {
        $me = Auth::requireAdmin();

        $target = Db::one('SELECT id, email, display_name, password_hash FROM users WHERE id = ?', [$id]);
        if ($target === null) {
            Flash::add('error', 'Benutzer nicht gefunden.');
        } elseif ((int)$target['id'] === (int)$me['id']) {
            Flash::add('error', 'Das eigene Passwort ändern Sie unter „Passwort ändern“.');
        } else {
            $invite = (string)($target['password_hash'] ?? '') === '';
            [$ok, $info, $link] = $invite ? AccountMail::sendInvitation($target) : AccountMail::sendResetLink($target);
            Audit::log($invite ? 'einladung_gesendet' : 'passwortlink_gesendet', ($ok ? 'an ' : 'fehlgeschlagen an ') . $target['email']);
            if ($ok) {
                Flash::add('ok', 'Eine E-Mail mit einem Link zum Festlegen des Passworts wurde an ' . $target['email'] . ' geschickt.');
            } else {
                Flash::add('error', $info . ' Geben Sie dem Benutzer diesen Link selbst weiter (nur einmal verwendbar): ' . $link);
            }
        }
        redirect(url('/admin/benutzer'));
    }

    public static function delete(int $id): void
    {
        $me = Auth::requireAdmin();

        $target = Db::one('SELECT id, email, display_name FROM users WHERE id = ?', [$id]);
        if ($target === null) {
            Flash::add('error', 'Benutzer nicht gefunden.');
        } elseif ((int)$target['id'] === (int)$me['id']) {
            Flash::add('error', 'Das eigene Konto kann nicht gelöscht werden.');
        } elseif ((int)Db::value('SELECT COUNT(*) FROM users') <= 1) {
            Flash::add('error', 'Der letzte Benutzer kann nicht gelöscht werden.');
        } else {
            Db::run('DELETE FROM users WHERE id = ?', [$target['id']]);
            Audit::log('benutzer_geloescht', 'Benutzer: ' . $target['email']);
            Flash::add('ok', 'Der Benutzer „' . $target['display_name'] . '“ wurde gelöscht.');
        }
        redirect(url('/admin/benutzer'));
    }
}
