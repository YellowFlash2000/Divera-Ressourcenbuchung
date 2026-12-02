<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/** Einfache Zähler pro Zeitfenster, in der Datenbank gespeichert. */
final class RateLimiter
{
    private static function window(int $seconds): int
    {
        return intdiv(time(), $seconds) * $seconds;
    }

    public static function count(string $bucket, int $seconds): int
    {
        return (int)Db::value(
            'SELECT hits FROM rate_limits WHERE bucket = ? AND window_start = ?',
            [$bucket, self::window($seconds)]
        );
    }

    /** Zählt einen Treffer und liefert den neuen Stand. */
    public static function hit(string $bucket, int $seconds): int
    {
        $w = self::window($seconds);
        $update = 'UPDATE rate_limits SET hits = hits + 1 WHERE bucket = ? AND window_start = ?';
        if (Db::run($update, [$bucket, $w]) === 0) {
            try {
                Db::run('INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, ?, 1)', [$bucket, $w]);
            } catch (\PDOException) {
                Db::run($update, [$bucket, $w]);   // gleichzeitig angelegt
            }
        }
        return self::count($bucket, $seconds);
    }
}
