<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

final class View
{
    /** Seite aus templates/<name>.php im Layout ausgeben. */
    public static function render(string $template, array $vars = [], int $status = 200): void
    {
        http_response_code($status);
        Security::sendHeaders();
        header('Content-Type: text/html; charset=utf-8');

        try {
            $unit = Settings::get('unit_name');
        } catch (\Throwable) {
            $unit = 'Ressourcenbuchung';
        }

        $vars += ['title' => 'Ressourcenbuchung', 'nav' => ''];
        $content = self::capture($template, $vars);
        echo self::capture('layout', $vars + [
            'content'  => $content,
            'unitName' => $unit,
            'user'     => Auth::peek(),
            'flashes'  => Flash::take(),
        ]);
    }

    /** Seite für Nutzer (ohne Admin-Menü) im Rahmen templates/public/layout.php. */
    public static function page(string $template, array $vars = [], int $status = 200): void
    {
        http_response_code($status);
        Security::sendHeaders();
        header('Content-Type: text/html; charset=utf-8');
        try {
            $unit = Settings::get('unit_name');
        } catch (\Throwable) {
            $unit = 'Ressourcenbuchung';
        }
        $vars += ['title' => 'Ressourcenbuchung', 'publicNav' => '', 'flashes' => [], 'canNavigate' => false, 'canBook' => null];
        if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['access'])) {
            $vars['canNavigate'] = $vars['canNavigate'] || ($vars['publicNav'] !== '');
            $vars['canBook'] = $vars['canBook'] ?? !empty($_SESSION['book']);
            $vars['flashes'] = array_merge($vars['flashes'], Flash::take());
        }
        $content = self::capture($template, $vars);
        echo self::capture('public/layout', $vars + ['content' => $content, 'unitName' => $unit]);
    }

    public static function error(int $status, string $title, string $message): void
    {
        self::render('error', ['title' => $title, 'message' => $message], $status);
    }

    public static function capture(string $template, array $vars): string
    {
        $file = APP_ROOT . '/templates/' . $template . '.php';
        $render = static function (string $__file, array $__vars): string {
            extract($__vars, EXTR_SKIP);
            ob_start();
            try {
                require $__file;
            } catch (\Throwable $e) {
                ob_end_clean();
                throw $e;
            }
            return (string)ob_get_clean();
        };
        return $render($file, $vars);
    }
}
