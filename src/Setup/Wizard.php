<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Setup;

use App\Config;
use App\Crypto;
use App\Db;
use App\Installer;
use App\Mailer;
use App\Request;
use App\Security;
use App\Validate;
use App\View;

defined('APP_ROOT') or exit;

/**
 * Einrichtungsdialog für den ersten Aufruf nach dem Hochladen (solange storage/config.php fehlt).
 *
 * Geschützt durch einen Einrichtungscode, den die Anwendung in storage/setup-code.php ablegt;
 * wer ihn kennt, hat Zugriff auf den Webspace.
 */
final class Wizard
{
    /** Nur für automatische Tests: verwendet diese DSN statt einer MySQL-Verbindung. */
    public static ?string $dsnOverride = null;

    private const SECRETS = ['db_password', 'admin_password', 'admin_password2', 'smtp_password'];

    private const FIELDS = [
        'code', 'unit_name', 'base_url', 'pretty_urls',
        'db_host', 'db_port', 'db_prefix',
        'db_name', 'db_user', 'db_password',
        'admin_email', 'admin_display', 'admin_password', 'admin_password2',
        'mail_from_address', 'mail_from_name',
        'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'smtp_password', 'smtp_verify',
        'adopt',
    ];

    /** Einstiegspunkt aus index.php. */
    public static function run(): void
    {
        Config::loadArray(['base_url' => self::detectBaseUrl()], false);

        $problems = self::problems();
        if ($problems['fail']) {
            self::render('blocked', ['title' => 'Einrichtung nicht möglich', 'fail' => $problems['fail']]);
            return;
        }
        $code = self::ensureCode();
        if ($code === null) {
            self::render('blocked', ['title' => 'Einrichtung nicht möglich', 'fail' => ['Die Datei storage/setup-code.php konnte nicht angelegt werden. Bitte Schreibrechte für den Ordner storage/ setzen.']]);
            return;
        }

        if (Request::method() !== 'POST') {
            self::render('form', self::formVars(self::defaults(), [], false, $problems['warn']));
            return;
        }

        $input = self::collect();
        $result = self::execute($input, $code);
        if (!$result['ok']) {
            self::render('form', self::formVars($input, $result['errors'], $result['offerAdopt'], $problems['warn']));
            return;
        }
        self::render('done', ['title' => 'Einrichtung abgeschlossen', 'r' => $result]);
    }

    /**
     * Prüft die Eingaben und richtet Datenbank und Konfiguration ein.
     *
     * @param array<string,string> $in Formularwerte (siehe collect())
     * @return array<string,mixed> ok, errors, offerAdopt, warnings, configWritten, configText, adopted, loginUrl, adminEmail, testMail
     */
    public static function execute(array $in, string $code): array
    {
        $in += array_fill_keys(self::FIELDS, '');
        $fail = static fn(array $errors, bool $offerAdopt = false): array => ['ok' => false, 'errors' => $errors, 'offerAdopt' => $offerAdopt];

        if (!hash_equals($code, trim($in['code']))) {
            usleep(700000);
            return $fail(['Der Einrichtungscode stimmt nicht. Er steht in der Datei storage/setup-code.php auf dem Webspace.']);
        }

        $errors = [];
        $take = static function (array $r) use (&$errors): mixed {
            if ($r[1] !== null) {
                $errors[] = $r[1];
            }
            return $r[0];
        };

        $unit = Validate::collapse($in['unit_name']);
        if ($unit === '' || mb_strlen($unit) > 100) {
            $errors[] = 'Bitte den Namen der Einheit eingeben (höchstens 100 Zeichen).';
        }
        $baseUrl = $take(Validate::baseUrl($in['base_url']));
        $pretty = $in['pretty_urls'] === '1';

        $prefix = $take(Validate::dbPrefix($in['db_prefix']));
        $host = $take(Validate::dbHost($in['db_host']));
        $port = $take(Validate::port($in['db_port']));
        $adopt = $in['adopt'] === '1';

        $db = ['host' => $host, 'port' => $port, 'prefix' => $prefix, 'charset' => 'utf8mb4'];
        $db['name'] = $take(Validate::dbName($in['db_name']));
        $db['user'] = $take(Validate::dbUser($in['db_user']));
        $db['password'] = $in['db_password'];

        $adminEmail = $adminDisplay = $adminPassword = '';
        if (!$adopt) {
            $adminEmail = $take(Validate::emailAddress($in['admin_email'], 'E-Mail-Adresse für den Administrator'));
            $adminDisplay = $take(Validate::displayName($in['admin_display']));
            $adminPassword = $take(Validate::newPassword($in['admin_password'], $in['admin_password2'], $adminEmail));
        }

        $from = trim($in['mail_from_address']);
        if (!$adopt && !Validate::email($from)) {
            $errors[] = 'Bitte eine gültige Absenderadresse für E-Mails eingeben (Anmeldung, Einladungen und „Passwort vergessen“ laufen über E-Mail).';
        }
        $fromName = Validate::collapse($in['mail_from_name']);
        if (mb_strlen($fromName) > 100) {
            $errors[] = 'Der Absendername darf höchstens 100 Zeichen lang sein.';
        }
        $smtp = ['host' => '', 'port' => 587, 'encryption' => 'starttls', 'user' => '', 'password' => '', 'verify_tls' => true, 'helo' => ''];
        if (trim($in['smtp_host']) !== '') {
            [$smtp['host'], $hostError] = Validate::dbHost($in['smtp_host']);
            if ($hostError !== null) {
                $errors[] = 'SMTP-Server: Bitte nur einen Servernamen eingeben (z. B. smtp.beispiel.de).';
            }
            $enc = in_array($in['smtp_encryption'], ['starttls', 'ssl', 'none'], true) ? $in['smtp_encryption'] : 'starttls';
            $smtp['encryption'] = $enc;
            $defaultPort = $enc === 'ssl' ? 465 : ($enc === 'none' ? 25 : 587);
            $smtp['port'] = trim($in['smtp_port']) === '' ? $defaultPort : $take(Validate::port($in['smtp_port']));
            $smtp['user'] = trim($in['smtp_user']);
            $smtp['password'] = $in['smtp_password'];
            $smtp['verify_tls'] = $in['smtp_verify'] === '1';
            if ($smtp['user'] !== '' && preg_match('/[\r\n]/', $smtp['user'])) {
                $errors[] = 'Der SMTP-Benutzer ist ungültig.';
            }
        }

        if (!$adopt && $smtp['password'] !== '' && !Crypto::available()) {
            $errors[] = 'Das SMTP-Passwort kann nicht gespeichert werden: Die PHP-Erweiterung openssl fehlt.';
        }

        if ($errors) {
            return $fail(array_values(array_unique($errors)));
        }
        $secret = Security::token(32);

        // --- Datenbank (muss beim Hoster schon angelegt sein) ---------------------------------------------------
        $dsn = self::$dsnOverride;
        try {
            $pdo = Db::connect($db + ($dsn !== null ? ['dsn' => $dsn] : []));
        } catch (\PDOException $e) {
            return $fail([DatabaseSetup::explain($e, 'Die Verbindung zur Datenbank „' . $db['name'] . '“ mit dem Benutzer „' . $db['user'] . '“ ist fehlgeschlagen.')]);
        }

        $existing = Installer::existingTables($pdo, $prefix);
        $adopted = false;
        if (count($existing) === count(Db::TABLES)) {
            $users = (int)$pdo->query('SELECT COUNT(*) FROM ' . $prefix . 'users')->fetchColumn();
            if ($users > 0) {
                if (!$adopt) {
                    return $fail([
                        'In dieser Datenbank gibt es mit dem Präfix „' . $prefix . '“ bereits eine Installation (' . $users . ' Benutzer). '
                        . 'Wählen Sie ein anderes Tabellenpräfix oder übernehmen Sie die vorhandene Installation (Auswahlfeld unten).',
                    ], true);
                }
                $adopted = true;
            } elseif ($adopt) {
                return $fail(['Die vorhandene Installation enthält keinen Benutzer und kann nicht übernommen werden. Bitte das Auswahlfeld abwählen und einen Administrator angeben.']);
            }
        } elseif ($existing) {
            return $fail([
                'Mit dem Präfix „' . $prefix . '“ gibt es schon einzelne Tabellen (' . implode(', ', $existing) . '), aber keine vollständige Installation. '
                . 'Bitte ein anderes Tabellenpräfix wählen oder die Tabellen in der Datenbank löschen.',
            ]);
        } elseif ($adopt) {
            return $fail(['Unter dem Präfix „' . $prefix . '“ gibt es keine vorhandene Installation, die übernommen werden könnte. Bitte das Auswahlfeld abwählen.']);
        }

        if (!$adopted) {
            $fresh = $existing === [];
            try {
                Installer::install($pdo, $prefix, $adminEmail, $adminDisplay, $adminPassword, [
                    'unit_name'         => $unit,
                    'mail_from_address' => $from,
                    'mail_from_name'    => $fromName,
                    'smtp_host'         => $smtp['host'],
                    'smtp_port'         => (string)$smtp['port'],
                    'smtp_encryption'   => $smtp['encryption'],
                    'smtp_user'         => $smtp['user'],
                    'smtp_password'     => Crypto::encrypt($smtp['password'], $secret),
                    'smtp_verify'       => $smtp['verify_tls'] ? '1' : '0',
                ]);
            } catch (\Throwable $e) {
                if ($fresh) {
                    Installer::rollback($pdo, $prefix);
                }
                return $fail(['Die Tabellen konnten nicht angelegt werden. Hat der Datenbankbenutzer das Recht CREATE? (Meldung des Servers: ' . $e->getMessage() . ')']);
            }
        }

        // --- Konfigurationsdatei -----------------------------------------------------------------------------
        $warnings = [];
        // Ohne funktionierende E-Mail ist keine Anmeldung für weitere Benutzer möglich: Testnachricht an den Administrator.
        $testMail = null;
        if (!$adopted) {
            $mailCfg = array_replace($smtp, ['helo' => (string)(parse_url($baseUrl, PHP_URL_HOST) ?: 'localhost')]);
            [$sent, $info] = Mailer::deliver(
                $mailCfg,
                $from,
                $fromName,
                $adminEmail,
                'Testnachricht der Ressourcenbuchung',
                "Die Ressourcenbuchung für " . $unit . " ist eingerichtet.\n\nWenn Sie diese Nachricht lesen, funktioniert der E-Mail-Versand.\n"
            );
            $testMail = ['ok' => $sent, 'info' => $info, 'to' => $adminEmail];
            if (!$sent) {
                $warnings[] = 'Die Testnachricht an ' . $adminEmail . ' konnte nicht verschickt werden: ' . $info
                    . ' Die Einrichtung ist trotzdem abgeschlossen. Bitte nach der Anmeldung unter „Einstellungen“ den E-Mail-Versand korrigieren und testen, '
                    . 'denn Einladungen neuer Benutzer und „Passwort vergessen“ brauchen funktionierende E-Mails.';
            }
        }

        $dbConfig = ['host' => $host, 'port' => $port, 'name' => $db['name'], 'user' => $db['user'], 'password' => $db['password'], 'prefix' => $prefix, 'charset' => 'utf8mb4'];
        if ($dsn !== null) {
            $dbConfig['dsn'] = $dsn;
        }
        $config = [
            'base_url'         => $baseUrl,
            'pretty_urls'      => $pretty,
            'db'               => $dbConfig,
            'app_key'       => $secret,
            'client_ip_header' => '',
            'hsts'             => true,
            'force_https'      => str_starts_with(strtolower($baseUrl), 'https://'),
            'debug'            => false,
        ];

        $written = ConfigFile::write($config);
        if ($written) {
            @unlink(APP_ROOT . '/storage/setup-code.php');
        } else {
            $warnings[] = 'Die Datei storage/config.php konnte nicht geschrieben werden (keine Schreibrechte für den Ordner storage/). '
                . 'Legen Sie die Datei bitte selbst mit dem unten angezeigten Inhalt an.';
        }

        return [
            'ok'            => true,
            'errors'        => [],
            'offerAdopt'    => false,
            'warnings'      => $warnings,
            'configWritten' => $written,
            'configText'    => $written ? '' : ConfigFile::render($config),
            'adopted'       => $adopted,
            'adminEmail'    => $adminEmail,
            'testMail'      => $testMail,
            'prefix'        => $prefix,
            'loginUrl'      => $baseUrl . ($pretty ? 'admin/login' : 'index.php?r=/admin/login'),
        ];
    }

    /** @return array<string,string> */
    public static function defaults(): array
    {
        $d = array_fill_keys(self::FIELDS, '');
        return [
            'unit_name'       => '',
            'base_url'        => self::detectBaseUrl(),
            'pretty_urls'     => '1',
            'db_host'         => 'localhost',
            'db_port'         => '3306',
            'db_prefix'       => 'rb_',
            'smtp_port'       => '587',
            'smtp_encryption' => 'starttls',
            'smtp_verify'     => '1',
        ] + $d;
    }

    /** Vermutete Adresse der Anwendung aus der aktuellen Anfrage (im Formular änderbar). */
    public static function detectBaseUrl(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
            || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
        $host = (string)($_SERVER['HTTP_HOST'] ?? '');
        if (!preg_match('/^[A-Za-z0-9.-]+(:\d{1,5})?$/', $host)) {
            $host = 'localhost';
        }
        // Verzeichnis, in dem index.php liegt, aus dem Skriptpfad; sonst aus der Adresse.
        $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');
        if (str_ends_with($script, '.php')) {
            $dir = str_replace('\\', '/', dirname($script));
        } else {
            $uri = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
            $dir = str_ends_with($uri, '/') ? $uri : str_replace('\\', '/', dirname($uri));
        }
        $dir = trim($dir, '/.');
        $dir = preg_match('#^[A-Za-z0-9._~/%-]*$#', $dir) ? $dir : '';
        return ($https ? 'https' : 'http') . '://' . $host . '/' . ($dir !== '' ? $dir . '/' : '');
    }

    /** @return array{fail:list<string>,warn:list<string>} */
    private static function problems(): array
    {
        $fail = [];
        $warn = [];
        if (!is_dir(APP_ROOT . '/storage') || !is_writable(APP_ROOT . '/storage')) {
            $fail[] = 'Der Ordner storage/ ist nicht beschreibbar. Bitte Schreibrechte für den Webserver setzen (meist 755 oder 775) und die Seite neu laden.';
        }
        if (self::$dsnOverride === null && !extension_loaded('pdo_mysql')) {
            $fail[] = 'Die PHP-Erweiterung „pdo_mysql“ fehlt. Bitte beim Hoster aktivieren.';
        }
        if (!ConfigFile::dirWritable()) {
            $warn[] = 'Der Ordner storage/ ist nicht beschreibbar. Die Einrichtung kann trotzdem durchgeführt werden; die Konfigurationsdatei wird dann am Ende angezeigt und muss von Hand angelegt werden.';
        }
        if (!extension_loaded('openssl')) {
            $warn[] = 'Die PHP-Erweiterung „openssl“ fehlt. Verschlüsselter Mailversand (STARTTLS/SSL) ist dann nicht möglich.';
        }
        return ['fail' => $fail, 'warn' => $warn];
    }

    /** Liest den Einrichtungscode aus storage/setup-code.php oder legt die Datei neu an. */
    private static function ensureCode(): ?string
    {
        $file = APP_ROOT . '/storage/setup-code.php';
        if (is_file($file)) {
            $lines = preg_split('/\R/', (string)file_get_contents($file)) ?: [];
            $code = trim((string)($lines[1] ?? ''));
            if (preg_match('/^[A-Za-z0-9]{12}$/', $code)) {
                return $code;
            }
        }
        $code = Security::oneTimePassword();
        if (@file_put_contents($file, "<?php exit; ?>\n" . $code . "\n", LOCK_EX) === false) {
            return null;
        }
        @chmod($file, 0640);
        return $code;
    }

    /** @return array<string,string> */
    private static function collect(): array
    {
        $in = [];
        foreach (self::FIELDS as $f) {
            $in[$f] = Request::post($f);
        }
        return $in;
    }

    /** @param array<string,string> $values */
    private static function formVars(array $values, array $errors, bool $offerAdopt, array $notices): array
    {
        foreach (self::SECRETS as $s) {
            $values[$s] = '';
        }
        return ['title' => 'Einrichtung', 'v' => $values, 'errors' => $errors, 'offerAdopt' => $offerAdopt, 'notices' => $notices];
    }

    private static function render(string $template, array $vars): void
    {
        http_response_code(200);
        Security::sendHeaders();
        header('Content-Type: text/html; charset=utf-8');
        $content = View::capture('setup/' . $template, $vars);
        echo View::capture('setup/layout', ['title' => (string)$vars['title'], 'content' => $content]);
    }
}
