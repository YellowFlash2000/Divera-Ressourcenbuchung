<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

use App\Controller\Account;
use App\Controller\AdminBookings;
use App\Controller\AdminImport;
use App\Controller\AdminLinks;
use App\Controller\Book;
use App\Controller\Embedded;
use App\Controller\Manage;
use App\Controller\AuditPage;
use App\Controller\Dashboard;
use App\Controller\Login;
use App\Controller\PasswordReset;
use App\Controller\Resources;
use App\Controller\SettingsPage;
use App\Controller\System;
use App\Controller\Users;

defined('APP_ROOT') or exit;

final class Routes
{
    public static function build(): Router
    {
        $r = new Router();

        $r->get('/', static fn() => redirect(url('/admin')), 'public');

        // Terminliste im iframe, Zugangslinks und Seiten für Nutzer
        $r->get('/liste', [Embedded::class, 'list'], 'public');
        $r->get('/e/{token}', [Access::class, 'enter'], 'public');
        $r->get('/buchen', [Book::class, 'form'], 'book');
        $r->post('/buchen', [Book::class, 'submit'], 'book');
        $r->post('/buchen/aendern', [Book::class, 'back'], 'book');
        $r->get('/buchen/fertig', [Book::class, 'done'], 'book');
        $r->get('/api/frei', [Book::class, 'free'], 'book');
        $r->get('/alle', [Book::class, 'all'], 'access');

        // Bearbeitungslink des Erstellers
        $r->get('/t/{token}', [Manage::class, 'overview'], 'token');
        $r->get('/t/{token}/frei', [Manage::class, 'free'], 'token');
        $r->get('/t/{token}/termin/{id}', [Manage::class, 'editForm'], 'token');
        $r->post('/t/{token}/termin/{id}', [Manage::class, 'update'], 'token');
        $r->post('/t/{token}/loeschen', [Manage::class, 'delete'], 'token');

        $r->get('/admin', [Dashboard::class, 'index']);
        $r->get('/admin/login', [Login::class, 'form'], 'public');
        $r->post('/admin/login', [Login::class, 'submit'], 'public');
        $r->post('/admin/logout', [Login::class, 'logout'], 'public');
        $r->get('/admin/passwort-vergessen', [PasswordReset::class, 'forgotForm'], 'public');
        $r->post('/admin/passwort-vergessen', [PasswordReset::class, 'forgotSubmit'], 'public');
        $r->get('/admin/passwort-neu/{token}', [PasswordReset::class, 'resetForm'], 'public');
        $r->post('/admin/passwort-neu/{token}', [PasswordReset::class, 'resetSubmit'], 'public');
        $r->get('/admin/passwort', [Account::class, 'form']);
        $r->post('/admin/passwort', [Account::class, 'submit']);

        $r->get('/admin/benutzer', [Users::class, 'index']);
        $r->post('/admin/benutzer', [Users::class, 'create']);
        $r->post('/admin/benutzer/{id}/link', [Users::class, 'sendLink']);
        $r->post('/admin/benutzer/{id}/loeschen', [Users::class, 'delete']);

        $r->get('/admin/buchungen', [AdminBookings::class, 'index']);
        $r->get('/admin/buchungen/neu', [AdminBookings::class, 'createForm']);
        $r->post('/admin/buchungen/neu', [AdminBookings::class, 'create']);
        $r->get('/admin/buchungen/frei', [AdminBookings::class, 'free']);
        $r->get('/admin/buchungen/{id}', [AdminBookings::class, 'editForm']);
        $r->post('/admin/buchungen/{id}', [AdminBookings::class, 'update']);
        $r->post('/admin/buchungen/{id}/loeschen', [AdminBookings::class, 'delete']);
        $r->get('/admin/import', [AdminImport::class, 'form']);
        $r->post('/admin/import', [AdminImport::class, 'preview']);
        $r->get('/admin/import/vorlage', [AdminImport::class, 'template']);
        $r->post('/admin/import/ausfuehren', [AdminImport::class, 'run']);
        $r->get('/admin/links', [AdminLinks::class, 'index']);
        $r->post('/admin/links/schluessel', [AdminLinks::class, 'renew']);

        $r->get('/admin/ressourcen', [Resources::class, 'index']);
        $r->get('/admin/ressourcen/neu', [Resources::class, 'createForm']);
        $r->post('/admin/ressourcen/neu', [Resources::class, 'create']);
        $r->get('/admin/ressourcen/{id}', [Resources::class, 'editForm']);
        $r->post('/admin/ressourcen/{id}', [Resources::class, 'update']);
        $r->post('/admin/ressourcen/{id}/loeschen', [Resources::class, 'delete']);

        $r->get('/admin/einstellungen', [SettingsPage::class, 'form']);
        $r->post('/admin/einstellungen', [SettingsPage::class, 'save']);
        $r->post('/admin/einstellungen/testmail', [SettingsPage::class, 'testMail']);
        $r->post('/admin/einstellungen/divera-test', [SettingsPage::class, 'testDivera']);

        $r->get('/admin/system', [System::class, 'index']);

        $r->get('/admin/protokoll', [AuditPage::class, 'index']);
        $r->get('/admin/protokoll/export', [AuditPage::class, 'export']);

        return $r;
    }
}
