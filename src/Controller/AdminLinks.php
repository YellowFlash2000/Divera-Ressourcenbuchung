<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Controller;

use App\Audit;
use App\Auth;
use App\Db;
use App\Divera\Events;
use App\Embed;
use App\Flash;
use App\Settings;
use App\View;

defined('APP_ROOT') or exit;

/** Seite „Links“: iframe-Adresse mit Embed-Schlüssel, Erneuern des Schlüssels, abgelehnte Aufrufe. */
final class AdminLinks
{
    public static function index(): void
    {
        $key = Settings::get('embed_key');
        View::render('admin/links', [
            'title' => 'Links', 'nav' => 'links', 'key' => $key,
            // je Variante: Adressen für alle Kombinationen aus Ansicht, Buchen und Divera-Terminen ohne Buchung
            'urls' => [
                'Standard (Farbschema aus den Einstellungen)' => self::variants($key, null),
                'Dunkel (für dunkle Panels)' => self::variants($key, 'dark'),
                'Hell (für helle Panels)' => self::variants($key, 'light'),
            ],
            'diveraReady' => Events::enabled(),
            'check' => Settings::bool('embed_check'),
            'hosts' => Embed::hosts(),
            'log' => Db::all('SELECT created_at, reason, referer_host, fetch_dest, user_agent FROM embed_log ORDER BY id DESC LIMIT 30'),
        ]);
    }

    /**
     * Alle Kombinationen aus Ansicht (v: l = Liste, t = Kacheln), Buchen (b) und Divera-Termine ohne Buchung (d).
     * Ansicht und Buchen stehen immer ausdrücklich in der Adresse, damit sie auch bei geänderten Standardwerten gleich bleibt.
     *
     * @return array<string,string> Schlüssel "b1d0vl" = Buchen möglich, ohne Divera-Termine, Listenansicht usw.
     */
    private static function variants(string $key, ?string $theme): array
    {
        $out = [];
        foreach (['l' => 'list', 't' => 'tile'] as $vk => $view) {
            foreach ([1, 0] as $book) {
                foreach ([0, 1] as $divera) {
                    $q = ['k' => $key];
                    if ($theme !== null) {
                        $q['theme'] = $theme;
                    }
                    $q['view'] = $view;
                    $q['buchen'] = (string)$book;
                    if ($divera === 1) {
                        $q['divera'] = '1';
                    }
                    $out['b' . $book . 'd' . $divera . 'v' . $vk] = absUrl('/liste', $q);
                }
            }
        }
        return $out;
    }

    public static function renew(): void
    {
        Embed::renewKey();
        Audit::log('embed_schluessel_erneuert', 'Der alte Schlüssel der iframe-Adresse ist ungültig.');
        Flash::add('ok', 'Neuer Schlüssel erzeugt. Die alte Adresse funktioniert nicht mehr – bitte die neue Adresse in Divera eintragen.');
        redirect(url('/admin/links'));
    }
}
