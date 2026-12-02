<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

final class Db
{
    /** Alle Tabellen der Anwendung (ohne Präfix). */
    public const TABLES = ['users', 'resources', 'booking_series', 'bookings', 'booking_resources', 'settings', 'audit_log', 'rate_limits', 'password_resets', 'embed_log', 'divera_events'];

    private static ?\PDO $pdo = null;
    private static ?string $prefix = null;

    public static function pdo(): \PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        return self::$pdo = self::connect((array)Config::get('db'));
    }

    /** Tabellenpräfix aus der Konfiguration (leer, wenn keines eingestellt ist). */
    public static function prefix(): string
    {
        return self::$prefix ?? (string)Config::get('db.prefix', '');
    }

    /** Verbindung und Präfix zurücksetzen (Tests). */
    public static function reset(?string $prefix = null): void
    {
        self::$pdo = null;
        self::$prefix = $prefix;
    }

    /**
     * Setzt vor die Tabellennamen der Anwendung das Präfix. Ersetzt wird nur, wo ein Tabellenname
     * stehen muss (nach FROM, JOIN, INTO, UPDATE, REFERENCES, TABLE [IF [NOT] EXISTS]).
     */
    public static function applyPrefix(string $sql, string $prefix): string
    {
        if ($prefix === '') {
            return $sql;
        }
        $names = implode('|', self::TABLES);
        return (string)preg_replace(
            '/\b(FROM|JOIN|INTO|UPDATE|REFERENCES|TABLE(?:\s+IF\s+(?:NOT\s+)?EXISTS)?)(\s+)(' . $names . ')\b/i',
            '$1$2' . $prefix . '$3',
            $sql
        );
    }

    /** SQL mit dem eingestellten Tabellenpräfix versehen. */
    public static function q(string $sql): string
    {
        return self::applyPrefix($sql, self::prefix());
    }

    /**
     * Verbindung herstellen (auch vom Einrichtungsdialog genutzt). Ein gesetzter 'dsn' hat Vorrang (nur für Tests).
     * Ohne Datenbanknamen wird nur zum Server verbunden (zum Anlegen einer Datenbank).
     */
    public static function connect(array $db): \PDO
    {
        $dsn = (string)($db['dsn'] ?? '');
        if ($dsn === '') {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;%scharset=%s',
                (string)($db['host'] ?? 'localhost'),
                (int)($db['port'] ?? 3306),
                ($db['name'] ?? '') !== '' ? 'dbname=' . $db['name'] . ';' : '',
                (string)($db['charset'] ?? 'utf8mb4')
            );
        }
        $pdo = new \PDO($dsn, ($db['user'] ?? '') !== '' ? (string)$db['user'] : null, ($db['password'] ?? '') !== '' ? (string)$db['password'] : null, [
            \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
        return $pdo;
    }

    /** @return list<array<string,mixed>> */
    public static function all(string $sql, array $params = []): array
    {
        $st = self::pdo()->prepare(self::q($sql));
        $st->execute($params);
        return $st->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function one(string $sql, array $params = []): ?array
    {
        $st = self::pdo()->prepare(self::q($sql));
        $st->execute($params);
        $row = $st->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $st = self::pdo()->prepare(self::q($sql));
        $st->execute($params);
        $v = $st->fetchColumn();
        return $v === false ? null : $v;
    }

    /** Führt eine Anweisung aus und liefert die Zahl der betroffenen Zeilen. */
    public static function run(string $sql, array $params = []): int
    {
        $st = self::pdo()->prepare(self::q($sql));
        $st->execute($params);
        return $st->rowCount();
    }

    public static function insert(string $sql, array $params = []): int
    {
        $st = self::pdo()->prepare(self::q($sql));
        $st->execute($params);
        return (int)self::pdo()->lastInsertId();
    }

    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
