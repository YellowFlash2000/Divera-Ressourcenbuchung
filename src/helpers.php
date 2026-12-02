<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

defined('APP_ROOT') or exit;

use App\Auth;
use App\Config;
use App\Icons;

/** HTML-Escaping für die Ausgabe. */
function h(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Adresse innerhalb der Anwendung (berücksichtigt pretty_urls und das Basisverzeichnis). */
function url(string $path = '/', array $query = []): string
{
    $path = '/' . ltrim($path, '/');
    $base = Config::basePath();
    if (Config::get('pretty_urls', true)) {
        $u = rtrim($base, '/') . $path;
        return $query ? $u . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : $u;
    }
    return $base . 'index.php?' . http_build_query(['r' => $path] + $query, '', '&', PHP_QUERY_RFC3986);
}

/** Vollständige Adresse mit Schema und Host. */
function absUrl(string $path = '/', array $query = []): string
{
    return Config::origin() . url($path, $query);
}

/** Adresse einer statischen Datei aus assets/ (mit Versionsparameter gegen veraltete Caches). */
function asset(string $file): string
{
    $path = APP_ROOT . '/assets/' . $file;
    $version = is_file($path) ? (string)filemtime($path) : '0';
    return Config::basePath() . 'assets/' . $file . '?v=' . $version;
}

function redirect(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . h(Auth::csrfToken()) . '">';
}

/** Inline-SVG-Symbol (Graustufen) für eine Ressource. */
function icon(string $key): string
{
    return Icons::svg($key);
}
