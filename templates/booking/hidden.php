<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * Alle Formularwerte als versteckte Felder (für Vorschau- und Bestätigungsseiten).
 *
 * @var array<string,mixed> $v
 */
defined('APP_ROOT') or exit;
foreach (['purpose', 'name', 'email', 'start_date', 'start_time', 'end_date', 'end_time', 'all_day', 'rec_type', 'rec_interval', 'rec_nth', 'rec_weekday', 'rec_end', 'rec_until', 'rec_count', 'divera_event'] as $k): ?>
<input type="hidden" name="<?= h($k) ?>" value="<?= h($v[$k] ?? '') ?>">
<?php endforeach;
foreach ((array)$v['rec_weekdays'] as $w): ?>
<input type="hidden" name="rec_weekdays[]" value="<?= (int)$w ?>">
<?php endforeach;
foreach ((array)$v['resources'] as $r): ?>
<input type="hidden" name="resources[]" value="<?= (int)$r ?>">
<?php endforeach; ?>
