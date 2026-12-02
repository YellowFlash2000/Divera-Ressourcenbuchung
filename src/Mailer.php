<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/**
 * Versand reiner Textmails (UTF-8) über SMTP oder, wenn kein SMTP-Server eingetragen ist, über mail().
 */
final class Mailer
{
    /**
     * Versand mit den gespeicherten Einstellungen (Einstellungen, Abschnitt E-Mail-Versand).
     *
     * @return array{0: bool, 1: string} [Erfolg, Meldung]
     */
    public static function send(string $to, string $subject, string $body): array
    {
        return self::deliver(
            self::smtpSettings(),
            Settings::get('mail_from_address'),
            Settings::get('mail_from_name'),
            $to,
            $subject,
            $body
        );
    }

    /** SMTP-Angaben aus den Einstellungen (das Kennwort wird entschlüsselt). */
    public static function smtpSettings(): array
    {
        return [
            'host'       => Settings::get('smtp_host'),
            'port'       => (int)Settings::get('smtp_port'),
            'encryption' => Settings::get('smtp_encryption'),
            'user'       => Settings::get('smtp_user'),
            'password'   => Crypto::decrypt(Settings::get('smtp_password')),
            'verify_tls' => Settings::get('smtp_verify') === '1',
            'helo'       => '',
        ];
    }

    /**
     * Versand mit ausdrücklich übergebenen Angaben (auch für den Einrichtungsdialog, bevor es eine Konfiguration gibt).
     *
     * @param array<string,mixed> $smtp host, port, encryption, user, password, verify_tls, helo; ohne host wird mail() verwendet
     * @return array{0: bool, 1: string} [Erfolg, Meldung]
     */
    public static function deliver(array $smtp, string $from, string $fromName, string $to, string $subject, string $body): array
    {
        if (!Validate::email($from)) {
            return [false, 'Es ist noch keine gültige Absenderadresse eingestellt (Einstellungen, Abschnitt E-Mail-Versand).'];
        }
        if (!Validate::email($to)) {
            return [false, 'Die Empfängeradresse ist ungültig.'];
        }

        $message = self::build($from, $fromName, $to, $subject, $body);

        if ((string)($smtp['host'] ?? '') !== '') {
            try {
                self::smtp($smtp, $from, $to, $message['raw']);
                return [true, 'Die Nachricht wurde über SMTP (' . $smtp['host'] . ') zugestellt bzw. angenommen.'];
            } catch (\Throwable $e) {
                return [false, 'SMTP-Fehler: ' . $e->getMessage()];
            }
        }

        $headers = implode("\r\n", $message['headers_without_to_subject']);
        $ok = @mail($to, $message['subject'], $message['body'], $headers, '-f' . $from);
        if (!$ok) {
            $ok = @mail($to, $message['subject'], $message['body'], $headers);
        }
        return $ok
            ? [true, 'Die Nachricht wurde an mail()/sendmail übergeben (ohne SMTP, landet häufig im Spam-Ordner).']
            : [false, 'mail() hat die Nachricht nicht angenommen. Bitte unter Einstellungen einen SMTP-Server eintragen.'];
    }

    /**
     * Baut Kopfzeilen und Text einer Nachricht.
     *
     * @return array{raw:string, subject:string, body:string, headers_without_to_subject:list<string>}
     */
    public static function build(string $from, string $fromName, string $to, string $subject, string $body): array
    {
        $subject = self::oneLine($subject);
        $encSubject = mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n", strlen('Subject: '));
        $domain = substr(strrchr($from, '@') ?: '@localhost', 1);

        $encBody = quoted_printable_encode((string)preg_replace("/\r\n|\r|\n/", "\r\n", $body));

        $common = [
            'From: ' . self::formatAddress($from, $fromName),
            'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: quoted-printable',
        ];
        $all = array_merge(
            [$common[0], 'To: ' . self::oneLine($to), 'Subject: ' . $encSubject],
            array_slice($common, 1)
        );

        return [
            'raw'                        => implode("\r\n", $all) . "\r\n\r\n" . $encBody,
            'subject'                    => $encSubject,
            'body'                       => $encBody,
            'headers_without_to_subject' => $common,
        ];
    }

    public static function formatAddress(string $address, string $name): string
    {
        $address = self::oneLine($address);
        $name = self::oneLine($name);
        if ($name === '') {
            return $address;
        }
        if (preg_match('/^[A-Za-z0-9 ._-]+$/', $name)) {
            return '"' . $name . '" <' . $address . '>';
        }
        return mb_encode_mimeheader($name, 'UTF-8', 'B', "\r\n", strlen('From: ')) . ' <' . $address . '>';
    }

    /** Entfernt Zeilenumbrüche (Schutz vor eingeschleusten Kopfzeilen). */
    private static function oneLine(string $s): string
    {
        return trim((string)preg_replace('/[\r\n\0]+/', ' ', $s));
    }

    /** Sendet eine fertige Nachricht über einen SMTP-Server. Wirft bei Fehlern eine Ausnahme. */
    private static function smtp(array $cfg, string $from, string $to, string $raw): void
    {
        [$sock] = self::open($cfg);
        try {
            self::command($sock, 'MAIL FROM:<' . $from . '>', [250]);
            self::command($sock, 'RCPT TO:<' . $to . '>', [250, 251]);
            self::command($sock, 'DATA', [354]);
            self::write($sock, preg_replace('/^\./m', '..', $raw) . "\r\n.\r\n");
            self::expect($sock, [250]);
            self::quit($sock);
        } finally {
            fclose($sock);
        }
    }

    /**
     * Prüft Verbindung, Verschlüsselung und Anmeldung am SMTP-Server, ohne eine Nachricht zu senden.
     *
     * @return ?string null bei Erfolg, sonst die Fehlermeldung
     */
    public static function checkSmtp(array $cfg): ?string
    {
        if ((string)($cfg['host'] ?? '') === '') {
            return null;
        }
        try {
            [$sock] = self::open($cfg);
            try {
                self::quit($sock);
            } finally {
                fclose($sock);
            }
            return null;
        } catch (\Throwable $e) {
            return $e->getMessage();
        }
    }

    /**
     * Verbindet zum SMTP-Server (inklusive STARTTLS und Anmeldung).
     *
     * @return array{0:resource,1:string} Verbindung und Fähigkeiten des Servers
     */
    private static function open(array $cfg): array
    {
        $host = (string)$cfg['host'];
        $port = (int)($cfg['port'] ?? 587);
        $enc = strtolower((string)($cfg['encryption'] ?? 'starttls'));
        $verify = (bool)($cfg['verify_tls'] ?? true);
        $helo = (string)($cfg['helo'] ?? '') !== '' ? (string)$cfg['helo'] : (string)(parse_url(Config::origin(), PHP_URL_HOST) ?: 'localhost');

        $context = stream_context_create(['ssl' => [
            'verify_peer'       => $verify,
            'verify_peer_name'  => $verify,
            'allow_self_signed' => !$verify,
            'peer_name'         => $host,
        ]]);
        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
        if ($sock === false) {
            throw new \RuntimeException('Keine Verbindung zu ' . $host . ':' . $port . ' (' . ($errstr !== '' ? $errstr : 'Fehler ' . $errno) . ').');
        }
        stream_set_timeout($sock, 20);

        try {
            self::expect($sock, [220]);
            $caps = self::ehlo($sock, $helo);

            if ($enc === 'starttls') {
                if (!str_contains($caps, 'STARTTLS')) {
                    throw new \RuntimeException('Der Server bietet kein STARTTLS an.');
                }
                self::command($sock, 'STARTTLS', [220]);
                if (stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                    throw new \RuntimeException('Die verschlüsselte Verbindung (TLS) konnte nicht aufgebaut werden.');
                }
                $caps = self::ehlo($sock, $helo);
            }

            $user = (string)($cfg['user'] ?? '');
            if ($user !== '') {
                $pass = (string)($cfg['password'] ?? '');
                if (preg_match('/AUTH[ =][^\r\n]*\bPLAIN\b/', $caps)) {
                    self::command($sock, 'AUTH PLAIN ' . base64_encode("\0" . $user . "\0" . $pass), [235], true);
                } elseif (preg_match('/AUTH[ =][^\r\n]*\bLOGIN\b/', $caps)) {
                    self::command($sock, 'AUTH LOGIN', [334]);
                    self::command($sock, base64_encode($user), [334], true);
                    self::command($sock, base64_encode($pass), [235], true);
                } else {
                    throw new \RuntimeException('Der Server bietet keine unterstützte Anmeldung (PLAIN/LOGIN) an.');
                }
            }
        } catch (\Throwable $e) {
            fclose($sock);
            throw $e;
        }
        return [$sock, $caps];
    }

    /** @param resource $sock */
    private static function quit($sock): void
    {
        try {
            self::command($sock, 'QUIT', [221]);
        } catch (\Throwable) {
            // Das Ende der Sitzung ist unwichtig.
        }
    }

    private static function ehlo($sock, string $helo): string
    {
        return strtoupper(self::command($sock, 'EHLO ' . $helo, [250]));
    }

    /** @param resource $sock */
    private static function command($sock, string $line, array $okCodes, bool $secret = false): string
    {
        self::write($sock, $line . "\r\n");
        return self::expect($sock, $okCodes, $secret);
    }

    /** @param resource $sock */
    private static function write($sock, string $data): void
    {
        $len = strlen($data);
        for ($sent = 0; $sent < $len;) {
            $n = @fwrite($sock, substr($data, $sent));
            if ($n === false || $n === 0) {
                throw new \RuntimeException('Die Verbindung zum Mailserver wurde unterbrochen.');
            }
            $sent += $n;
        }
    }

    /** @param resource $sock */
    private static function expect($sock, array $okCodes, bool $secret = false): string
    {
        $text = '';
        while (($line = fgets($sock, 1024)) !== false) {
            $text .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        if ($text === '') {
            throw new \RuntimeException('Keine Antwort vom Mailserver (Zeitüberschreitung).');
        }
        $code = (int)substr($text, 0, 3);
        if (!in_array($code, $okCodes, true)) {
            throw new \RuntimeException('Mailserver antwortet: ' . trim($text));
        }
        return $text;
    }
}
