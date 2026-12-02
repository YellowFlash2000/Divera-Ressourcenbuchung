<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/** Legt Tabellen, Standardeinstellungen und den ersten Admin an (genutzt vom Einrichtungsdialog). */
final class Installer
{
    /** Reihenfolge zum Löschen (abhängige Tabellen zuerst). */
    private const DROP_ORDER = ['booking_resources', 'bookings', 'booking_series', 'audit_log', 'rate_limits', 'embed_log', 'password_resets', 'divera_events', 'settings', 'resources', 'users'];

    /** @return list<string> einzelne SQL-Anweisungen aus install/schema.sql, mit Tabellenpräfix */
    public static function statements(string $prefix = ''): array
    {
        $sql = (string)file_get_contents(APP_ROOT . '/install/schema.sql');
        $sql = (string)preg_replace('/--[^\n]*/', '', $sql);
        $parts = array_map('trim', explode(';', $sql));
        $parts = array_values(array_filter($parts, static fn(string $s): bool => $s !== ''));
        return array_map(static fn(string $s): string => Db::applyPrefix($s, $prefix), $parts);
    }

    /** Übersetzung des MySQL-Schemas für SQLite. Nur für automatische Tests gedacht. */
    public static function translateForSqlite(string $sql): string
    {
        $sql = (string)preg_replace('/\s*ENGINE=\w+(\s+DEFAULT CHARSET=\w+)?(\s+COLLATE=\w+)?/i', '', $sql);
        $sql = (string)preg_replace('/(BIG)?INT UNSIGNED AUTO_INCREMENT PRIMARY KEY/i', 'INTEGER PRIMARY KEY AUTOINCREMENT', $sql);
        $sql = (string)preg_replace('/\b(SMALL|BIG)?INT UNSIGNED\b/i', 'INTEGER', $sql);
        $sql = (string)preg_replace('/TINYINT\(1\)/i', 'INTEGER', $sql);
        $sql = (string)preg_replace('/ENUM\([^)]*\)/i', 'TEXT', $sql);
        $sql = (string)preg_replace('/,\s*INDEX\s+\w+\s*\([^)]*\)/i', '', $sql);
        return $sql;
    }

    /** @return list<string> Namen (ohne Präfix) der Tabellen, die in der Datenbank schon vorhanden sind */
    public static function existingTables(\PDO $pdo, string $prefix): array
    {
        $found = [];
        foreach (Db::TABLES as $table) {
            try {
                $pdo->query('SELECT 1 FROM ' . $prefix . $table . ' LIMIT 1')->closeCursor();
                $found[] = $table;
            } catch (\PDOException) {
                // Tabelle fehlt
            }
        }
        return $found;
    }

    /** Alle Tabellen vorhanden und mindestens ein Benutzer angelegt. */
    public static function isInstalled(\PDO $pdo, string $prefix = ''): bool
    {
        if (count(self::existingTables($pdo, $prefix)) !== count(Db::TABLES)) {
            return false;
        }
        try {
            return (int)$pdo->query('SELECT COUNT(*) FROM ' . $prefix . 'users')->fetchColumn() > 0;
        } catch (\PDOException) {
            return false;
        }
    }

    /**
     * Legt Tabellen, Standardeinstellungen und den ersten Admin an.
     *
     * @param array<string,string> $settings zusätzliche Einstellungen (z. B. unit_name, mail_from_address)
     */
    public static function install(\PDO $pdo, string $prefix, string $email, string $displayName, string $password, array $settings = []): void
    {
        $sqlite = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite';
        foreach (self::statements($prefix) as $statement) {
            $pdo->exec($sqlite ? self::translateForSqlite($statement) : $statement);
        }

        $now = Time::nowUtc();
        $st = $pdo->prepare('SELECT 1 FROM ' . $prefix . 'settings WHERE skey = ?');
        $ins = $pdo->prepare('INSERT INTO ' . $prefix . 'settings (skey, svalue) VALUES (?, ?)');
        $initial = ['embed_key' => Security::token(20), 'last_cleanup' => '', 'schema_version' => (string)Migrator::VERSION] + array_filter(
            $settings,
            static fn(string $v): bool => $v !== ''
        );
        foreach ($initial as $key => $value) {
            $st->execute([$key]);
            if ($st->fetchColumn() === false) {
                $ins->execute([$key, $value]);
            }
        }

        $pdo->prepare(
            'INSERT INTO ' . $prefix . 'users (email, display_name, password_hash, created_at) VALUES (?, ?, ?, ?)'
        )->execute([strtolower($email), $displayName, Auth::hashPassword($password), $now]);
    }

    /** Entfernt alle Tabellen der Anwendung mit diesem Präfix (nur nach einer abgebrochenen Neuinstallation). */
    public static function rollback(\PDO $pdo, string $prefix): void
    {
        foreach (self::DROP_ORDER as $table) {
            try {
                $pdo->exec('DROP TABLE IF EXISTS ' . $prefix . $table);
            } catch (\PDOException) {
                // weitermachen, so viel wie möglich aufräumen
            }
        }
    }
}
