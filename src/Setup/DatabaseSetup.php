<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Setup;

defined('APP_ROOT') or exit;

/** Verständliche Fehlertexte für Datenbankfehler im Einrichtungsdialog. */
final class DatabaseSetup
{
    public static function explain(\PDOException $e, string $context): string
    {
        $code = (int)($e->errorInfo[1] ?? 0);
        $raw = trim((string)preg_replace('/^SQLSTATE\[[^\]]*\]\s*(\[\d+\]\s*)?/', '', $e->getMessage()));
        $hint = match (true) {
            $code === 1045 => 'Benutzername oder Kennwort wurden abgelehnt.',
            $code === 1044, $code === 1142, $code === 1227 => 'Dem Benutzer fehlt die Berechtigung dafür.',
            $code === 1049 => 'Die Datenbank gibt es nicht. Bitte den Namen prüfen oder die Datenbank zuerst beim Hoster anlegen (im Kundenmenü des Webspace-Pakets).',
            in_array($code, [2002, 2003, 2006], true) => 'Der Datenbankserver ist unter dieser Adresse nicht erreichbar. Bitte Server und Port prüfen (bei Hostern oft nicht „localhost“).',
            $code === 1396 => 'Der Benutzer existiert schon und kann nicht neu angelegt werden.',
            str_contains($e->getMessage(), 'could not find driver') => 'Der PHP-Datenbanktreiber „pdo_mysql“ fehlt auf dem Server.',
            default => '',
        };
        return $context . ($hint !== '' ? ' ' . $hint : '') . ' (Meldung des Servers: ' . $raw . ')';
    }
}
