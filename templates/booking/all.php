<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var list<array<string,mixed>> $items
 * @var list<array<string,mixed>> $resources
 * @var ?int $filter
 * @var int $page
 * @var int $pages
 * @var int $total
 * @var string $now
 * @var bool $diveraAvailable
 * @var bool $showDivera
 * @var bool $showText
 * @var bool $canBook     der Zugangslink erlaubt das Buchen
 * @var string $bookBefore  Einträge ab diesem Zeitpunkt (UTC) sind nicht mehr buchbar
 */
defined('APP_ROOT') or exit;


$pageUrl = static fn(int $p): string => url('/alle', array_filter(['res' => $filter, 'divera' => $diveraAvailable ? ($showDivera ? '1' : '0') : null, 'seite' => $p > 1 ? $p : null], static fn($x) => $x !== null));
?>
<div class="page-head">
  <h1>Alle Einträge</h1>
<?php if ($canBook): ?>
  <a class="btn btn-primary" href="<?= h(url('/buchen')) ?>">Ressource buchen</a>
<?php endif; ?>
</div>
<form method="get" action="<?= h(url('/alle')) ?>" class="filter card">
<?php if (!\App\Config::get('pretty_urls', true)): ?>
  <input type="hidden" name="r" value="/alle">
<?php endif; ?>
  <div class="field">
    <label for="fr">Ressource</label>
    <select id="fr" name="res">
      <option value="">alle Ressourcen</option>
<?php foreach ($resources as $r): ?>
      <option value="<?= (int)$r['id'] ?>"<?= $filter === (int)$r['id'] ? ' selected' : '' ?>><?= h($r['name']) ?></option>
<?php endforeach; ?>
    </select>
  </div>
<?php if ($diveraAvailable): ?>
  <input type="hidden" name="filter" value="1">
  <div class="field">
    <label class="check"><input type="checkbox" name="divera" value="1"<?= $showDivera ? ' checked' : '' ?>> Divera-Termine ohne Ressourcenbuchung anzeigen</label>
  </div>
<?php endif; ?>
  <button class="btn" type="submit">Anzeigen</button>
</form>
<?php if ($items === []): ?>
<p class="muted">Keine Einträge.</p>
<?php else: ?>
<?php
// Nur Divera-Termine ohne Ressourcenbuchung führen zum Buchen; Buchungen und Divera-Termine mit Buchung nicht.
$bookLink = $canBook ? static fn(array $b): ?string => (string)$b['starts_at'] < $bookBefore ? url('/buchen', ['divera' => (int)$b['divera_id']]) : null : null;
$newTab = false;
include APP_ROOT . '/templates/partials/event-list.php';
?>
<?php endif; ?>
<?php if ($pages > 1): ?>
<nav class="pager" aria-label="Seiten">
<?php if ($page > 1): ?><a class="btn" href="<?= h($pageUrl($page - 1)) ?>">Zurück</a><?php endif; ?>
  <span>Seite <?= (int)$page ?> von <?= (int)$pages ?> (<?= (int)$total ?> Einträge)</span>
<?php if ($page < $pages): ?><a class="btn" href="<?= h($pageUrl($page + 1)) ?>">Weiter</a><?php endif; ?>
</nav>
<?php endif; ?>
