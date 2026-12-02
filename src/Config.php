<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

final class Config
{
    private static array $c = [];

    public static function exists(): bool
    {
        return is_file(APP_ROOT . '/storage/config.php');
    }

    public static function load(bool $strict = true): void
    {
        $file = APP_ROOT . '/storage/config.php';
        if (!is_file($file)) {
            throw new ConfigException('Die Konfigurationsdatei storage/config.php fehlt.');
        }
        $loaded = require $file;
        if (!is_array($loaded)) {
            throw new ConfigException('storage/config.php muss ein Array zurückgeben (siehe config.sample.php).');
        }
        self::loadArray($loaded, $strict);
    }

    public static function loadArray(array $config, bool $strict = true): void
    {
        self::$c = array_replace_recursive(self::defaults(), $config);
        if ($strict) {
            self::validate();
        }
    }

    private static function defaults(): array
    {
        return [
            'base_url'         => '',
            'pretty_urls'      => true,
            'db'               => ['host' => 'localhost', 'port' => 3306, 'name' => '', 'user' => '', 'password' => '', 'prefix' => '', 'charset' => 'utf8mb4', 'dsn' => ''],
            'app_key'       => '',
            'client_ip_header' => '',
            'hsts'             => true,
            'debug'            => false,
        ];
    }

    private static function validate(): void
    {
        if (!preg_match('#^https?://[^/\s]+(/\S*)?$#i', (string)self::$c['base_url'])) {
            throw new ConfigException('In storage/config.php fehlt eine gültige base_url (z. B. https://buchung.beispiel.de/).');
        }
        if (strlen((string)self::$c['app_key']) < 32) {
            throw new ConfigException('In storage/config.php muss app_key mindestens 32 Zeichen lang sein.');
        }
        if (!preg_match('/^([A-Za-z][A-Za-z0-9_]{0,24})?$/', (string)self::$c['db']['prefix'])) {
            throw new ConfigException('In storage/config.php ist das Tabellenpräfix (db.prefix) ungültig (erlaubt: Buchstaben, Ziffern, Unterstrich; beginnt mit einem Buchstaben).');
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$c;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }

    /** Pfad der Anwendung auf dem Server, immer mit führendem und abschließendem Schrägstrich. */
    public static function basePath(): string
    {
        $path = parse_url((string)self::get('base_url'), PHP_URL_PATH);
        $path = is_string($path) ? trim($path, '/') : '';
        return $path === '' ? '/' : '/' . $path . '/';
    }

    /** Schema, Host und ggf. Port der Basisadresse. */
    public static function origin(): string
    {
        $p = parse_url((string)self::get('base_url'));
        return ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? 'localhost') . (isset($p['port']) ? ':' . $p['port'] : '');
    }

    public static function isHttps(): bool
    {
        return str_starts_with(strtolower((string)self::get('base_url')), 'https://');
    }
}
