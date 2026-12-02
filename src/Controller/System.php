<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Controller;

use App\Auth;
use App\Config;
use App\Db;
use App\Security;
use App\Settings;
use App\Time;
use App\View;

defined('APP_ROOT') or exit;

/** Systemprüfung: zeigt, was auf dem Webspace funktioniert. */
final class System
{
    public static function index(): void
    {
        View::render('admin/system', [
            'title'  => 'Systemprüfung',
            'nav'    => 'system',
            'checks' => self::checks(),
        ]);
    }

    /**
     * @return list<array{0:string,1:string,2:string}> [Bezeichnung, Status (ok|warn|fail|info), Hinweis]
     */
    private static function checks(): array
    {
        $c = [];

        $c[] = ['PHP-Version', PHP_VERSION_ID >= 80100 ? 'ok' : 'fail', PHP_VERSION . ' (benötigt: 8.1 oder neuer)'];
        foreach (['pdo_mysql' => 'Datenbank-Treiber (pdo_mysql)', 'mbstring' => 'mbstring', 'openssl' => 'openssl (für verschlüsselten SMTP-Versand)', 'json' => 'json'] as $ext => $label) {
            $has = extension_loaded($ext);
            $isDb = $ext === 'pdo_mysql';
            $usingSqlite = (string)Config::get('db.dsn', '') !== '';
            $status = $has ? 'ok' : (($isDb && $usingSqlite) || $ext === 'openssl' ? 'warn' : 'fail');
            $c[] = ['PHP-Erweiterung: ' . $label, $status, $has ? 'vorhanden' : 'fehlt'];
        }

        try {
            $version = (string)Db::pdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);
            $c[] = ['Datenbankverbindung', 'ok', 'verbunden, Server ' . $version];
            $missing = [];
            foreach (Db::TABLES as $table) {
                try {
                    Db::pdo()->query('SELECT 1 FROM ' . Db::prefix() . $table . ' LIMIT 1')->closeCursor();
                } catch (\PDOException) {
                    $missing[] = $table;
                }
            }
            $c[] = ['Datenbanktabellen', $missing ? 'fail' : 'ok', $missing ? 'fehlen: ' . implode(', ', $missing) : 'alle ' . count(Db::TABLES) . ' vorhanden'];
            $c[] = ['Datenbank-Schema', \App\Migrator::current() === \App\Migrator::VERSION ? 'ok' : 'warn', 'Version ' . \App\Migrator::current() . ' (erwartet: ' . \App\Migrator::VERSION . ')'];
        } catch (\Throwable $e) {
            $c[] = ['Datenbankverbindung', 'fail', 'nicht möglich'];
        }

        // Divera-Anbindung: Der Zugangsschlüssel erscheint hier nie.
        $hasCurl = extension_loaded('curl');
        if (Settings::bool('divera_enabled')) {
            $c[] = ['PHP-Erweiterung: cURL (für Divera-Termine)', $hasCurl ? 'ok' : 'fail', $hasCurl ? 'vorhanden' : 'fehlt, die Divera-Termine können nicht abgerufen werden'];
            $last = Settings::get('divera_last_ok');
            $err = Settings::get('divera_last_error');
            $age = $last !== '' ? max(0, (int)floor((time() - (int)strtotime($last . ' UTC')) / 60)) : null;
            $c[] = ['Divera-Termine', $err !== '' ? 'warn' : ($last !== '' ? 'ok' : 'info'),
                ($last !== '' ? 'letzter erfolgreicher Abruf vor ' . $age . ' Minuten (' . Time::fmt($last, 'd.m.Y H:i') . ' Uhr), ' . (int)Settings::get('divera_last_count') . ' Termine' : 'noch kein erfolgreicher Abruf')
                . ($err !== '' ? '. Letzter Fehler: ' . $err : '')];
        } else {
            $c[] = ['Divera-Termine', 'info', 'ausgeschaltet (Einstellungen)' . ($hasCurl ? '' : '; cURL fehlt')];
        }

        $storage = APP_ROOT . '/storage';
        $c[] = ['Ordner storage/ beschreibbar', is_writable($storage) ? 'ok' : 'fail', is_writable($storage) ? 'ja (Sitzungen und Logdateien)' : 'nein, bitte Schreibrechte setzen'];
        $sessions = $storage . '/sessions';
        $c[] = ['Eigener Sitzungsordner', is_dir($sessions) && is_writable($sessions) ? 'ok' : 'warn', is_dir($sessions) && is_writable($sessions) ? 'storage/sessions' : 'nicht verfügbar, es wird der Standardordner des Servers genutzt'];

        $c[] = ['Basisadresse', Config::isHttps() ? 'ok' : 'warn', (string)Config::get('base_url') . (Config::isHttps() ? '' : ' (kein https: Cookies sind dann nicht geschützt)')];
        $c[] = ['Adressform', 'info', Config::get('pretty_urls', true) ? 'schöne Adressen (/admin/login)' : 'index.php?r=/admin/login'];
        $c[] = ['Geheimer Schlüssel (app_key)', strlen((string)Config::get('app_key')) >= 32 ? 'ok' : 'fail', strlen((string)Config::get('app_key')) . ' Zeichen (mindestens 32)'];
        $c[] = ['Tabellenpräfix', 'info', Db::prefix() !== '' ? Db::prefix() : '(keines)'];
        $c[] = ['Einrichtungscode entfernt', is_file(APP_ROOT . '/storage/setup-code.php') ? 'warn' : 'ok', is_file(APP_ROOT . '/storage/setup-code.php') ? 'Die Datei storage/setup-code.php liegt noch auf dem Webspace und kann gelöscht werden.' : 'ja'];

        $proto = (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '');
        $httpsSeen = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $anyHttps = Security::requestIsHttps();
        $c[] = ['Anfrage über https erkannt', 'info', $httpsSeen ? 'ja (HTTPS-Variable des Servers)' : ($proto !== '' ? 'Proxy meldet: ' . $proto : 'nicht erkennbar (hinter einem Proxy üblich)')];
        if (Config::isHttps()) {
            $force = (bool)Config::get('force_https', false);
            $c[] = ['Weiterleitung auf https', $force && !$anyHttps ? 'warn' : 'info', $force
                ? ($anyHttps ? 'eingeschaltet; diese Anfrage kam verschlüsselt an' : 'eingeschaltet, aber diese Anfrage wurde nicht als verschlüsselt erkannt (Proxy-Kopfzeile fehlt?). Bei einer Endlosschleife \'force_https\' in storage/config.php auf false setzen.')
                : 'ausgeschaltet (force_https in storage/config.php)'];
        }
        $c[] = ['REMOTE_ADDR (Adresse laut Server)', 'info', (string)($_SERVER['REMOTE_ADDR'] ?? '–') . ' – sollte Ihre eigene Adresse sein, nicht die eines Proxys'];
        $header = (string)Config::get('client_ip_header', '');
        if ($header !== '') {
            $key = 'HTTP_' . strtoupper(str_replace('-', '_', $header));
            $c[] = ['Header ' . $header, 'info', (string)($_SERVER[$key] ?? 'nicht vorhanden')];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $c[] = ['X-Forwarded-For vorhanden', 'info', (string)$_SERVER['HTTP_X_FORWARDED_FOR'] . ' – nur verwenden (client_ip_header), wenn REMOTE_ADDR die falsche Adresse zeigt'];
        }
        $c[] = ['Erkannte Besucheradresse', 'info', Security::clientIp()];
        $c[] = ['Webserver', 'info', (string)($_SERVER['SERVER_SOFTWARE'] ?? 'unbekannt') . ' / ' . PHP_SAPI];
        $c[] = ['Zeit (UTC / Berlin)', 'info', Time::nowUtc() . ' UTC / ' . Time::fmt(Time::nowUtc(), 'd.m.Y H:i:s') . ' Berlin'];
        $c[] = ['Bereinigung im Hintergrund möglich', 'info', function_exists('fastcgi_finish_request') ? 'ja (fastcgi_finish_request)' : 'eingeschränkt (Antwort wird per flush abgeschlossen)'];

        $from = Settings::get('mail_from_address');
        $host = Settings::get('smtp_host');
        $c[] = ['E-Mail-Versand', $from === '' ? 'warn' : 'info', ($host !== '' ? 'SMTP über ' . $host . ':' . Settings::get('smtp_port') . ' (' . Settings::get('smtp_encryption') . ')' : 'mail()/sendmail (ohne SMTP, landet oft im Spam-Ordner)')
            . ($from === '' ? ', aber keine Absenderadresse eingestellt' : ', Absender ' . $from) . '. Test unter Einstellungen.'];

        return $c;
    }
}
