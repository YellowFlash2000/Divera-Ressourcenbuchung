<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Controller;

use App\Audit;
use App\Auth;
use App\Crypto;
use App\Db;
use App\Divera\Client;
use App\Divera\Events;
use App\Flash;
use App\Mailer;
use App\RateLimiter;
use App\Time;
use App\Request;
use App\Settings;
use App\Validate;
use App\View;

defined('APP_ROOT') or exit;

final class SettingsPage
{
    /** Zahlenfelder: Schlüssel => [Minimum, Maximum, Bezeichnung, leer erlaubt (= unbegrenzt)] */
    private const INTS = [
        'list_weeks'             => [1, 100, 'Anzeigedauer der Liste (Wochen)', true],
        'list_max_entries'       => [1, 1000, 'Höchstzahl der Einträge in der Liste', true],
        'max_duration_days'      => [1, 60, 'Höchstdauer einer Buchung (Tage)'],
        'max_lead_months'        => [1, 24, 'Vorlauf für Buchungen (Monate)'],
        'booking_limit_mail'     => [1, 500, 'Buchungen je E-Mail-Adresse und Stunde'],
        'booking_limit_ip'       => [1, 1000, 'Buchungen je Anschluss (IP-Adresse) und Stunde'],
        'link_ttl_minutes'       => [5, 240, 'Gültigkeit der Zugangslinks (Minuten)'],
        'session_minutes'        => [15, 1440, 'Sitzungsdauer der Nutzer (Minuten)'],
        'retention_days'         => [0, 90, 'Buchungen löschen nach (Tage nach Ende)'],
        'audit_retention_months' => [0, 60, 'Protokoll aufbewahren (Monate, 0 = unbegrenzt)'],
        'divera_cache_minutes'   => [1, 60, 'Divera: Zwischenspeicher (Minuten)'],
    ];

    private const EDITABLE = [
        'unit_name', 'theme_default', 'embed_check', 'embed_hosts', 'mail_from_address', 'mail_from_name',
        'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'smtp_verify',
        'divera_enabled', 'divera_host', 'divera_show_all', 'divera_show_text', 'divera_on_delete',
    ];

    public static function form(): void
    {
        $user = Auth::requireAdmin();
        View::render('admin/settings', [
            'title'        => 'Einstellungen',
            'nav'          => 'settings',
            'values'       => Settings::all(),
            'errors'       => [],
            'ints'         => self::INTS,
            'currentEmail' => (string)$user['email'],
            'divera'       => Events::status(),
        ]);
    }

    public static function save(): void
    {
        $user = Auth::requireAdmin();

        $errors = [];
        $new = [];
        $raw = [];   // Eingaben für die erneute Anzeige bei Fehlern

        $raw['unit_name'] = Validate::collapse(Request::post('unit_name'));
        if ($raw['unit_name'] === '' || mb_strlen($raw['unit_name']) > 80) {
            $errors[] = 'Bitte einen Namen der Einheit mit höchstens 80 Zeichen eingeben.';
        }

        $raw['theme_default'] = Request::post('theme_default');
        if (!in_array($raw['theme_default'], ['auto', 'light', 'dark'], true)) {
            $errors[] = 'Bitte ein gültiges Farbschema wählen.';
        }

        foreach (self::INTS as $key => $def) {
            [$min, $max, $label] = $def;
            $optional = $def[3] ?? false;
            $raw[$key] = trim(Request::post($key));
            if ($optional && $raw[$key] === '') {
                $new[$key] = '';   // leer = unbegrenzt
            } elseif (!preg_match('/^\d{1,4}$/', $raw[$key]) || (int)$raw[$key] < $min || (int)$raw[$key] > $max) {
                $errors[] = $label . ': Bitte ' . ($optional ? 'das Feld leer lassen (unbegrenzt) oder ' : '') . 'eine Zahl von ' . $min . ' bis ' . $max . ' eingeben.';
            } else {
                $new[$key] = (string)(int)$raw[$key];
            }
        }

        $raw['embed_check'] = Request::post('embed_check') === '1' ? '1' : '0';
        $raw['embed_hosts'] = Request::post('embed_hosts');
        [$hosts, $hostError] = Validate::hosts($raw['embed_hosts']);
        if ($hostError !== null) {
            $errors[] = $hostError;
        } elseif ($raw['embed_check'] === '1' && $hosts === []) {
            $errors[] = 'Bei eingeschalteter Embed-Prüfung muss mindestens ein erlaubter Absender eingetragen sein.';
        } else {
            $new['embed_hosts'] = implode("\n", $hosts);
        }

        $raw['mail_from_address'] = trim(Request::post('mail_from_address'));
        if (!Validate::email($raw['mail_from_address'])) {
            $errors[] = 'Bitte eine gültige Absenderadresse eingeben (ohne sie lassen sich keine E-Mails verschicken).';
        }
        $raw['mail_from_name'] = Validate::collapse(Request::post('mail_from_name'));
        if (mb_strlen($raw['mail_from_name']) > 100) {
            $errors[] = 'Der Absendername darf höchstens 100 Zeichen lang sein.';
        }

        $raw['smtp_host'] = trim(Request::post('smtp_host'));
        if ($raw['smtp_host'] !== '') {
            [$raw['smtp_host'], $err] = Validate::dbHost($raw['smtp_host']);
            if ($err !== null) {
                $errors[] = 'SMTP-Server: Bitte nur einen Servernamen eingeben (z. B. smtp.beispiel.de).';
            }
        }
        $raw['smtp_encryption'] = Request::post('smtp_encryption');
        if (!in_array($raw['smtp_encryption'], ['starttls', 'ssl', 'none'], true)) {
            $errors[] = 'Bitte eine gültige Verschlüsselung wählen.';
            $raw['smtp_encryption'] = 'starttls';
        }
        $portRaw = trim(Request::post('smtp_port'));
        $defaultPort = ['ssl' => '465', 'none' => '25', 'starttls' => '587'][$raw['smtp_encryption']];
        if ($portRaw === '') {
            $raw['smtp_port'] = $defaultPort;
        } else {
            [$port, $err] = Validate::port($portRaw);
            $raw['smtp_port'] = (string)$port;
            if ($err !== null) {
                $errors[] = 'SMTP-Port: ' . $err;
            }
        }
        $raw['smtp_user'] = trim(Request::post('smtp_user'));
        if (mb_strlen($raw['smtp_user']) > 190 || preg_match('/[\r\n]/', $raw['smtp_user'])) {
            $errors[] = 'Der SMTP-Benutzername ist ungültig.';
        }
        $raw['smtp_verify'] = Request::post('smtp_verify') === '1' ? '1' : '0';

        // Das Passwort wird nie wieder angezeigt: leer = unverändert, Haken = entfernen.
        $before = Settings::all();
        $raw['smtp_password'] = $before['smtp_password'];
        $newPassword = Request::post('smtp_password');
        if (Request::post('smtp_password_clear') === '1') {
            $raw['smtp_password'] = '';
        } elseif ($newPassword !== '') {
            if (!Crypto::available()) {
                $errors[] = 'Das SMTP-Passwort kann nicht gespeichert werden: Die PHP-Erweiterung openssl fehlt.';
            } else {
                $raw['smtp_password'] = Crypto::encrypt($newPassword);
            }
        }

        // Divera-Termine: Der Zugangsschlüssel wird wie das SMTP-Passwort behandelt (leer = unverändert, Haken = entfernen).
        $raw['divera_enabled'] = Request::post('divera_enabled') === '1' ? '1' : '0';
        $raw['divera_show_all'] = Request::post('divera_show_all') === '1' ? '1' : '0';
        $raw['divera_show_text'] = Request::post('divera_show_text') === '1' ? '1' : '0';
        $raw['divera_on_delete'] = Request::post('divera_on_delete') === 'delete' ? 'delete' : 'keep';
        $raw['divera_host'] = strtolower(trim(Request::post('divera_host')));
        if ($raw['divera_host'] === '') {
            $raw['divera_host'] = 'app.divera247.com';
        }
        if (!Client::validHost($raw['divera_host'])) {
            $errors[] = 'Divera-Server: Erlaubt sind nur Adressen von divera247.com (z. B. app.divera247.com), ohne https:// und ohne Pfad.';
            $raw['divera_host'] = $before['divera_host'];
        }
        $raw['divera_key'] = $before['divera_key'];
        $newKey = trim(Request::post('divera_key'));
        if (Request::post('divera_key_clear') === '1') {
            $raw['divera_key'] = '';
        } elseif ($newKey !== '') {
            if (!preg_match('/^[A-Za-z0-9_-]{8,200}$/', $newKey)) {
                $errors[] = 'Der Divera-Zugangsschlüssel hat ein ungültiges Format (erlaubt sind Buchstaben, Ziffern, - und _).';
            } elseif (!Crypto::available()) {
                $errors[] = 'Der Divera-Zugangsschlüssel kann nicht gespeichert werden: Die PHP-Erweiterung openssl fehlt.';
            } else {
                $raw['divera_key'] = Crypto::encrypt($newKey, null, 'divera-key');
            }
        }
        if ($raw['divera_enabled'] === '1' && $raw['divera_key'] === '') {
            $errors[] = 'Für die Divera-Anbindung muss ein Zugangsschlüssel eingetragen sein.';
        }

        if ($errors) {
            View::render('admin/settings', [
                'title'  => 'Einstellungen',
                'nav'    => 'settings',
                'values' => $raw + Settings::all(),
                'errors' => $errors,
                'ints'   => self::INTS,
                'currentEmail' => (string)$user['email'],
                'divera' => Events::status(),
            ], 422);
            return;
        }

        foreach (['unit_name', 'theme_default', 'embed_check', 'mail_from_address', 'mail_from_name', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'smtp_password', 'smtp_verify', 'divera_enabled', 'divera_host', 'divera_key', 'divera_show_all', 'divera_show_text', 'divera_on_delete'] as $key) {
            $new[$key] = $raw[$key];
        }

        $labels = [
            'unit_name' => 'Name der Einheit', 'theme_default' => 'Darstellung', 'embed_check' => 'Embed-Prüfung', 'embed_hosts' => 'Erlaubte Absender',
            'mail_from_address' => 'Absenderadresse', 'mail_from_name' => 'Absendername', 'smtp_host' => 'SMTP-Server', 'smtp_port' => 'SMTP-Port',
            'smtp_encryption' => 'SMTP-Verschlüsselung', 'smtp_user' => 'SMTP-Benutzer', 'smtp_verify' => 'SMTP-Zertifikatsprüfung',
            'smtp_password' => 'SMTP-Passwort', 'divera_enabled' => 'Divera-Termine abrufen', 'divera_host' => 'Divera-Server',
            'divera_key' => 'Divera-Zugangsschlüssel', 'divera_show_all' => 'Divera-Termine in der Gesamtliste', 'divera_show_text' => 'Divera-Beschreibungstext anzeigen',
            'divera_on_delete' => 'Buchungen bei gelöschtem Divera-Termin',
        ];
        foreach (self::INTS as $key => $def) {
            $labels[$key] = preg_replace('/\s*\(.*\)$/u', '', $def[2]);
        }
        $old = [];
        $newVals = [];
        foreach ($new as $key => $value) {
            if ((in_array($key, self::EDITABLE, true) || isset(self::INTS[$key]) || $key === 'smtp_password' || $key === 'divera_key') && isset($labels[$key])) {
                $show = static function (string $v) use ($key): string {
                    if ($key === 'divera_on_delete') {
                        return $v === 'delete' ? 'automatisch löschen' : 'bestehen lassen';
                    }
                    return ($v === '' && !empty((self::INTS[$key] ?? [])[3])) ? 'unbegrenzt' : $v;
                };
                $old[$labels[$key]] = $show((string)$before[$key]);
                $newVals[$labels[$key]] = $show((string)$value);
            }
        }
        $changed = Audit::diff($old, $newVals, ['SMTP-Passwort', 'Divera-Zugangsschlüssel']);
        Settings::setMany($new);
        if ($new['divera_show_text'] === '0') {
            Db::run('UPDATE divera_events SET description = NULL');   // ohne die Option wird kein Text aufbewahrt
        }
        if ($new['divera_enabled'] === '1' && ($before['divera_enabled'] !== '1' || $before['divera_key'] !== $new['divera_key'] || $before['divera_host'] !== $new['divera_host'] || ($before['divera_show_text'] !== '1' && $new['divera_show_text'] === '1'))) {
            Settings::set('divera_last_fetch', '');   // nächster Abruf sofort nach dieser Antwort
        }
        if ($changed !== '') {
            Audit::log('einstellungen_geaendert', $changed);
        }
        Flash::add('ok', $changed !== '' ? 'Die Einstellungen wurden gespeichert.' : 'Es gab keine Änderungen.');
        redirect(url('/admin/einstellungen'));
    }

    /** Schickt eine Testnachricht mit den gespeicherten Einstellungen an die eigene Adresse des angemeldeten Admins. */
    public static function testMail(): void
    {
        $user = Auth::requireAdmin();

        $bucket = 'testmail:' . (int)$user['id'];
        if (RateLimiter::count($bucket, 3600) >= 10) {
            Flash::add('error', 'Es wurden schon zu viele Testnachrichten verschickt. Bitte später erneut versuchen.');
            redirect(url('/admin/einstellungen'));
        }
        RateLimiter::hit($bucket, 3600);

        [$ok, $info] = Mailer::send(
            (string)$user['email'],
            'Testnachricht der Ressourcenbuchung',
            'Dies ist eine Testnachricht der Ressourcenbuchung (' . Settings::get('unit_name') . ").\n\n"
            . "Wenn Sie diese Nachricht lesen, funktioniert der E-Mail-Versand.\n"
            . 'Gesendet am ' . Time::fmt(Time::nowUtc(), 'd.m.Y \u\m H:i') . " Uhr.\n"
        );
        Audit::log('testmail', ($ok ? 'erfolgreich' : 'fehlgeschlagen') . ' an ' . $user['email']);
        Flash::add($ok ? 'ok' : 'error', $ok
            ? 'Die Testnachricht wurde an ' . $user['email'] . ' geschickt. ' . $info . ' Bitte prüfen Sie, ob sie im Posteingang (und nicht im Spam-Ordner) ankommt.'
            : $info);
        redirect(url('/admin/einstellungen'));
    }

    /** Ruft Divera mit den gespeicherten Einstellungen ab, zeigt das Ergebnis und aktualisiert dabei den Zwischenspeicher. */
    public static function testDivera(): void
    {
        $user = Auth::requireAdmin();

        $bucket = 'diveratest:' . (int)$user['id'];
        if (RateLimiter::count($bucket, 3600) >= 20) {
            Flash::add('error', 'Es wurden schon zu viele Verbindungstests ausgeführt. Bitte später erneut versuchen.');
            redirect(url('/admin/einstellungen'));
        }
        RateLimiter::hit($bucket, 3600);

        if (!Events::enabled()) {
            Flash::add('error', 'Bitte zuerst die Divera-Anbindung einschalten, den Zugangsschlüssel eintragen und speichern.');
            redirect(url('/admin/einstellungen'));
        }
        $t0 = microtime(true);
        $res = Events::refresh();
        $ms = (int)round((microtime(true) - $t0) * 1000);
        if ($res['ok']) {
            $st = $res['stats'];
            $msg = 'Verbindung zu Divera erfolgreich (' . $ms . ' ms). ' . (int)$res['count'] . ' Termine übernommen';
            $extra = [];
            foreach (['deleted' => 'gelöscht', 'archived' => 'archiviert', 'invalid' => 'unbrauchbar'] as $k => $label) {
                if (!empty($st[$k])) {
                    $extra[] = (int)$st[$k] . ' ' . $label . ' übersprungen';
                }
            }
            if (!empty($st['hidden'])) {
                $extra[] = (int)$st['hidden'] . ' mit Kennzeichen „hidden“ (wird nicht ausgewertet)';
            }
            if (!empty($st['fullday'])) {
                $extra[] = (int)$st['fullday'] . ' ganztägig';
            }
            Flash::add('ok', $msg . ($extra ? ' (' . implode(', ', $extra) . ')' : '') . '. Bitte prüfen Sie die Divera-Termine in der Liste „Alle Einträge“.');
        } else {
            Flash::add('error', 'Verbindung zu Divera fehlgeschlagen: ' . $res['error']);
        }
        Audit::log('divera_test', $res['ok'] ? 'erfolgreich, ' . (int)$res['count'] . ' Termine' : 'fehlgeschlagen: ' . mb_substr($res['error'], 0, 150));
        redirect(url('/admin/einstellungen'));
    }
}
