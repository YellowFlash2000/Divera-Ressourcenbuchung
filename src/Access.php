<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/**
 * Zugang für Nutzer ohne Konto: signierte, zeitlich begrenzte Links (/e/<token>) und die daraus gestartete Sitzung.
 *
 * Ein Link enthält Ablaufzeit und Ziel und ist mit HMAC-SHA256 (app_key) signiert. Es wird nichts gespeichert.
 * Aufbau des Tokens: Signatur (43 Zeichen, base64url) + base64url("Ablauf|Ziel").
 */
final class Access
{
    /** Ziele der Links. „ansicht“ führt zur Gesamtliste, erlaubt aber kein Buchen (Link mit buchen=0 bzw. ohne buchen=1). */
    public const TARGETS = ['buchen' => '/buchen', 'alle' => '/alle', 'ansicht' => '/alle'];
    /** Ziele, die das Buchen freischalten. */
    private const BOOKING_TARGETS = ['buchen', 'alle'];
    private const SIG_LENGTH = 43;
    private const BAD_LIMIT = 10;
    private const BAD_WINDOW = 900;

    private static bool $started = false;

    // --- Links ------------------------------------------------------------------------------------------

    public static function token(string $target, ?int $now = null, ?int $ttlSeconds = null): string
    {
        $exp = ($now ?? time()) + ($ttlSeconds ?? Settings::int('link_ttl_minutes') * 60);
        $payload = self::b64($exp . '|' . $target);
        return self::sign($payload) . $payload;
    }

    /**
     * Adresse eines signierten Links (immer absolut, weil sie in einem fremden iframe steht).
     * Der Zusatz divera=<Nummer> öffnet das Buchungsformular für diesen Divera-Termin; er ist nicht signiert, enthält aber
     * nur eine Zahl und gibt keinen Zugang (der Zugang steckt allein im Token).
     */
    public static function link(string $target, ?int $now = null, ?int $diveraId = null): string
    {
        return absUrl('/e/' . self::token($target, $now), $diveraId !== null && $diveraId > 0 ? ['divera' => $diveraId] : []);
    }

    /** @return ?string das Ziel ("buchen" oder "alle") oder null bei ungültigem oder abgelaufenem Link */
    public static function verify(string $token, ?int $now = null): ?string
    {
        if (strlen($token) <= self::SIG_LENGTH || !preg_match('/^[A-Za-z0-9_-]+$/', $token)) {
            return null;
        }
        $sig = substr($token, 0, self::SIG_LENGTH);
        $payload = substr($token, self::SIG_LENGTH);
        if (!hash_equals(self::sign($payload), $sig)) {
            return null;
        }
        $plain = base64_decode(strtr($payload, '-_', '+/'), true);
        if ($plain === false || !preg_match('/^(\d{1,12})\|([a-z]{1,20})$/', $plain, $m)) {
            return null;
        }
        if ((int)$m[1] < ($now ?? time()) || !isset(self::TARGETS[$m[2]])) {
            return null;
        }
        return $m[2];
    }

    private static function sign(string $payload): string
    {
        return self::b64(hash_hmac('sha256', 'link|' . $payload, (string)Config::get('app_key'), true));
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    // --- Aufruf eines Links -----------------------------------------------------------------------------

    /** GET /e/{token}: prüft den Link, startet die Sitzung und leitet weiter. */
    public static function enter(string $token): void
    {
        $bucket = 'badlink:' . Security::ipHash();
        if (RateLimiter::count($bucket, self::BAD_WINDOW) >= self::BAD_LIMIT) {
            self::reject(429, 'Zu viele Versuche', 'Bitte warten Sie einige Minuten und öffnen Sie den Link dann erneut aus Divera.');
        }
        $target = self::verify($token);
        if ($target === null) {
            RateLimiter::hit($bucket, self::BAD_WINDOW);
            self::reject(403, 'Link nicht mehr gültig', 'Dieser Link ist abgelaufen oder ungültig. Bitte rufen Sie die Terminliste in Divera erneut auf und wählen Sie den Link dort noch einmal.');
        }
        self::begin(in_array($target, self::BOOKING_TARGETS, true));
        $divera = $_GET['divera'] ?? null;
        if ($target === 'buchen' && is_string($divera) && preg_match('/^\d{1,12}$/', $divera) === 1) {
            redirect(url('/buchen', ['divera' => (int)$divera]));
        }
        redirect(url(self::TARGETS[$target]));
    }

    private static function reject(int $status, string $title, string $message): never
    {
        View::page('public/message', ['title' => $title, 'message' => $message, 'publicNav' => ''], $status);
        exit;
    }

    // --- Sitzung der Nutzer -----------------------------------------------------------------------------

    public static function start(): void
    {
        if (self::$started || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $dir = APP_ROOT . '/storage/sessions';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', '86400');
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
        session_name('rb_user');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => Config::basePath(),
            'secure'   => Config::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
        self::$started = true;
    }

    /** Neue Sitzung nach einem gültigen Link; $book: Der Link erlaubt das Buchen. */
    public static function begin(bool $book = true): void
    {
        self::start();
        session_regenerate_id(true);
        $_SESSION = ['access' => 1, 'book' => $book ? 1 : 0, 'last' => time(), 'csrf' => bin2hex(random_bytes(32))];
    }

    /** Erlaubt die Sitzung das Buchen? (Sitzungen ohne Angabe, etwa aus einer Zeit vor dieser Funktion, erlauben es nicht.) */
    public static function canBook(): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            if (!isset($_COOKIE['rb_user'])) {
                return false;
            }
            self::start();
        }
        return !empty($_SESSION['access']) && !empty($_SESSION['book']);
    }

    /** Ist eine gültige Nutzer-Sitzung vorhanden? Verlängert sie bei jeder Nutzung (gleitendes Ablaufdatum). */
    public static function valid(): bool
    {
        self::start();
        if (empty($_SESSION['access'])) {
            return false;
        }
        if (time() - (int)($_SESSION['last'] ?? 0) > Settings::int('session_minutes') * 60) {
            $_SESSION = [];
            return false;
        }
        $_SESSION['last'] = time();
        return true;
    }

    /** Verlangt eine gültige Sitzung, sonst eine verständliche Seite ohne Formular. */
    public static function require(): void
    {
        if (self::valid()) {
            return;
        }
        $hasCookie = isset($_COOKIE['rb_user']);
        View::page('public/message', [
            'title'     => $hasCookie ? 'Sitzung abgelaufen' : 'Zugang erforderlich',
            'message'   => $hasCookie
                ? 'Ihre Sitzung ist abgelaufen. Bitte rufen Sie die Terminliste in Divera erneut auf und öffnen Sie „Ressource buchen“ noch einmal.'
                : 'Diese Seite erreichen Sie über den Link „Ressource buchen“ in der Terminliste in Divera. Falls Sie von dort kommen und diese Meldung sehen, sind in Ihrem Browser vermutlich Cookies für diese Seite deaktiviert. Bitte erlauben Sie Cookies und öffnen Sie den Link erneut.',
            'publicNav' => '',
        ], 403);
        exit;
    }

    /** Verlangt zusätzlich die Freigabe zum Buchen, sonst eine verständliche Seite ohne Formular. */
    public static function requireBooking(): void
    {
        self::require();
        if (!empty($_SESSION['book'])) {
            return;
        }
        View::page('public/message', [
            'title'     => 'Buchen nicht möglich',
            'message'   => 'Der Link, mit dem Sie hierher gekommen sind, erlaubt nur die Ansicht der Einträge. Ressourcen lassen sich über den Link „Ressource buchen“ in der Terminliste buchen, falls Ihre Einheit ihn bereitstellt.',
            'publicNav' => 'alle',
            'canNavigate' => true,
        ], 403);
        exit;
    }
}
