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
use App\RateLimiter;
use App\Request;
use App\Security;
use App\Time;
use App\Validate;
use App\View;

defined('APP_ROOT') or exit;

/** "Passwort vergessen" und Vergabe des ersten Passworts neuer Benutzer. */
final class PasswordReset
{
    public static function forgotForm(): void
    {
        if (Auth::user() !== null) {
            redirect(url('/admin'));
        }
        View::render('admin/forgot', ['title' => 'Passwort vergessen']);
    }

    public static function forgotSubmit(): void
    {
        Auth::start();

        $email = strtolower(trim(Request::post('email')));
        $ipBucket = 'forgot-ip:' . Security::ipHash();
        $mailBucket = 'forgot-mail:' . substr(hash('sha256', $email), 0, 24);
        $limited = RateLimiter::count($ipBucket, 3600) >= 10 || RateLimiter::count($mailBucket, 3600) >= 3;
        RateLimiter::hit($ipBucket, 3600);
        RateLimiter::hit($mailBucket, 3600);

        if ($limited) {
            Flash::add('error', 'Zu viele Anfragen. Bitte in einer Stunde erneut versuchen.');
            redirect(url('/admin/passwort-vergessen'));
        }

        $user = Validate::email($email) ? Db::one('SELECT id, email, display_name FROM users WHERE LOWER(email) = LOWER(?)', [$email]) : null;
        if ($user !== null) {
            [$ok, $info] = AccountMail::sendResetLink($user);
            if (!$ok) {
                Audit::log('passwort_mail_fehlgeschlagen', 'an ' . $user['email'] . ': ' . $info, ['id' => null, 'actor' => '(System)']);
            }
        }
        // Immer dieselbe Antwort: Sie verrät nicht, ob die Adresse bekannt ist.
        Flash::add('ok', 'Wenn zu dieser E-Mail-Adresse ein Zugang besteht, wurde eine Nachricht mit einem Link zum Festlegen des Passworts verschickt. Bitte auch den Spam-Ordner prüfen.');
        redirect(url('/admin/login'));
    }

    public static function resetForm(string $token): void
    {
        $row = self::find($token);
        if ($row === null) {
            self::invalid();
            return;
        }
        View::render('admin/reset', ['title' => 'Passwort festlegen', 'token' => $token, 'name' => (string)$row['display_name']]);
    }

    public static function resetSubmit(string $token): void
    {
        Auth::start();
        $row = self::find($token);
        if ($row === null) {
            self::invalid();
            return;
        }

        [$new, $error] = Validate::newPassword(Request::post('new'), Request::post('new2'), (string)$row['email']);
        if ($error !== null) {
            Flash::add('error', $error);
            redirect(url('/admin/passwort-neu/' . $token));
        }

        Auth::setPassword((int)$row['user_id'], $new);
        Db::run('DELETE FROM password_resets WHERE user_id = ?', [$row['user_id']]);
        Audit::log('passwort_gesetzt', 'Konto: ' . $row['email'], ['id' => (int)$row['user_id'], 'display_name' => $row['display_name']]);
        Flash::add('ok', 'Das Passwort wurde festgelegt. Sie können sich jetzt anmelden.');
        redirect(url('/admin/login'));
    }

    /** @return array<string,mixed>|null */
    private static function find(string $token): ?array
    {
        $bucket = 'reset-token:' . Security::ipHash();
        if (RateLimiter::count($bucket, 900) >= 10) {
            return null;
        }
        $row = Db::one(
            'SELECT r.user_id, r.expires_at, u.email, u.display_name FROM password_resets r JOIN users u ON u.id = r.user_id WHERE r.token_hash = ?',
            [hash('sha256', $token)]
        );
        if ($row === null || $row['expires_at'] < Time::nowUtc()) {
            RateLimiter::hit($bucket, 900);
            return null;
        }
        return $row;
    }

    private static function invalid(): void
    {
        View::error(410, 'Link nicht mehr gültig', 'Dieser Link ist abgelaufen oder wurde schon verwendet. Auf der Anmeldeseite können Sie über „Passwort vergessen“ einen neuen anfordern.');
    }
}
