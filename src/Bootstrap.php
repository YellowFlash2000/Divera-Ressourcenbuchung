<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

require_once __DIR__ . '/helpers.php';

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = APP_ROOT . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

final class Bootstrap
{
    /** Vollständiger Start: Umgebung vorbereiten und Konfiguration laden. */
    public static function init(bool $strict = true): void
    {
        self::prepare();
        self::loadConfig($strict);
    }

    public static function loadConfig(bool $strict = true): void
    {
        try {
            Config::load($strict);
        } catch (ConfigException $e) {
            self::fatal($e->getMessage());
        }
    }

    /** Umgebung prüfen und einrichten (ohne Konfiguration, damit der Einrichtungsdialog laufen kann). */
    public static function prepare(): void
    {
        if (PHP_VERSION_ID < 80100) {
            self::fatal('PHP 8.1 oder neuer wird benötigt (gefunden: ' . PHP_VERSION . ').');
        }
        if (!extension_loaded('mbstring')) {
            self::fatal('Die PHP-Erweiterung „mbstring“ fehlt. Bitte beim Hoster aktivieren.');
        }

        mb_internal_encoding('UTF-8');
        date_default_timezone_set('UTC');
        error_reporting(E_ALL);
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
        $phpLog = self::guardedLog('php-errors.log.php');
        if ($phpLog !== null) {
            ini_set('error_log', $phpLog);
        }
        set_exception_handler([self::class, 'handleException']);
    }

    /**
     * Pfad einer Logdatei im Ordner storage/. Die Datei beginnt mit einer Zeile,
     * die ihre Ausführung sofort beendet, damit sie nie als Text ausgeliefert wird.
     */
    public static function guardedLog(string $name): ?string
    {
        $dir = APP_ROOT . '/storage';
        if (!is_dir($dir) || !is_writable($dir)) {
            return null;
        }
        $file = $dir . '/' . $name;
        if (!is_file($file) || filesize($file) > 524288) {
            @file_put_contents($file, "<?php exit; ?>\n");
        }
        return is_file($file) && is_writable($file) ? $file : null;
    }

    public static function handleException(\Throwable $e): void
    {
        $line = date('c') . ' ' . get_class($e) . ': ' . $e->getMessage()
            . ' @ ' . $e->getFile() . ':' . $e->getLine();
        $log = self::guardedLog('error.log.php');
        if ($log !== null) {
            @file_put_contents($log, $line . "\n", FILE_APPEND | LOCK_EX);
        } else {
            error_log($line);
        }
        $detail = (bool)Config::get('debug', false) ? $e->getMessage() : '';
        $message = 'Es ist ein Fehler aufgetreten. Bitte später erneut versuchen.';
        if ($e instanceof \PDOException) {
            $code = (int)($e->errorInfo[1] ?? 0);
            if ($code === 1146 || str_contains($e->getMessage(), 'no such table')) {
                $message = 'Die Datenbanktabellen wurden nicht gefunden. Bitte in storage/config.php Datenbankname und Tabellenpräfix (db.prefix) prüfen.';
            } elseif (in_array($code, [1044, 1045, 1049, 2002, 2003, 2006], true) || str_contains($e->getMessage(), 'SQLSTATE[HY000] [')) {
                $message = 'Die Verbindung zur Datenbank ist fehlgeschlagen. Bitte die Zugangsdaten in storage/config.php prüfen.';
            }
        }
        self::page(500, 'Interner Fehler', $message, $detail);
    }

    public static function fatal(string $message): never
    {
        self::page(500, 'Konfiguration', $message, '');
        exit;
    }

    /**
     * Fehlerseite im Aussehen der Anwendung. Sie darf nichts voraussetzen (weder Konfiguration noch Datenbank): Der Pfad zum
     * Stylesheet kommt vom Skriptpfad; ohne Stylesheet bleibt die Seite lesbar. Kein Inline-Code, damit die strenge CSP gilt.
     */
    private static function page(int $status, string $title, string $message, string $detail): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: no-referrer');
            header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self' data:; form-action 'none'; base-uri 'none'; frame-ancestors 'none'");
        }
        $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $dir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
        $base = rtrim($dir, '/') . '/';
        $css = is_file(APP_ROOT . '/assets/style.css') ? '<link rel="stylesheet" href="' . $e($base . 'assets/style.css') . '">' : '';
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex, nofollow"><meta name="color-scheme" content="light dark">'
            . '<title>' . $e($title) . ' – Ressourcenbuchung</title>' . $css . '</head><body>'
            . '<header class="topbar"><div class="topbar-inner"><span class="brand">Ressourcenbuchung</span></div></header>'
            . '<main id="main"><section class="card card-narrow"><h1>' . $e($title) . '</h1><p>' . $e($message) . '</p>'
            . ($detail !== '' ? '<pre class="detail">' . $e($detail) . '</pre>' : '')
            . '</section></main></body></html>';
    }
}
