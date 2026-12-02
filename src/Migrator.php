<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/**
 * Automatische Datenbank-Updates.
 *
 * Die Schema-Version steht in der Einstellung „schema_version“. Beim ersten Aufruf nach einem Update werden alle
 * Schritte mit einer höheren Nummer nacheinander ausgeführt. Jeder Schritt prüft selbst, ob seine Änderung schon
 * vorhanden ist (zum Beispiel „Spalte existiert schon“), damit nichts doppelt läuft, auch wenn zwei Aufrufe gleichzeitig
 * starten. install/schema.sql entspricht immer dem Stand nach allen Schritten (VERSION).
 *
 * Einen neuen Schritt anlegen: VERSION erhöhen, den Schritt in steps() eintragen UND install/schema.sql anpassen.
 */
final class Migrator
{
    /** Schema-Version, die install/schema.sql und der Programmcode erwarten. */
    public const VERSION = 2;

    /**
     * Schritte nach Zielversion. Version 1 ist der Stand der ersten Installation und braucht keinen Schritt.
     *
     * @return array<int, array{0: string, 1: callable}> Zielversion => [Beschreibung, Funktion]
     */
    public static function steps(): array
    {
        return [
            2 => ['Divera-Termine (Tabelle divera_events, Spalten an bookings)', [self::class, 'step2']],
        ];
    }

    /** Version 2: Zwischenspeicher der Divera-Termine und Verknüpfung der Buchungen. Jeder Teil prüft selbst, ob er schon da ist. */
    public static function step2(): void
    {
        $pdo = Db::pdo();
        $sqlite = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite';
        foreach (Installer::statements(Db::prefix()) as $statement) {
            if (str_contains($statement, 'divera_events')) {
                $pdo->exec($sqlite ? Installer::translateForSqlite($statement) : $statement);   // CREATE TABLE IF NOT EXISTS
            }
        }
        $table = Db::prefix() . 'bookings';
        if (!self::columnExists('bookings', 'divera_event_id')) {
            $pdo->exec('ALTER TABLE ' . $table . ' ADD COLUMN divera_event_id ' . ($sqlite ? 'INTEGER' : 'BIGINT UNSIGNED') . ' NULL');
            if (!$sqlite) {
                $pdo->exec('ALTER TABLE ' . $table . ' ADD INDEX idx_divera (divera_event_id)');
            }
        }
        if (!self::columnExists('bookings', 'divera_title')) {
            $pdo->exec('ALTER TABLE ' . $table . ' ADD COLUMN divera_title VARCHAR(200) NULL');
        }
    }

    /** Gibt es die Spalte? (MySQL/MariaDB über information_schema, SQLite über PRAGMA.) */
    public static function columnExists(string $table, string $column): bool
    {
        $pdo = Db::pdo();
        $name = Db::prefix() . $table;
        if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            foreach ($pdo->query('PRAGMA table_info(' . $name . ')') as $row) {
                if (strcasecmp((string)$row['name'], $column) === 0) {
                    return true;
                }
            }
            return false;
        }
        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $st->execute([$name, $column]);
        return (int)$st->fetchColumn() > 0;
    }

    /** Aktueller Stand der Datenbank. */
    public static function current(): int
    {
        return Settings::int('schema_version');
    }

    /**
     * Führt fehlende Schritte aus. Bei einem Fehler wird eine Meldung gezeigt (Details im Server-Log) und beendet.
     *
     * @param array<int, array{0: string, 1: callable}>|null $steps nur für Tests
     * @param int|null $target nur für Tests
     * @return int Anzahl ausgeführter Schritte
     */
    public static function run(?array $steps = null, ?int $target = null, bool $exitOnError = true): int
    {
        $steps ??= self::steps();
        $target ??= self::VERSION;
        $from = self::current();
        if ($from >= $target) {
            return 0;
        }
        $done = 0;
        $version = $from;
        try {
            for ($v = $from + 1; $v <= $target; $v++) {
                if (isset($steps[$v])) {
                    [, $fn] = $steps[$v];
                    $fn();
                }
                Settings::set('schema_version', (string)$v);
                $version = $v;
                $done++;
            }
        } catch (\Throwable $e) {
            $failed = $version + 1;
            $label = $steps[$failed][0] ?? '';
            error_log('Migrator: Schritt ' . $failed . ' (' . $label . ') fehlgeschlagen: ' . $e->getMessage());
            if (!$exitOnError) {
                throw $e;
            }
            Bootstrap::fatal('Die Aktualisierung der Datenbank ist bei Schritt ' . $failed . ($label !== '' ? ' („' . $label . '“)' : '')
                . ' fehlgeschlagen. Die Anwendung bleibt gesperrt, bis das behoben ist. Bitte die Datei storage/php-errors.log.php prüfen '
                . 'und die Datenbank sichern, bevor Sie es erneut versuchen (Seite neu laden).');
        }
        Audit::log('datenbank_aktualisiert', 'Schema-Version ' . $from . ' → ' . $version, Audit::system());
        return $done;
    }
}
