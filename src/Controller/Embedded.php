<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Controller;

use App\Access;
use App\Booking\Repository;
use App\Config;
use App\Db;
use App\Divera\Events;
use App\Embed;
use App\Icons;
use App\RateLimiter;
use App\Security;
use App\Settings;
use App\Time;
use App\View;

defined('APP_ROOT') or exit;

/** Terminliste für das iframe (/liste?k=…): ohne Cookies und Sitzung. */
final class Embedded
{
    private const BAD_KEY_LIMIT = 10;
    private const BAD_KEY_WINDOW = 900;

    public static function list(): void
    {
        $key = is_string($_GET['k'] ?? null) ? (string)$_GET['k'] : '';
        $theme = is_string($_GET['theme'] ?? null) && in_array($_GET['theme'], ['dark', 'light'], true) ? (string)$_GET['theme'] : Settings::get('theme_default');
        $theme = in_array($theme, ['dark', 'light'], true) ? $theme : 'auto';

        $bucket = 'badkey:' . Security::ipHash();
        if (RateLimiter::count($bucket, self::BAD_KEY_WINDOW) >= self::BAD_KEY_LIMIT) {
            self::page('embed/message', ['theme' => $theme, 'message' => 'Zu viele ungültige Aufrufe. Bitte später erneut versuchen.'], 429, null);
            return;
        }
        if (!Embed::keyValid($key)) {
            RateLimiter::hit($bucket, self::BAD_KEY_WINDOW);
            self::page('embed/message', ['theme' => $theme, 'message' => 'Diese Adresse ist ungültig. Bitte die Adresse aus der Verwaltung (Seite „Links“) verwenden.'], 403, null);
            return;
        }

        $ancestors = Settings::bool('embed_check') ? Embed::frameAncestors() : null;
        $rejection = Embed::check();
        if ($rejection !== null) {
            Embed::log($rejection);
            self::page('embed/message', ['theme' => $theme, 'message' => $rejection['message'] . ' Die Verwaltung der Anwendung kann die erlaubten Absender anpassen oder die Prüfung ausschalten.'], 403, $ancestors);
            return;
        }

        // Ansicht: view=tile zeigt Kacheln, alles andere (auch fehlend oder ungültig) die Liste.
        $view = ($_GET['view'] ?? '') === 'tile' ? 'tile' : 'list';
        // Buchen nur mit buchen=1: Button am Seitenende, Link am Zweck von Divera-Terminen ohne Buchung, und der Zugangslink
        // erlaubt das Buchen. Ohne buchen=1 sind alle diese Links reine Ansichtslinks.
        $showBook = ($_GET['buchen'] ?? '') === '1';

        $now = Time::nowUtc();
        $limit = Settings::optInt('list_max_entries');   // null = alle
        $weeks = Settings::optInt('list_weeks');         // null = ohne Enddatum
        $before = $weeks !== null ? gmdate('Y-m-d H:i:s', time() + $weeks * 7 * 86400) : null;
        $withDivera = ($_GET['divera'] ?? '') === '1' && Events::enabled();

        // Parameter divera=1: zusätzlich Divera-Termine, zu denen es (noch) keine Ressourcenbuchung gibt.
        // Divera-Termine mit Buchung erscheinen nicht einzeln, die Buchung nennt den Divera-Termin.
        $items = Repository::upcoming($now, $before, $limit);
        if ($withDivera) {
            $items = Events::merge($items, Events::upcomingUnbooked($now, $before, $limit));
            if ($limit !== null) {
                $items = array_slice($items, 0, $limit);
            }
        }
        // „Weitere“: alles, was die Seite „Alle Einträge“ zusätzlich zeigt (jenseits von Höchstzahl oder Anzeigedauer)
        $total = Repository::countUpcoming($now, null) + ($withDivera ? Events::countUnbooked($now, null) : 0);

        $bookBefore = (new \DateTimeImmutable($now, new \DateTimeZone('UTC')))->modify('+' . Settings::int('max_lead_months') . ' months')->format('Y-m-d H:i:s');
        $bookLink = $showBook
            ? static fn(array $b): ?string => (string)$b['starts_at'] < $bookBefore ? Access::link('buchen', null, (int)$b['divera_id']) : null
            : null;

        self::page('embed/list', [
            'theme'    => $theme,
            'view'     => $view,
            'items'    => $items,
            'more'     => max(0, $total - count($items)),
            'now'      => $now,
            'showBook' => $showBook,
            'bookUrl'  => $showBook ? Access::link('buchen') : '',
            'bookLink' => $bookLink,
            'allUrl'   => Access::link($showBook ? 'alle' : 'ansicht'),
            'stand'    => Time::fmt($now, 'H:i'),
            'weeks'    => $weeks,
            'showText' => Settings::bool('divera_show_text'),
        ], 200, $ancestors);
    }

    private static function page(string $template, array $vars, int $status, ?string $ancestors): void
    {
        http_response_code($status);
        Security::sendEmbedHeaders($ancestors);
        header('Content-Type: text/html; charset=utf-8');
        $vars += ['unitName' => Settings::get('unit_name'), 'title' => 'Einträge'];
        $content = View::capture($template, $vars);
        echo View::capture('embed/layout', $vars + ['content' => $content]);
    }
}
