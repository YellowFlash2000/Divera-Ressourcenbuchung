<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/**
 * Prüfregeln für Eingaben. Die Funktionen liefern [bereinigter Wert, Fehlermeldung oder null].
 */
final class Validate
{
    /** Leerraum am Rand entfernen und mehrfachen Leerraum zu einem Leerzeichen zusammenfassen. */
    public static function collapse(string $s): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', $s));
    }

    /** @return array{0:string,1:?string} */
    public static function resourceName(string $raw): array
    {
        $v = self::collapse($raw);
        if ($v === '') {
            return [$v, 'Bitte einen Namen eingeben.'];
        }
        if (mb_strlen($v) > 80) {
            return [$v, 'Der Name darf höchstens 80 Zeichen lang sein.'];
        }
        if (str_contains($v, '+')) {
            return [$v, 'Der Name darf kein „+“ enthalten (das Zeichen trennt Ressourcen beim CSV-Import).'];
        }
        if (preg_match('/[\x00-\x1F\x7F]/u', $v)) {
            return [$v, 'Der Name enthält ungültige Zeichen.'];
        }
        return [$v, null];
    }

    /** @return array{0:?string,1:?string} leeres Kürzel ist erlaubt und ergibt null */
    public static function shortCode(string $raw): array
    {
        $v = trim($raw);
        if ($v === '') {
            return [null, null];
        }
        if (!preg_match('/^[\p{L}\p{N}._\/-]{1,20}$/u', $v)) {
            return [$v, 'Das Kürzel darf höchstens 20 Zeichen lang sein und keine Leerzeichen und kein „+“ enthalten '
                . '(erlaubt: Buchstaben, Ziffern und - _ . /).'];
        }
        return [$v, null];
    }

    /** @return array{0:string,1:?string} E-Mail-Adresse, kleingeschrieben und geprüft */
    public static function emailAddress(string $raw, string $what = 'E-Mail-Adresse'): array
    {
        $v = strtolower(trim($raw));
        if (!self::email($v)) {
            return [$v, 'Bitte eine gültige ' . $what . ' eingeben.'];
        }
        return [$v, null];
    }

    /** @return array{0:string,1:?string} */
    public static function displayName(string $raw): array
    {
        $v = self::collapse($raw);
        if ($v === '' || mb_strlen($v) > 100) {
            return [$v, 'Bitte einen Anzeigenamen mit höchstens 100 Zeichen eingeben.'];
        }
        return [$v, null];
    }

    public static function email(string $v): bool
    {
        return $v !== '' && mb_strlen($v) <= 190 && !preg_match('/[\r\n]/', $v)
            && filter_var($v, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Passwortregeln: 10 bis 200 Zeichen, Wiederholung stimmt, nicht gleich der E-Mail-Adresse (Groß-/Kleinschreibung egal).
     *
     * @return array{0:string,1:?string}
     */
    public static function newPassword(string $pw, string $pw2, string $email = ''): array
    {
        if (mb_strlen($pw) < Auth::MIN_PASSWORD) {
            return [$pw, 'Das Passwort muss mindestens ' . Auth::MIN_PASSWORD . ' Zeichen lang sein.'];
        }
        if (strlen($pw) > 200) {
            return [$pw, 'Das Passwort ist zu lang (höchstens 200 Zeichen).'];
        }
        if ($pw !== $pw2) {
            return [$pw, 'Die beiden Passwörter stimmen nicht überein.'];
        }
        if ($email !== '' && mb_strtolower(trim($pw)) === mb_strtolower(trim($email))) {
            return [$pw, 'Das Passwort darf nicht Ihre E-Mail-Adresse sein. Bitte wählen Sie ein anderes.'];
        }
        return [$pw, null];
    }

    /**
     * Liste erlaubter Hosts: je Zeile (oder durch Komma/Leerzeichen getrennt) ein Hostname,
     * optional mit Platzhalter am Anfang ("*.beispiel.de"). Adressen werden auf den Host gekürzt.
     *
     * @return array{0:list<string>,1:?string}
     */
    public static function hosts(string $raw): array
    {
        $hosts = [];
        foreach (preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
            $t = strtolower($token);
            $t = (string)preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $t);   // Schema entfernen
            $t = (string)preg_replace('#[/?\#].*$#', '', $t);               // Pfad entfernen
            $t = (string)preg_replace('#:\d+$#', '', $t);                   // Port entfernen
            if (!preg_match('/^(\*\.)?([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $t)) {
                return [[], 'Ungültiger Host: „' . $token . '“. Bitte nur Hostnamen eintragen, z. B. app.divera247.com oder *.beispiel.de.'];
            }
            $hosts[$t] = $t;
        }
        return [array_values($hosts), null];
    }

    /** @return array{0:string,1:?string} Tabellenpräfix; ein fehlender Unterstrich am Ende wird ergänzt */
    public static function dbPrefix(string $raw): array
    {
        $v = trim($raw);
        if ($v === '') {
            return ['', null];
        }
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,19}$/', $v)) {
            return [$v, 'Das Tabellenpräfix darf höchstens 20 Zeichen lang sein, muss mit einem Buchstaben beginnen und darf nur Buchstaben, Ziffern und Unterstriche enthalten.'];
        }
        return [str_ends_with($v, '_') ? $v : $v . '_', null];
    }

    /** @return array{0:string,1:?string} */
    public static function dbName(string $raw): array
    {
        $v = trim($raw);
        if (!preg_match('/^[A-Za-z0-9_$-]{1,64}$/', $v)) {
            return [$v, 'Der Datenbankname darf nur Buchstaben, Ziffern und _ $ - enthalten (höchstens 64 Zeichen).'];
        }
        return [$v, null];
    }

    /** @return array{0:string,1:?string} */
    public static function dbUser(string $raw): array
    {
        $v = trim($raw);
        if (!preg_match('/^[A-Za-z0-9_.@-]{1,64}$/', $v)) {
            return [$v, 'Der Datenbankbenutzer darf nur Buchstaben, Ziffern und _ . @ - enthalten (höchstens 64 Zeichen).'];
        }
        return [$v, null];
    }

    /** @return array{0:string,1:?string} */
    public static function dbHost(string $raw): array
    {
        $v = trim($raw);
        if ($v === '') {
            $v = 'localhost';
        }
        if (!preg_match('/^[A-Za-z0-9]([A-Za-z0-9.-]{0,253}[A-Za-z0-9])?$/', $v)) {
            return [$v, 'Der Datenbankserver darf nur Buchstaben, Ziffern, Punkt und Bindestrich enthalten (z. B. localhost).'];
        }
        return [$v, null];
    }

    /** @return array{0:int,1:?string} */
    public static function port(string $raw): array
    {
        $v = trim($raw);
        if ($v === '') {
            return [3306, null];
        }
        if (!ctype_digit($v) || (int)$v < 1 || (int)$v > 65535) {
            return [3306, 'Der Port muss eine Zahl zwischen 1 und 65535 sein.'];
        }
        return [(int)$v, null];
    }

    /** @return array{0:string,1:?string} Basisadresse, immer mit abschließendem Schrägstrich */
    public static function baseUrl(string $raw): array
    {
        $v = trim($raw);
        if (!preg_match('#^https?://[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?(:\d{1,5})?(/[A-Za-z0-9._~%/-]*)?$#', $v)) {
            return [$v, 'Bitte die vollständige Adresse der Anwendung eingeben, z. B. https://buchung.beispiel.de/ (nur Buchstaben, Ziffern und . - _ im Pfad).'];
        }
        return [rtrim($v, '/') . '/', null];
    }
}
