<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

final class Request
{
    public static function method(): string
    {
        $m = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        return $m === 'HEAD' ? 'GET' : $m;
    }

    /** Pfad innerhalb der Anwendung, z. B. "/admin/login". Funktioniert mit und ohne schöne Adressen. */
    public static function path(): string
    {
        if (isset($_GET['r']) && is_string($_GET['r'])) {
            $path = $_GET['r'];
        } else {
            $uri = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
            $uri = is_string($uri) ? $uri : '/';
            $base = Config::basePath();
            if ($uri . '/' === $base) {
                $uri = '/';   // Aufruf des Basisverzeichnisses ohne abschließenden Schrägstrich
            }
            if (str_starts_with($uri, $base)) {
                $uri = substr($uri, strlen($base));
            }
            $path = '/' . ltrim($uri, '/');
            if ($path === '/index.php' || str_starts_with($path, '/index.php/')) {
                $path = substr($path, strlen('/index.php'));
            }
        }
        $path = rawurldecode($path);
        return '/' . trim((string)preg_replace('#/+#', '/', $path), '/');
    }

    /** Wert aus einem Formular; ungültiges UTF-8 und Nullbytes werden verworfen. */
    public static function post(string $key, string $default = ''): string
    {
        $v = $_POST[$key] ?? $default;
        return is_string($v) ? self::clean($v) : $default;
    }

    public static function clean(string $s): string
    {
        return mb_check_encoding($s, 'UTF-8') ? str_replace("\0", '', $s) : '';
    }
}
