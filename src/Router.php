<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

final class Router
{
    /**
     * Mindestrolle je Route. Sie steht zentral in der Routentabelle (src/Routes.php) und wird hier vor dem Aufruf der Seite
     * geprüft; eine Seite ohne Angabe verlangt einen angemeldeten Admin (sicherer Standard).
     *  - public: ohne Anmeldung erreichbar (Terminliste, Zugangslinks, Anmeldung, Passwort-Seiten)
     *  - access: gültige Nutzer-Sitzung nach einem Zugangslink (Gesamtliste, auch ohne Buchen)
     *  - book:   wie access, aber der Link muss das Buchen erlauben (Buchungsformular und zugehörige Aufrufe)
     *  - token:  Bearbeitungslink; die Seite prüft den Token der Adresse
     *  - admin:  angemeldeter Admin (alle Admins sind gleichberechtigt)
     */
    public const ROLES = ['public', 'access', 'book', 'token', 'admin'];

    /**
     * CSRF-Prüfung für POST-Routen. Sie läuft zentral hier, nie in den Controllern, damit keine Route sie vergessen kann.
     * Die Art ergibt sich aus der Rolle:
     *  - admin:  Token aus der Sitzung der Verwaltung (Rollen admin und public, auch Anmeldung und Passwort-Seiten)
     *  - access: Token aus der Sitzung der Nutzer (nach einem Zugangslink; verlangt eine gültige Nutzer-Sitzung; gilt auch für die Rolle book)
     *  - token:  Token wird aus dem Link-Token der Route abgeleitet (Seiten ohne Sitzung, Bearbeitungslink)
     */
    public const CSRF_MODES = ['admin', 'access', 'token'];

    /** @var list<array{0:string,1:string,2:callable,3:string,4:string}> Methode, Muster, Seite, Rolle, Muster-Text */
    private array $routes = [];

    public function get(string $pattern, callable $handler, string $role = 'admin'): void
    {
        $this->add('GET', $pattern, $handler, $role);
    }

    public function post(string $pattern, callable $handler, string $role = 'admin'): void
    {
        $this->add('POST', $pattern, $handler, $role);
    }

    /** Platzhalter {name} stehen für ganze Zahlen, {token} für einen Token aus Buchstaben, Ziffern, - und _. */
    public function add(string $method, string $pattern, callable $handler, string $role = 'admin'): void
    {
        if (!in_array($role, self::ROLES, true)) {
            throw new \InvalidArgumentException('Unbekannte Rolle: ' . $role);
        }
        $regex = '#^' . preg_replace(
            ['#\{token\}#', '#\{(\w+)\}#'],
            ['(?P<token>[A-Za-z0-9_-]{16,128})', '(?P<$1>\d{1,9})'],
            $pattern
        ) . '$#';
        $this->routes[] = [$method, $regex, $handler, $role, $pattern];
    }

    /** CSRF-Art einer Rolle. */
    public static function csrfModeFor(string $role): string
    {
        return $role === 'access' || $role === 'book' ? 'access' : ($role === 'token' ? 'token' : 'admin');
    }

    public function dispatch(): void
    {
        $method = Request::method();
        $path = Request::path();
        $pathMatched = false;

        foreach ($this->routes as [$routeMethod, $regex, $handler, $role]) {
            if (!preg_match($regex, $path, $m)) {
                continue;
            }
            if ($routeMethod !== $method) {
                $pathMatched = true;
                continue;
            }
            $params = [];
            foreach (array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY) as $name => $value) {
                $params[$name] = $name === 'token' ? $value : (int)$value;
            }
            // Zuerst die Rolle (nicht angemeldet: Weiterleitung zur Anmeldung), dann bei POST die CSRF-Prüfung.
            if ($role === 'admin') {
                Auth::requireAdmin();
            } elseif ($role === 'access') {
                Access::require();
            } elseif ($role === 'book') {
                Access::requireBooking();
            }
            if ($method === 'POST') {
                self::verifyCsrf(self::csrfModeFor($role), $params);
            }
            $handler(...$params);
            return;
        }

        if ($pathMatched) {
            header('Allow: GET, POST');
            View::error(405, 'Nicht erlaubt', 'Diese Anfrage ist hier nicht möglich.');
            return;
        }
        View::error(404, 'Seite nicht gefunden', 'Diese Seite gibt es nicht.');
    }

    /** @param array<string,int|string> $params */
    public static function verifyCsrf(string $mode, array $params): void
    {
        if ($mode === 'access') {
            Access::require();   // bei der Rolle book hat der Router die Freigabe schon vor dem Aufruf geprüft
        } elseif ($mode === 'token') {
            Auth::deriveCsrfFrom((string)($params['token'] ?? ''));
        }
        Auth::verifyCsrf();
    }
}
