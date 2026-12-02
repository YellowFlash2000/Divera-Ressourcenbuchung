<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/**
 * Verschlüsselt kleine Geheimnisse (z. B. das SMTP-Kennwort) für die Ablage in der Datenbank.
 * Der Schlüssel wird aus app_key (storage/config.php) abgeleitet und liegt nie in der Datenbank.
 * AES-256-GCM: Veränderungen am gespeicherten Wert werden beim Entschlüsseln erkannt.
 */
final class Crypto
{
    private const PREFIX = 'v1:';

    public static function available(): bool
    {
        return function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true);
    }

    public static function encrypt(string $plain, ?string $secret = null, string $purpose = 'smtp-password'): string
    {
        if ($plain === '') {
            return '';
        }
        if (!self::available()) {
            throw new \RuntimeException('Die PHP-Erweiterung openssl fehlt, das Kennwort kann nicht sicher gespeichert werden.');
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key($secret, $purpose), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('Verschlüsselung fehlgeschlagen.');
        }
        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    /** Liefert den Klartext oder einen leeren Text, wenn der Wert fehlt, beschädigt ist oder der Schlüssel nicht passt. */
    public static function decrypt(string $stored, ?string $secret = null, string $purpose = 'smtp-password'): string
    {
        if ($stored === '' || !str_starts_with($stored, self::PREFIX) || !self::available()) {
            return '';
        }
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key($secret, $purpose), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? '' : $plain;
    }

    /** Je Verwendungszweck ein eigener Schlüssel; 'smtp-password' ist der ursprüngliche Zweck und bleibt unverändert. */
    private static function key(?string $secret, string $purpose): string
    {
        return hash('sha256', $purpose . '|' . ($secret ?? (string)Config::get('app_key')), true);
    }
}
