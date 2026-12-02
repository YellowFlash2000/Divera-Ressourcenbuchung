<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/** Anmeldung der Admins (Sitzung), CSRF-Schutz und Passwort-Hilfen. */
final class Auth
{
    public const MIN_PASSWORD = 10;
    private const IDLE_SECONDS = 3600;       // Abmeldung nach 60 Minuten ohne Aktivität
    private const MAX_FAILED = 5;            // Fehlversuche bis zur Sperre eines Kontos
    private const LOCK_SECONDS = 900;        // Dauer der Sperre (15 Minuten)
    private const IP_LIMIT = 10;             // Fehlversuche pro IP und Zeitfenster
    private const IP_WINDOW = 900;

    private static ?array $user = null;
    private static bool $loaded = false;
    private static ?string $dummyHash = null;
    private static ?string $derivedCsrf = null;

    /** Für Seiten ohne Sitzung (Bearbeitungslink): CSRF-Token wird aus einem Geheimnis (dem Link-Token) abgeleitet. */
    public static function deriveCsrfFrom(string $secret): void
    {
        self::$derivedCsrf = Security::hmac('csrf|' . $secret);
    }

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        // Eigener Sitzungsordner: unabhängig von anderen Anwendungen auf demselben Webspace.
        $dir = APP_ROOT . '/storage/sessions';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', '7200');
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
        session_name('rb_admin');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => Config::basePath(),
            'secure'   => Config::isHttps(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();
    }

    /** Der angemeldete Admin oder null. Startet bei Bedarf die Sitzung. */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::start();
        self::$loaded = true;
        $id = $_SESSION['uid'] ?? null;
        if (!is_int($id)) {
            return null;
        }
        if (time() - (int)($_SESSION['last'] ?? 0) > self::IDLE_SECONDS) {
            self::destroy();
            return null;
        }
        $row = Db::one('SELECT * FROM users WHERE id = ?', [$id]);
        if ($row === null) {
            self::destroy();
            return null;
        }
        // Passwort seit der Anmeldung geändert (auth_epoch hochgezählt): diese Sitzung ist ungültig.
        if ((int)$row['auth_epoch'] !== (int)($_SESSION['epoch'] ?? -1)) {
            self::destroy();
            return null;
        }
        $_SESSION['last'] = time();
        return self::$user = $row;
    }

    /** Der bereits geladene Admin (ohne Sitzung zu starten). */
    public static function peek(): ?array
    {
        return self::$user;
    }

    /** Verlangt eine Anmeldung. Leitet sonst zur Anmeldeseite um. */
    public static function requireAdmin(): array
    {
        $user = self::user();
        if ($user === null) {
            Flash::add('error', 'Bitte melden Sie sich an.');
            redirect(url('/admin/login'));
        }
        return $user;
    }

    /**
     * Prüft E-Mail-Adresse und Passwort. Liefert [Benutzerzeile, ''] oder [null, Fehlermeldung].
     * Die Meldung verrät nicht, ob der Benutzer existiert oder gesperrt ist.
     *
     * @return array{0: array<string,mixed>|null, 1: string}
     */
    public static function attempt(string $email, string $password): array
    {
        $generic = 'Anmeldung nicht möglich. Bitte E-Mail-Adresse und Passwort prüfen. Noch kein Passwort? Dann „Passwort vergessen“ verwenden.';
        $bucket = 'login:' . Security::ipHash();
        if (RateLimiter::count($bucket, self::IP_WINDOW) >= self::IP_LIMIT) {
            return [null, 'Zu viele Anmeldeversuche. Bitte in 15 Minuten erneut versuchen.'];
        }

        $row = $email !== '' ? Db::one('SELECT * FROM users WHERE LOWER(email) = LOWER(?)', [$email]) : null;
        $now = Time::nowUtc();
        // Immer eine Passwortprüfung durchführen, damit die Antwortzeit nichts verrät.
        $passwordOk = password_verify($password, (string)($row['password_hash'] ?? '') !== '' ? (string)$row['password_hash'] : self::dummyHash()) && $row !== null && (string)($row['password_hash'] ?? '') !== '';
        $locked = $row !== null && !empty($row['locked_until']) && $row['locked_until'] > $now;

        if ($passwordOk && !$locked) {
            Db::run('UPDATE users SET failed_logins = 0, locked_until = NULL, last_login_at = ? WHERE id = ?', [$now, $row['id']]);
            if (password_needs_rehash((string)$row['password_hash'], PASSWORD_DEFAULT)) {
                Db::run('UPDATE users SET password_hash = ? WHERE id = ?', [self::hashPassword($password), $row['id']]);
            }
            return [$row, ''];
        }

        $hits = RateLimiter::hit($bucket, self::IP_WINDOW);
        self::logFailure($email, $row, $locked, $hits);
        if ($row !== null && !$locked) {
            $failed = (int)$row['failed_logins'] + 1;
            if ($failed >= self::MAX_FAILED) {
                Db::run(
                    'UPDATE users SET failed_logins = 0, locked_until = ? WHERE id = ?',
                    [gmdate('Y-m-d H:i:s', time() + self::LOCK_SECONDS), $row['id']]
                );
                Audit::log('konto_gesperrt', 'Benutzer ' . $row['email'] . ': zu viele Fehlversuche, 15 Minuten gesperrt', Audit::system());
            } else {
                Db::run('UPDATE users SET failed_logins = ? WHERE id = ?', [$failed, $row['id']]);
            }
        }
        return [null, $generic];
    }

    /**
     * Fehlanmeldung ins Protokoll (nur für Admins sichtbar). Je Adresse höchstens 5 Einträge pro Zeitfenster, danach ein
     * Sammelhinweis, damit das Protokoll nicht überläuft. Eingaben, die keine E-Mail-Adresse sind, werden nicht
     * übernommen (jemand könnte das Passwort ins falsche Feld getippt haben).
     */
    private static function logFailure(string $email, ?array $row, bool $locked, int $hits): void
    {
        if ($hits > 6) {
            return;
        }
        $actor = ['id' => null, 'actor' => '(nicht angemeldet)'];
        if ($hits === 6) {
            Audit::log('anmeldung_fehlgeschlagen', 'Weitere Fehlversuche von dieser Adresse (Kennung ' . substr(Security::ipHash(), 0, 8) . ') werden nicht einzeln protokolliert.', $actor);
            return;
        }
        $shown = filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : '(keine gültige E-Mail-Adresse eingegeben)';
        $why = $row === null ? 'Konto unbekannt' : ($locked ? 'Konto gesperrt' : ((string)($row['password_hash'] ?? '') === '' ? 'noch kein Passwort vergeben' : 'Passwort falsch'));
        Audit::log('anmeldung_fehlgeschlagen', 'E-Mail: ' . $shown . '; Grund: ' . $why . '; Kennung der Adresse ' . substr(Security::ipHash(), 0, 8), $actor);
    }

    public static function login(array $user): void
    {
        self::start();
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$user['id'];
        $_SESSION['epoch'] = (int)($user['auth_epoch'] ?? 0);
        $_SESSION['last'] = time();
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        self::$user = $user;
        self::$loaded = true;
    }

    public static function logout(): void
    {
        self::destroy();
    }

    public static function destroy(): void
    {
        self::$user = null;
        self::$loaded = false;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $p['path'],
                'secure'   => (bool)$p['secure'],
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
            session_destroy();
        }
    }

    public static function csrfToken(): string
    {
        if (self::$derivedCsrf !== null) {
            return self::$derivedCsrf;
        }
        self::start();
        if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    /** Prüft das CSRF-Token eines Formulars. Bricht bei Fehler mit einer Meldung ab. */
    public static function verifyCsrf(): void
    {
        if (self::$derivedCsrf === null) {
            self::start();
        }
        $expected = self::$derivedCsrf ?? ($_SESSION['csrf'] ?? '');
        $given = Request::post('_csrf');
        if (!is_string($expected) || $expected === '' || !hash_equals($expected, $given)) {
            View::error(403, 'Sitzung abgelaufen', 'Die Seite ist veraltet. Bitte laden Sie sie neu und versuchen Sie es erneut.');
            exit;
        }
    }

    /**
     * Setzt ein neues Passwort und zählt auth_epoch hoch: Alle bestehenden Sitzungen dieses Kontos werden ungültig.
     * Mit $keepSession bleibt die aktuelle Sitzung (eigene Passwortänderung) erhalten.
     */
    public static function setPassword(int $userId, string $password, bool $keepSession = false): void
    {
        Db::run(
            'UPDATE users SET password_hash = ?, auth_epoch = auth_epoch + 1, failed_logins = 0, locked_until = NULL WHERE id = ?',
            [self::hashPassword($password), $userId]
        );
        if ($keepSession) {
            $_SESSION['epoch'] = (int)Db::value('SELECT auth_epoch FROM users WHERE id = ?', [$userId]);
            session_regenerate_id(true);
            self::$user = null;
            self::$loaded = false;
        }
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    private static function dummyHash(): string
    {
        return self::$dummyHash ??= password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
    }
}
