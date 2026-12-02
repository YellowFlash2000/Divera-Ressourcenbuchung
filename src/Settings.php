<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/**
 * Einstellungen aus der Tabelle "settings". Fehlende Werte fallen auf die Standardwerte zurück.
 */
final class Settings
{
    /** Standardwerte aller bekannten Einstellungen (alle als Text gespeichert). */
    private const DEFAULTS = [
        'unit_name'              => 'Feuerwehr',
        'theme_default'          => 'auto',      // auto | light | dark
        'list_weeks'             => '',
        'list_max_entries'       => '',
        'max_duration_days'      => '14',
        'max_lead_months'        => '12',
        'booking_limit_mail'     => '20',        // Buchungen je E-Mail-Adresse und Stunde (Nutzer)
        'booking_limit_ip'       => '20',        // Buchungen je Anschluss (IP-Adresse) und Stunde (Nutzer)
        'link_ttl_minutes'       => '30',
        'session_minutes'        => '120',
        'retention_days'         => '7',
        'audit_retention_months' => '12',
        'embed_check'            => '0',
        'embed_hosts'            => 'app.divera247.com',
        'mail_from_address'      => '',
        'mail_from_name'         => '',
        'smtp_host'              => '',
        'smtp_port'              => '587',
        'smtp_encryption'        => 'starttls',   // starttls | ssl | none
        'smtp_user'              => '',
        'smtp_password'          => '',          // verschlüsselt (siehe Crypto)
        'smtp_verify'            => '1',         // Zertifikat des Mailservers prüfen
        'divera_enabled'         => '0',         // Divera-Termine abrufen
        'divera_host'            => 'app.divera247.com',
        'divera_key'             => '',          // verschlüsselt (siehe Crypto, Zweck „divera-key“)
        'divera_show_all'        => '1',         // in der Gesamtliste anzeigen
        'divera_on_delete'       => 'keep',      // Buchung zu einem in Divera gelöschten Termin: keep | delete
        'divera_show_text'       => '0',         // Beschreibungstext anzeigen (und speichern)
        'divera_cache_minutes'   => '10',
        'divera_last_fetch'      => '',          // intern: letzter Abrufversuch (UTC)
        'divera_last_ok'         => '',          // intern: letzter erfolgreicher Abruf (UTC)
        'divera_last_error'      => '',          // intern: Fehler des letzten Abrufs
        'divera_last_count'      => '0',         // intern: Zahl der übernommenen Termine
        'embed_key'              => '',          // intern: Schlüssel der iframe-URL
        'last_cleanup'           => '',          // intern: Datum der letzten Bereinigung
        'schema_version'         => '1',         // intern: Stand des Datenbankschemas (siehe Migrator)
    ];

    private static ?array $cache = null;

    /** Zwischenspeicher leeren (nach Wechsel der Datenbank, vor allem in Tests). */
    public static function flush(): void
    {
        self::$cache = null;
    }

    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    /** @return array<string,string> */
    public static function all(): array
    {
        if (self::$cache === null) {
            $values = self::DEFAULTS;
            foreach (Db::all('SELECT skey, svalue FROM settings') as $row) {
                if (array_key_exists($row['skey'], $values)) {
                    $values[$row['skey']] = (string)$row['svalue'];
                }
            }
            self::$cache = $values;
        }
        return self::$cache;
    }

    public static function get(string $key): string
    {
        $all = self::all();
        if (!array_key_exists($key, $all)) {
            throw new \InvalidArgumentException('Unbekannte Einstellung: ' . $key);
        }
        return $all[$key];
    }

    public static function int(string $key): int
    {
        return (int)self::get($key);
    }

    /** Optionale Zahl: leer (oder 0) bedeutet „unbegrenzt“ und ergibt null. */
    public static function optInt(string $key): ?int
    {
        $v = trim(self::get($key));
        return $v !== '' && (int)$v > 0 ? (int)$v : null;
    }

    public static function bool(string $key): bool
    {
        return self::get($key) === '1';
    }

    public static function set(string $key, string $value): void
    {
        if (!array_key_exists($key, self::DEFAULTS)) {
            throw new \InvalidArgumentException('Unbekannte Einstellung: ' . $key);
        }
        if (Db::value('SELECT 1 FROM settings WHERE skey = ?', [$key]) !== null) {
            Db::run('UPDATE settings SET svalue = ? WHERE skey = ?', [$value, $key]);
        } else {
            Db::run('INSERT INTO settings (skey, svalue) VALUES (?, ?)', [$key, $value]);
        }
        self::$cache = null;
    }

    /** @param array<string,string> $values */
    public static function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            self::set($key, $value);
        }
    }
}
