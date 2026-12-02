<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * Konfiguration der Ressourcenbuchung.
 *
 * Normalerweise erzeugt der Einrichtungsdialog die Datei storage/config.php beim ersten Aufruf selbst.
 * Diese Vorlage dient nur zum Nachschlagen oder zur Einrichtung von Hand (nach storage/config.php kopieren).
 * Die Datei config.php enthält Zugangsdaten und darf nie weitergegeben werden.
 */
defined('APP_ROOT') or exit;

return [
    // Vollständige Adresse der Anwendung, mit https und abschließendem Schrägstrich.
    // Beispiele: 'https://buchung.beispiel.de/'  oder  'https://www.beispiel.de/ressourcen/'
    'base_url' => 'https://www.example.de/ressourcen/',

    // true  = schöne Adressen wie /admin/login (benötigt die mitgelieferte .htaccess, Apache)
    // false = Adressen der Form index.php?r=/admin/login (funktioniert ohne Umleitungsregeln)
    'pretty_urls' => true,

    // Datenbank (MySQL/MariaDB)
    'db' => [
        'host'     => 'localhost',
        'port'     => 3306,
        'name'     => '',
        'user'     => '',
        'password' => '',
        'prefix'   => '',             // optional, z. B. 'rb_' (jeder Tabellenname erhält dieses Präfix)
    ],

    // Geheimer Schlüssel für signierte Links, mindestens 32 zufällige Zeichen.
    // Beliebiger Zufallswert, z. B. mit einem Passwortgenerator erzeugt.
    'app_key' => '',

    // E-Mail-Versand über SMTP (empfohlen: Postfach der eigenen Domain).
    // Bleibt 'host' leer, wird die PHP-Funktion mail() verwendet (landet oft im Spam-Ordner).
    'smtp' => [
        'host'       => '',
        'port'       => 587,
        'encryption' => 'starttls',   // 'starttls' (Port 587), 'ssl' (Port 465) oder 'none'
        'user'       => '',
        'password'   => '',
        'verify_tls' => true,         // Zertifikat des Mailservers prüfen
    ],

    // Nur ändern, wenn die Systemprüfung hinter einem Proxy die falsche IP-Adresse zeigt.
    // Beispiel: 'X-Forwarded-For'. Es wird der letzte Eintrag der Liste verwendet.
    'client_ip_header' => '',

    // Strict-Transport-Security senden (nur bei https).
    'hsts' => true,

    // Leitet unverschlüsselte Aufrufe auf https weiter (nur wirksam, wenn base_url mit https:// beginnt).
    // Hinter einem Proxy, der die Verschlüsselung übernimmt, erkennt die Anwendung das an den üblichen Proxy-Kopfzeilen;
    // meldet Ihr Hoster keine, schalten Sie dies auf false.
    'force_https' => true,

    // Fehlermeldungen im Browser anzeigen (nur zur Fehlersuche).
    'debug' => false,
];
