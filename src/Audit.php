<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/**
 * Protokoll wichtiger Aktionen (Admins, Buchende, System).
 *
 * Grundsätze: Das Protokollieren darf eine Aktion nie scheitern lassen; es werden nie Passwörter, Links oder Tokens
 * aufgenommen; Änderungen stehen als „vorher → nachher“ im Protokoll.
 */
final class Audit
{
    /** Anzeigenamen aller Aktionsarten (einzige Quelle für Seite, Filter und CSV-Export). */
    public const LABELS = [
        'anmeldung'                    => 'Anmeldung',
        'anmeldung_fehlgeschlagen'     => 'Anmeldung fehlgeschlagen',
        'abmeldung'                    => 'Abmeldung',
        'konto_gesperrt'               => 'Konto gesperrt',
        'passwort_geaendert'           => 'Passwort geändert',
        'passwort_gesetzt'             => 'Passwort festgelegt',
        'passwortlink_gesendet'        => 'Link zum Passwort gesendet',
        'passwort_mail_fehlgeschlagen' => 'Passwort-Mail fehlgeschlagen',
        'benutzer_angelegt'            => 'Benutzer angelegt',
        'einladung_gesendet'           => 'Einladung gesendet',
        'benutzer_geloescht'           => 'Benutzer gelöscht',
        'ressource_angelegt'           => 'Ressource angelegt',
        'ressource_geaendert'          => 'Ressource geändert',
        'ressource_geloescht'          => 'Ressource gelöscht',
        'einstellungen_geaendert'      => 'Einstellungen geändert',
        'testmail'                     => 'Test-Mail',
        'divera_test'                  => 'Divera-Verbindungstest',
        'termin_divera_geloescht'      => 'Buchung gelöscht (Divera-Termin entfallen)',
        'divera_loeschung_gestoppt'    => 'Automatische Löschung gestoppt (Divera)',
        'termin_angelegt'              => 'Buchung angelegt (Admin)',
        'termin_geaendert'             => 'Buchung geändert (Admin)',
        'termin_ueberschrieben'        => 'Buchung überschrieben (Admin)',
        'termin_geloescht'             => 'Buchung gelöscht (Admin)',
        'buchung_angelegt'             => 'Buchung durch Buchende',
        'buchung_geaendert'            => 'Buchung geändert (Buchende)',
        'buchung_geloescht'            => 'Buchung gelöscht (Buchende)',
        'import'                       => 'CSV-Import',
        'embed_schluessel_erneuert'    => 'Embed-Schlüssel erneuert',
        'wartung'                      => 'Wartungslauf',
        'wartung_fehlgeschlagen'       => 'Wartungslauf fehlgeschlagen',
        'datenbank_aktualisiert'       => 'Datenbank aktualisiert',
        'protokoll_exportiert'         => 'Protokoll exportiert',
    ];

    public const PER_PAGE = 50;
    /** Obergrenze für eine CSV-Datei (schützt Speicher und Laufzeit des Hosters). */
    public const EXPORT_MAX = 20000;

    /**
     * @param array<string,mixed>|null $actor angemeldeter Admin; ohne Angabe der aktuelle. Fehler beim Speichern werden nur im
     *                                        Server-Protokoll vermerkt und verändern den Ablauf der Aktion nicht.
     */
    public static function log(string $action, string $details = '', ?array $actor = null): void
    {
        try {
            $actor ??= Auth::peek();
            $who = (string)($actor['display_name'] ?? $actor['actor'] ?? '(System)');
            Db::run(
                'INSERT INTO audit_log (created_at, user_id, actor, action, details) VALUES (?, ?, ?, ?, ?)',
                [Time::nowUtc(), $actor['id'] ?? null, mb_substr($who, 0, 190), mb_substr($action, 0, 50), mb_substr($details, 0, 2000)]
            );
        } catch (\Throwable $e) {
            error_log('Protokoll: Eintrag „' . $action . '“ konnte nicht gespeichert werden: ' . $e->getMessage());
        }
    }

    /** Akteur für Aktionen ohne Konto. */
    public static function system(): array
    {
        return ['id' => null, 'actor' => '(System)'];
    }

    /** Akteur für Buchende (Name aus der Buchung, ohne Konto). */
    public static function booker(string $name): array
    {
        $name = trim($name) !== '' ? trim($name) : 'unbekannt';
        return ['id' => null, 'actor' => mb_substr($name, 0, 170) . ' (Buchende/r)'];
    }

    /**
     * „Feld: alt → neu“ für alle Felder, die sich unterscheiden. Felder in $secret zeigen nie ihren Inhalt.
     *
     * @param array<string,string> $old Bezeichnung => Wert
     * @param array<string,string> $new Bezeichnung => Wert
     * @param list<string> $secret Bezeichnungen, deren Werte nicht protokolliert werden
     */
    public static function diff(array $old, array $new, array $secret = []): string
    {
        $parts = [];
        foreach ($new as $label => $value) {
            $before = (string)($old[$label] ?? '');
            $value = (string)$value;
            if ($before === $value) {
                continue;
            }
            $parts[] = in_array($label, $secret, true)
                ? $label . ': geändert'
                : $label . ': ' . self::short($before) . ' → ' . self::short($value);
        }
        return implode('; ', $parts);
    }

    private static function short(string $v): string
    {
        $v = trim((string)preg_replace('/\s*\R\s*/u', ', ', $v));
        if ($v === '') {
            return '(leer)';
        }
        return mb_strlen($v) > 80 ? mb_substr($v, 0, 79) . '…' : $v;
    }

    // ---- Auswertung --------------------------------------------------------------------------------------------

    /**
     * Filter aus den Abfrageparametern; ungültige Angaben werden verworfen.
     *
     * @param array<string,mixed> $get
     * @return array{von:string,bis:string,aktion:string,benutzer:string,q:string}
     */
    public static function filterFrom(array $get): array
    {
        $text = static fn(string $k, int $max): string => is_string($get[$k] ?? null) ? mb_substr(trim(Request::clean((string)$get[$k])), 0, $max) : '';
        $date = static function (string $k) use ($get): string {
            $v = is_string($get[$k] ?? null) ? trim((string)$get[$k]) : '';
            return Time::localToUtc($v) !== null ? $v : '';
        };
        $action = $text('aktion', 50);
        return [
            'von' => $date('von'), 'bis' => $date('bis'),
            'aktion' => isset(self::LABELS[$action]) ? $action : '',
            'benutzer' => $text('benutzer', 100), 'q' => $text('q', 100),
        ];
    }

    /** @return array{0:string,1:list<string>} Bedingung und Parameter */
    public static function where(array $f): array
    {
        $esc = static fn(string $s): string => '%' . strtr($s, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $where = [];
        $params = [];
        if ($f['von'] !== '') {
            $where[] = 'created_at >= ?';
            $params[] = (string)Time::localToUtc($f['von']);
        }
        if ($f['bis'] !== '') {
            $where[] = 'created_at < ?';
            $params[] = (string)Time::localToUtc(Time::addDays($f['bis'], 1));
        }
        if ($f['aktion'] !== '') {
            $where[] = 'action = ?';
            $params[] = $f['aktion'];
        }
        if ($f['benutzer'] !== '') {
            $where[] = "actor LIKE ? ESCAPE '!'";
            $params[] = $esc($f['benutzer']);
        }
        if ($f['q'] !== '') {
            $where[] = "details LIKE ? ESCAPE '!'";
            $params[] = $esc($f['q']);
        }
        return [$where === [] ? '1=1' : implode(' AND ', $where), $params];
    }

    /**
     * Zelle für CSV: Zellen, die ein Tabellenprogramm als Formel deuten würde, bekommen ein Hochkomma vorangestellt.
     */
    public static function csvCell(string $s): string
    {
        return $s !== '' && strpbrk($s[0], "=+-@\t\r\n") !== false ? "'" . $s : $s;
    }
}
