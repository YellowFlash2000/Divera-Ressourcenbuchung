<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var list<array<string,mixed>> $rows
 * @var string $q
 * @var bool $past
 * @var string $divera
 * @var bool $diveraFilter
 * @var int $page
 * @var int $pages
 * @var int $total
 * @var string $now
 */
defined('APP_ROOT') or exit;

use App\Booking\Planner;

$pageUrl = static fn(int $p): string => url('/admin/buchungen', array_filter(['q' => $q !== '' ? $q : null, 'alt' => $past ? '1' : null, 'divera' => $divera !== '' ? $divera : null, 'seite' => $p > 1 ? $p : null], static fn($x) => $x !== null));
?>
<div class="page-head">
  <h1>Buchungen</h1>
  <div class="form-actions">
    <a class="btn btn-primary" href="<?= h(url('/admin/buchungen/neu')) ?>">Buchung anlegen</a>
    <a class="btn" href="<?= h(url('/admin/import')) ?>">CSV-Import</a>
  </div>
</div>

<form method="get" action="<?= h(url('/admin/buchungen')) ?>" class="filter card">
<?php if (!\App\Config::get('pretty_urls', true)): ?>
  <input type="hidden" name="r" value="/admin/buchungen">
<?php endif; ?>
  <div class="field">
    <label for="q">Suche (Zweck, Name, E-Mail)</label>
    <input id="q" name="q" type="search" value="<?= h($q) ?>" maxlength="100">
  </div>
<?php if ($diveraFilter): ?>
  <div class="field">
    <label for="divera">Divera</label>
    <select id="divera" name="divera">
      <option value=""<?= $divera === '' ? ' selected' : '' ?>>alle Buchungen</option>
      <option value="1"<?= $divera === '1' ? ' selected' : '' ?>>nur zu Divera-Terminen</option>
      <option value="0"<?= $divera === '0' ? ' selected' : '' ?>>nur ohne Divera-Termin</option>
    </select>
  </div>
<?php endif; ?>
  <label class="check"><input type="checkbox" name="alt" value="1"<?= $past ? ' checked' : '' ?>> auch beendete Buchungen</label>
  <button class="btn" type="submit">Anzeigen</button>
</form>

<?php if ($rows === []): ?>
<p class="muted">Keine Buchungen gefunden.</p>
<?php else: ?>
<div class="table-wrap">
<table>
  <thead><tr><th>Ressourcen</th><th>Zeit</th><th>Zweck</th><th class="hide-sm">Gebucht von</th><th><span class="visually-hidden">Aktionen</span></th></tr></thead>
  <tbody>
<?php foreach ($rows as $b): $ended = $b['ends_at'] <= $now; ?>
    <tr class="<?= $ended ? 'row-inactive' : '' ?>">
      <td><?php foreach ($b['resources'] as $r): ?><span class="chip chip-big"><?= icon((string)$r['icon']) ?> <?= h($r['name']) ?></span> <?php endforeach; ?><?php if (($b['divera_title'] ?? '') !== ''): ?><span class="badge badge-divera" title="Zu Divera-Termin: <?= h($b['divera_title']) ?>">Divera</span><?php endif; ?></td>
      <td><?= h(Planner::describe((string)$b['starts_at'], (string)$b['ends_at'], (int)$b['all_day'] === 1, true)) ?><?= $ended ? ' <span class="badge">beendet</span>' : ($b['starts_at'] <= $now ? ' <span class="badge badge-warn">läuft</span>' : '') ?></td>
      <td class="muted-cell"><?= h($b['purpose']) ?><?= (int)$b['series_count'] > 1 ? ' <span class="small">(Serie, ' . (int)$b['series_count'] . ' Buchungen)</span>' : '' ?><?php if (($b['divera_title'] ?? '') !== ''): ?>
        <div class="small">zu Divera-Termin: <?= h($b['divera_title']) ?><?= (int)$b['divera_present'] === 0 ? ' – Divera-Termin nicht mehr vorhanden (oder vergangen)' : '' ?></div>
<?php endif; ?></td>
      <td class="hide-sm"><?php if (!empty($b['contact_name']) || !empty($b['contact_email'])): ?><?= h($b['contact_name']) ?><br><span class="muted small"><?= h($b['contact_email']) ?></span><?php else: ?><span class="muted">Verwaltung</span><?php endif; ?></td>
      <td class="actions"><a class="btn btn-small" href="<?= h(url('/admin/buchungen/' . (int)$b['id'])) ?>">Bearbeiten</a></td>
    </tr>
<?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
<?php if ($pages > 1): ?>
<nav class="pager" aria-label="Seiten">
<?php if ($page > 1): ?><a class="btn" href="<?= h($pageUrl($page - 1)) ?>">Zurück</a><?php endif; ?>
  <span>Seite <?= (int)$page ?> von <?= (int)$pages ?> (<?= (int)$total ?> Buchungen)</span>
<?php if ($page < $pages): ?><a class="btn" href="<?= h($pageUrl($page + 1)) ?>">Weiter</a><?php endif; ?>
</nav>
<?php endif; ?>
