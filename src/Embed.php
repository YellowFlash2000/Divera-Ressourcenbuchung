<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/** Prüfung, ob die Terminliste im erlaubten iframe geladen wird (Embed-Prüfung), und Protokoll abgelehnter Aufrufe. */
final class Embed
{
    /** @return list<string> */
    public static function hosts(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', Settings::get('embed_hosts')) ?: [])));
    }

    public static function hostAllowed(string $host, array $allowed): bool
    {
        $host = strtolower($host);
        foreach ($allowed as $pattern) {
            $pattern = strtolower($pattern);
            if ($pattern === $host) {
                return true;
            }
            if (str_starts_with($pattern, '*.') && str_ends_with($host, substr($pattern, 1)) && strlen($host) > strlen($pattern) - 1) {
                return true;
            }
        }
        return false;
    }

    /** Wert für CSP frame-ancestors, z. B. "https://app.divera247.com". */
    public static function frameAncestors(): string
    {
        $out = [];
        foreach (self::hosts() as $h) {
            $out[] = 'https://' . $h;
        }
        return $out === [] ? "'none'" : implode(' ', $out);
    }

    /**
     * Prüft Sec-Fetch-Dest und Referer. Null = erlaubt, sonst Angaben zur Ablehnung.
     *
     * @param array<string,mixed>|null $server meist $_SERVER
     * @return ?array{reason:string,referer_host:string,fetch_dest:string,message:string}
     */
    public static function check(?array $server = null): ?array
    {
        if (!Settings::bool('embed_check')) {
            return null;
        }
        $server ??= $_SERVER;
        $dest = strtolower((string)($server['HTTP_SEC_FETCH_DEST'] ?? ''));
        $refererRaw = (string)($server['HTTP_REFERER'] ?? '');
        $host = $refererRaw !== '' ? strtolower((string)(parse_url($refererRaw, PHP_URL_HOST) ?? '')) : '';

        if ($dest !== '' && $dest !== 'iframe') {
            return ['reason' => 'kein_iframe', 'referer_host' => $host, 'fetch_dest' => $dest,
                'message' => 'Diese Liste lässt sich nur eingebettet (im iframe) anzeigen. Erkannter Abruf: „' . $dest . '“.'];
        }
        if ($host === '') {
            return ['reason' => 'kein_referer', 'referer_host' => '', 'fetch_dest' => $dest,
                'message' => 'Der Browser hat keinen Absender (Referer) übermittelt. Erkannter Absender: –'];
        }
        if (!self::hostAllowed($host, self::hosts())) {
            return ['reason' => 'absender_nicht_erlaubt', 'referer_host' => $host, 'fetch_dest' => $dest,
                'message' => 'Der Absender „' . $host . '“ ist nicht in der Liste der erlaubten Absender. Erkannter Absender: ' . $host];
        }
        return null;
    }

    /** Protokolliert eine Ablehnung (höchstens ein Eintrag pro Minute). */
    public static function log(array $rejection, ?string $userAgent = null): void
    {
        $since = gmdate('Y-m-d H:i:s', time() - 60);
        if ((int)Db::value('SELECT COUNT(*) FROM embed_log WHERE created_at > ?', [$since]) > 0) {
            return;
        }
        $ua = $userAgent ?? (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        Db::run(
            'INSERT INTO embed_log (created_at, reason, referer_host, fetch_dest, user_agent) VALUES (?, ?, ?, ?, ?)',
            [Time::nowUtc(), $rejection['reason'], mb_substr($rejection['referer_host'], 0, 190) ?: null,
                mb_substr($rejection['fetch_dest'], 0, 30) ?: null, mb_substr(Request::clean($ua), 0, 190) ?: null]
        );
    }

    /** Neuer geheimer Schlüssel der iframe-Adresse. */
    public static function renewKey(): string
    {
        $key = Security::token(20);
        Settings::set('embed_key', $key);
        return $key;
    }

    public static function keyValid(string $given): bool
    {
        $key = Settings::get('embed_key');
        return $key !== '' && $given !== '' && hash_equals($key, $given);
    }
}
