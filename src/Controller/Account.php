<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Controller;

use App\Audit;
use App\Auth;
use App\Db;
use App\Flash;
use App\Request;
use App\Validate;
use App\View;

defined('APP_ROOT') or exit;

/** Eigenes Passwort ändern. */
final class Account
{
    public static function form(): void
    {
        View::render('admin/password', ['title' => 'Passwort ändern', 'nav' => 'account']);
    }

    public static function submit(): void
    {
        $user = Auth::requireAdmin();

        $current = Request::post('current');
        [$new, $error] = Validate::newPassword(Request::post('new'), Request::post('new2'), (string)$user['email']);

        if (!password_verify($current, (string)($user['password_hash'] ?? ''))) {
            $error = 'Das aktuelle Passwort ist nicht korrekt.';
        } elseif ($error === null && hash_equals($current, $new)) {
            $error = 'Das neue Passwort muss sich vom aktuellen unterscheiden.';
        }

        if ($error !== null) {
            Flash::add('error', $error);
            redirect(url('/admin/passwort'));
        }

        Auth::setPassword((int)$user['id'], $new, true);
        Audit::log('passwort_geaendert');
        Flash::add('ok', 'Das Passwort wurde geändert.');
        redirect(url('/admin'));
    }
}
