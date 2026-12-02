<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/** Kurze Hinweise, die nach einer Weiterleitung einmal angezeigt werden. */
final class Flash
{
    public static function add(string $type, string $text): void
    {
        Auth::start();
        $_SESSION['flash'][] = ['type' => $type, 'text' => $text];
    }

    /** @return list<array{type:string,text:string}> */
    public static function take(): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return [];
        }
        $flashes = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return is_array($flashes) ? $flashes : [];
    }
}
