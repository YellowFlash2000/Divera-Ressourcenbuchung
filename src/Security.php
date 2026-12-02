<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

final class Security
{
    /** Zufälliger Token (URL-sicher, ohne Füllzeichen). */
    public static function token(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    /** Einmalpasswort: 12 Zeichen ohne leicht verwechselbare Zeichen. */
    public static function oneTimePassword(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $max = strlen($alphabet) - 1;
        $pw = '';
        for ($i = 0; $i < 12; $i++) {
            $pw .= $alphabet[random_int(0, $max)];
        }
        return $pw;
    }

    public static function hmac(string $data): string
    {
        return hash_hmac('sha256', $data, (string)Config::get('app_key'));
    }

    /** Erkannte Adresse des Besuchers. Hinter einem Proxy optional aus einem konfigurierten Header. */
    public static function clientIp(): string
    {
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $header = (string)Config::get('client_ip_header', '');
        if ($header !== '') {
            $key = 'HTTP_' . strtoupper(str_replace('-', '_', $header));
            if (!empty($_SERVER[$key]) && is_string($_SERVER[$key])) {
                $parts = array_map('trim', explode(',', $_SERVER[$key]));
                $last = end($parts);
                if ($last !== false && filter_var($last, FILTER_VALIDATE_IP) !== false) {
                    $ip = $last;
                }
            }
        }
        return $ip;
    }

    /** Gesalzener Hash der Besucheradresse (die Adresse selbst wird nicht gespeichert). */
    public static function ipHash(?string $ip = null): string
    {
        return substr(self::hmac('ip|' . ($ip ?? self::clientIp())), 0, 32);
    }

    /**
     * Erkennt, ob die aktuelle Anfrage verschlüsselt ankam. Auch Hinweise von Proxys zählen, **aber nur, um eine Weiterleitung
     * zu vermeiden** (so entstehen hinter Proxys keine Schleifen). Sie werden nirgends sonst ausgewertet.
     */
    public static function requestIsHttps(): bool
    {
        $s = $_SERVER;
        if (!empty($s['HTTPS']) && strtolower((string)$s['HTTPS']) !== 'off') {
            return true;
        }
        if ((string)($s['SERVER_PORT'] ?? '') === '443' || strtolower((string)($s['REQUEST_SCHEME'] ?? '')) === 'https') {
            return true;
        }
        foreach (['HTTP_X_FORWARDED_PROTO', 'HTTP_X_FORWARDED_SCHEME', 'HTTP_CF_VISITOR'] as $h) {
            if (isset($s[$h]) && str_contains(strtolower((string)$s[$h]), 'https')) {
                return true;
            }
        }
        foreach (['HTTP_X_FORWARDED_SSL', 'HTTP_FRONT_END_HTTPS', 'HTTP_X_ARR_SSL'] as $h) {
            if (isset($s[$h]) && in_array(strtolower((string)$s[$h]), ['on', '1', 'true'], true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Adresse, zu der auf https weitergeleitet werden muss, oder null. Nur wenn die Basisadresse mit https:// beginnt und
     * „force_https“ eingeschaltet ist. Das Ziel wird aus der Basisadresse gebaut, nie aus dem Host-Kopf der Anfrage.
     * Schleifenschutz: Kam die Anfrage nach einer Weiterleitung (Cookie rb_https) trotzdem unverschlüsselt an, wird nicht erneut
     * weitergeleitet; die Systemseite weist dann darauf hin.
     */
    public static function httpsRedirectTarget(): ?string
    {
        if (!(bool)Config::get('force_https', false) || !Config::isHttps() || self::requestIsHttps() || isset($_COOKIE['rb_https'])) {
            return null;
        }
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        if ($uri === '' || $uri[0] !== '/' || preg_match('/[\r\n]/', $uri)) {
            $uri = '/';
        }
        return Config::origin() . $uri;
    }

    /** Leitet bei Bedarf auf https weiter (GET und HEAD mit 301, sonst 308) und beendet die Anfrage. */
    public static function enforceHttps(): void
    {
        if (PHP_SAPI === 'cli' || ($target = self::httpsRedirectTarget()) === null) {
            return;
        }
        setcookie('rb_https', '1', ['expires' => time() + 120, 'path' => '/', 'secure' => false, 'httponly' => true, 'samesite' => 'Lax']);
        http_response_code(in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true) ? 301 : 308);
        header('Location: ' . $target);
        header('Cache-Control: no-store');
        exit;
    }

    /** Sicherheits-Header für Seiten, die nicht eingebettet werden dürfen (Admin-Bereich). */
    public static function sendHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; img-src 'self' data:; "
            . "connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        header('Cross-Origin-Opener-Policy: same-origin');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');
        if (Config::isHttps() && (bool)Config::get('hsts', true)) {
            header('Strict-Transport-Security: max-age=15552000');
        }
    }

    /**
     * Header für die Terminliste im iframe: kein X-Frame-Options. Mit Embed-Prüfung ist nur der Host der
     * erlaubten Absender als Rahmen zugelassen (frame-ancestors), sonst überall.
     */
    public static function sendEmbedHeaders(?string $frameAncestors): void
    {
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self' data:; form-action 'none'; base-uri 'none'"
            . ($frameAncestors !== null ? '; frame-ancestors ' . $frameAncestors : ''));
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');
        if (Config::isHttps() && (bool)Config::get('hsts', true)) {
            header('Strict-Transport-Security: max-age=15552000');
        }
    }
}
