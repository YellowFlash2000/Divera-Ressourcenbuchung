<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Setup;

defined('APP_ROOT') or exit;

/** Erzeugt und schreibt storage/config.php. */
final class ConfigFile
{
    /** Nur für automatische Tests: anderer Ordner statt storage/. */
    public static ?string $dirOverride = null;

    private static function dir(): string
    {
        return self::$dirOverride ?? APP_ROOT . '/storage';
    }

    public static function path(): string
    {
        return self::dir() . '/config.php';
    }

    public static function dirWritable(): bool
    {
        return is_dir(self::dir()) && is_writable(self::dir());
    }

    /** Inhalt der Konfigurationsdatei (PHP-Code, der das Array zurückgibt). */
    public static function render(array $config): string
    {
        return "<?php\n"
            . "/**\n * Konfiguration der Ressourcenbuchung (vom Einrichtungsdialog erzeugt).\n"
            . " * Diese Datei enthält Zugangsdaten und darf nie weitergegeben werden.\n"
            . " * Weitere Möglichkeiten (z. B. client_ip_header) beschreibt install/config.sample.php.\n */\n"
            . "defined('APP_ROOT') or exit;\n\n"
            . 'return ' . self::export($config, 0) . ";\n";
    }

    /** Schreibt die Datei in einem Zug (erst temporär, dann umbenennen). */
    public static function write(array $config): bool
    {
        if (!self::dirWritable()) {
            return false;
        }
        $target = self::path();
        $tmp = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, self::render($config), LOCK_EX) === false) {
            @unlink($tmp);
            return false;
        }
        @chmod($tmp, 0640);
        if (!@rename($tmp, $target)) {
            @unlink($tmp);
            return false;
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($target, true);
        }
        return true;
    }

    private static function export(mixed $value, int $depth): string
    {
        if (is_array($value)) {
            $pad = str_repeat('    ', $depth + 1);
            $lines = [];
            foreach ($value as $k => $v) {
                $lines[] = $pad . var_export($k, true) . ' => ' . self::export($v, $depth + 1) . ',';
            }
            return "[\n" . implode("\n", $lines) . "\n" . str_repeat('    ', $depth) . ']';
        }
        return var_export($value, true);
    }
}
