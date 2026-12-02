<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Controller;

use App\Audit;
use App\Auth;
use App\Flash;
use App\Request;
use App\View;

defined('APP_ROOT') or exit;

final class Login
{
    public static function form(): void
    {
        if (Auth::user() !== null) {
            redirect(url('/admin'));
        }
        View::render('admin/login', ['title' => 'Anmelden']);
    }

    public static function submit(): void
    {
        Auth::start();

        [$user, $error] = Auth::attempt(trim(Request::post('email')), Request::post('password'));
        if ($user === null) {
            Flash::add('error', $error);
            redirect(url('/admin/login'));
        }
        Auth::login($user);
        Audit::log('anmeldung');
        redirect(url('/admin'));
    }

    public static function logout(): void
    {
        if (Auth::user() !== null) {
            Audit::log('abmeldung');
        }
        Auth::logout();
        redirect(url('/admin/login'));
    }
}
