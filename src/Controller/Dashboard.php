<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Controller;

use App\Auth;
use App\Db;
use App\Settings;
use App\Time;
use App\View;

defined('APP_ROOT') or exit;

final class Dashboard
{
    public static function index(): void
    {

        $stats = [
            'resources' => (int)Db::value('SELECT COUNT(*) FROM resources WHERE active = 1'),
            'inactive'  => (int)Db::value('SELECT COUNT(*) FROM resources WHERE active = 0'),
            'users'     => (int)Db::value('SELECT COUNT(*) FROM users'),
            'bookings'  => (int)Db::value('SELECT COUNT(*) FROM bookings WHERE ends_at > ?', [Time::nowUtc()]),
        ];

        $hints = [];
        if ($stats['resources'] === 0) {
            $hints[] = ['Noch keine Ressourcen angelegt.', '/admin/ressourcen/neu', 'Ressource anlegen'];
        }
        if (Settings::get('mail_from_address') === '') {
            $hints[] = ['Die Absenderadresse für E-Mails fehlt.', '/admin/einstellungen', 'Einstellungen öffnen'];
        }

        if ($stats['resources'] > 0 && $stats['bookings'] === 0) {
            $hints[] = ['Die Adresse für die Einbettung in Divera (iframe) steht unter „Links“.', '/admin/links', 'Links öffnen'];
        }

        View::render('admin/dashboard', ['title' => 'Übersicht', 'nav' => 'dashboard', 'stats' => $stats, 'hints' => $hints]);
    }
}
