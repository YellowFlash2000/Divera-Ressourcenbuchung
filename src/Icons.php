<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/** Fester Satz einfacher Symbole (einfarbig, übernehmen die Textfarbe). */
final class Icons
{
    private const LABELS = [
        'lf'        => 'Löschfahrzeug',
        'mtw'       => 'Mannschaftsbus',
        'pkw'       => 'Pkw',
        'anhaenger' => 'Anhänger',
        'boot'      => 'Boot',
        'raum'      => 'Raum',
        'schulung'  => 'Schulungsraum',
        'halle'     => 'Halle',
        'buero'     => 'Büro',
        'sonstiges' => 'Sonstiges',
    ];

    private const PATHS = [
        'lf' => '<path d="M2 16V8.5a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1V16"/><path d="M14 10.5h4.2l2.8 3V16h-7"/>'
            . '<circle cx="6.5" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/><path d="M4.5 5h8"/>',
        'mtw' => '<path d="M2.5 16V9a1.5 1.5 0 0 1 1.5-1.5h10.5a2 2 0 0 1 1.6.8L21.5 12.5V16"/><path d="M2.5 12h19M8 7.5V12M13 7.5V12"/>'
            . '<circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
        'pkw' => '<path d="M3 15v-3l2-4.5a1.5 1.5 0 0 1 1.4-.9h11.2a1.5 1.5 0 0 1 1.4.9L21 12v3"/><path d="M3 15h18M5 12h14"/>'
            . '<circle cx="7" cy="16.5" r="1.8"/><circle cx="17" cy="16.5" r="1.8"/>',
        'anhaenger' => '<rect x="7" y="7" width="14" height="9" rx="1"/><path d="M7 13H2.5"/><circle cx="14" cy="17.5" r="1.8"/>',
        'boot' => '<path d="M3 15h18l-2.5 4h-13z"/><path d="M12 4v11M12 4l5 8h-5"/>',
        'raum' => '<path d="M5 21V4a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v17M3 21h18"/><circle cx="15" cy="12.5" r="0.8"/>',
        'schulung' => '<rect x="3" y="4" width="18" height="11" rx="1"/><path d="M12 15v5M8 20h8M7 8.5h6M7 11.5h9"/>',
        'halle' => '<path d="M3 21V9l9-5 9 5v12"/><path d="M8 21v-7h8v7M8 17.5h8"/>',
        'buero' => '<rect x="6" y="4" width="12" height="17" rx="1"/><path d="M9 4V3h6v1M9 10h6M9 14h6"/>',
        'sonstiges' => '<path d="M3.5 7.5 12 3l8.5 4.5v9L12 21l-8.5-4.5z"/><path d="M3.5 7.5 12 12l8.5-4.5M12 12v9"/>',
    ];

    /** @return array<string,string> Schlüssel => Bezeichnung */
    public static function all(): array
    {
        return self::LABELS;
    }

    public static function exists(string $key): bool
    {
        return isset(self::LABELS[$key]);
    }

    public static function label(string $key): string
    {
        return self::LABELS[$key] ?? self::LABELS['sonstiges'];
    }

    public static function svg(string $key): string
    {
        $paths = self::PATHS[$key] ?? self::PATHS['sonstiges'];
        return '<svg class="icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" '
            . 'stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
            . $paths . '</svg>';
    }
}
