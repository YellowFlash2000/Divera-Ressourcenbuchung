<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

// Nur für den PHP-Entwicklungsserver (Tests): vorhandene Dateien direkt ausliefern.
if (PHP_SAPI === 'cli-server') {
    $reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $reqFile = __DIR__ . $reqPath;
    // nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename (Nur im PHP-Entwicklungsserver (cli-server), nur is_file(); auf dem Webspace läuft dieser Block nie.)
    if ($reqPath !== '/' && is_file($reqFile) && basename($reqFile) !== 'index.php') {
        return false;
    }
}

defined('APP_ROOT') or define('APP_ROOT', __DIR__);
require_once APP_ROOT . '/src/Bootstrap.php';

App\Bootstrap::prepare();

// Ohne Konfigurationsdatei: Einrichtungsdialog (erster Aufruf nach dem Hochladen).
if (!App\Config::exists()) {
    App\Setup\Wizard::run();
    exit;
}

App\Bootstrap::loadConfig();
App\Security::enforceHttps();
App\Migrator::run();
App\Maintenance::register();
App\Routes::build()->dispatch();
