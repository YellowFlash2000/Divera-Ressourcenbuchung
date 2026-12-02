<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/**
 * Tägliche Bereinigung ohne Cronjob. Läuft beim ersten Seitenaufruf eines Tages nach dem Senden der Antwort.
 * Ein atomares UPDATE sorgt dafür, dass nur ein Aufruf pro Tag die Bereinigung übernimmt.
 */
final class Maintenance
{
    /** Nach dem Senden der Antwort ausführen (auch nach exit). Im Aufruf von index.php registrieren. */
    public static function register(): void
    {
        register_shutdown_function(static function (): void {
            if (PHP_SAPI === 'cli') {
                return;
            }
            ignore_user_abort(true);
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } else {
                while (ob_get_level() > 0) {
                    @ob_end_flush();
                }
                flush();
            }
            try {
                self::runIfDue();
            } catch (\Throwable $e) {
                error_log('Bereinigung fehlgeschlagen: ' . $e->getMessage());
                Audit::log('wartung_fehlgeschlagen', mb_substr($e->getMessage(), 0, 300), Audit::system());
            }
            try {
                Divera\Events::refreshIfDue();
            } catch (\Throwable $e) {
                error_log('Divera-Abruf fehlgeschlagen: ' . $e->getMessage());
            }
        });
    }

    /** @return ?array<string,int> gelöschte Einträge je Bereich oder null, wenn heute nichts zu tun ist */
    public static function runIfDue(?int $now = null): ?array
    {
        $now ??= time();
        $today = Time::toLocal(gmdate('Y-m-d H:i:s', $now))?->format('Y-m-d') ?? gmdate('Y-m-d', $now);
        if (Settings::get('last_cleanup') === $today) {
            return null;
        }
        if (Db::value('SELECT 1 FROM settings WHERE skey = ?', ['last_cleanup']) === null) {
            try {
                Db::run('INSERT INTO settings (skey, svalue) VALUES (?, ?)', ['last_cleanup', '']);
            } catch (\PDOException) {
                // gleichzeitig angelegt
            }
        }
        // Atomar: nur ein Aufruf bekommt die Zeile geändert.
        if (Db::run('UPDATE settings SET svalue = ? WHERE skey = ? AND svalue <> ?', [$today, 'last_cleanup', $today]) !== 1) {
            Settings::flush();
            return null;
        }
        Settings::flush();
        $done = self::run($now);
        Audit::log('wartung', self::summary($done), Audit::system());
        return $done;
    }

    /** @param array<string,int> $done */
    public static function summary(array $done): string
    {
        $names = [
            'termine' => 'Buchungen', 'serien' => 'Serien', 'limits' => 'Zähler gegen Missbrauch', 'protokoll' => 'Protokolleinträge',
            'embed' => 'Einbettungs-Prüfeinträge', 'links' => 'abgelaufene Passwort-Links', 'divera' => 'Divera-Zwischenspeicher',
        ];
        $parts = [];
        foreach ($names as $key => $label) {
            $parts[] = $label . ': ' . (int)($done[$key] ?? 0);
        }
        return 'Gelöscht – ' . implode(', ', $parts);
    }

    /** @return array<string,int> */
    public static function run(?int $now = null): array
    {
        $now ??= time();
        $utc = static fn(int $ts): string => gmdate('Y-m-d H:i:s', $ts);
        $done = [];

        $bookingLimit = $utc($now - Settings::int('retention_days') * 86400);
        $ids = Db::all('SELECT id FROM bookings WHERE ends_at < ?', [$bookingLimit]);
        foreach (array_chunk(array_map(static fn(array $r): int => (int)$r['id'], $ids), 200) as $chunk) {
            $in = implode(',', $chunk);
            Db::run('DELETE FROM booking_resources WHERE booking_id IN (' . $in . ')');
            Db::run('DELETE FROM bookings WHERE id IN (' . $in . ')');
        }
        $done['termine'] = count($ids);
        $done['serien'] = Db::run('DELETE FROM booking_series WHERE NOT EXISTS (SELECT 1 FROM bookings b WHERE b.series_id = booking_series.id)');

        $done['limits'] = Db::run('DELETE FROM rate_limits WHERE window_start < ?', [$now - 86400]);
        // 0 Monate = unbegrenzt aufbewahren.
        $months = Settings::int('audit_retention_months');
        $done['protokoll'] = $months > 0 ? Db::run('DELETE FROM audit_log WHERE created_at < ?', [$utc($now - $months * 30 * 86400)]) : 0;
        $done['embed'] = Db::run('DELETE FROM embed_log WHERE created_at < ?', [$utc($now - 30 * 86400)]);
        $done['links'] = Db::run('DELETE FROM password_resets WHERE expires_at < ?', [$utc($now)]);
        $done['divera'] = Divera\Events::cleanup($now, Settings::int('retention_days'));
        return $done;
    }
}
