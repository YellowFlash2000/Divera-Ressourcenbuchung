<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var list<array<string,mixed>> $entries
 * @var array{von:string,bis:string,aktion:string,benutzer:string,q:string} $f
 * @var int $page
 * @var int $pages
 * @var int $total
 * @var int $months
 */
defined('APP_ROOT') or exit;

$labels = \App\Audit::LABELS;
$active = array_filter($f, static fn(string $v): bool => $v !== '');
$pageUrl = static fn(int $p): string => url('/admin/protokoll', $active + ($p > 1 ? ['seite' => $p] : []));
?>
<div class="page-head">
  <h1>Protokoll</h1>
  <div class="form-actions">
    <a class="btn" href="<?= h(url('/admin/protokoll/export', $active)) ?>">Als CSV-Datei laden</a>
  </div>
</div>
<p class="hint">
  Hier stehen Aktionen der Admins, der Buchenden und der Anwendung selbst (zum Beispiel der tägliche Wartungslauf). Passwörter und Links werden nie aufgezeichnet.
  <?= $months > 0 ? 'Einträge werden nach ' . (int)$months . ' Monaten automatisch gelöscht.' : 'Die Aufbewahrung ist unbegrenzt eingestellt: Einträge werden nicht automatisch gelöscht.' ?>
</p>

<form method="get" action="<?= h(url('/admin/protokoll')) ?>" class="filter card">
<?php if (!\App\Config::get('pretty_urls', true)): ?>
  <input type="hidden" name="r" value="/admin/protokoll">
<?php endif; ?>
  <div class="field">
    <label for="von">Von (Datum)</label>
    <input id="von" name="von" type="date" value="<?= h($f['von']) ?>">
  </div>
  <div class="field">
    <label for="bis">Bis (Datum)</label>
    <input id="bis" name="bis" type="date" value="<?= h($f['bis']) ?>">
  </div>
  <div class="field">
    <label for="aktion">Aktion</label>
    <select id="aktion" name="aktion">
      <option value="">alle</option>
<?php foreach ($labels as $key => $label): ?>
      <option value="<?= h($key) ?>"<?= $f['aktion'] === $key ? ' selected' : '' ?>><?= h($label) ?></option>
<?php endforeach; ?>
    </select>
  </div>
  <div class="field">
    <label for="benutzer">Benutzer</label>
    <input id="benutzer" name="benutzer" type="search" value="<?= h($f['benutzer']) ?>" maxlength="100">
  </div>
  <div class="field">
    <label for="q">Suche in den Einzelheiten</label>
    <input id="q" name="q" type="search" value="<?= h($f['q']) ?>" maxlength="100">
  </div>
  <button class="btn" type="submit">Anzeigen</button>
<?php if ($active): ?>
  <a class="btn" href="<?= h(url('/admin/protokoll')) ?>">Filter zurücksetzen</a>
<?php endif; ?>
</form>

<?php if (!$entries): ?>
<section class="card"><p><?= $active ? 'Keine Einträge zu diesem Filter.' : 'Noch keine Einträge.' ?></p></section>
<?php else: ?>
<div class="table-wrap">
  <table>
    <caption class="visually-hidden">Protokoll, neueste Einträge zuerst</caption>
    <thead><tr><th scope="col">Zeit</th><th scope="col">Benutzer</th><th scope="col">Aktion</th><th scope="col">Einzelheiten</th></tr></thead>
    <tbody>
<?php foreach ($entries as $e): ?>
      <tr>
        <td><?= h(\App\Time::fmt($e['created_at'], 'd.m.Y H:i:s')) ?></td>
        <td><?= h($e['actor']) ?></td>
        <td><?= h($labels[$e['action']] ?? $e['action']) ?></td>
        <td class="wrap"><?= h($e['details'] ?? '') ?></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table>
</div>
<nav class="pager" aria-label="Seiten">
<?php if ($page > 1): ?><a class="btn" href="<?= h($pageUrl($page - 1)) ?>">Neuere</a><?php endif; ?>
  <span>Seite <?= (int)$page ?> von <?= (int)$pages ?> (<?= (int)$total ?> Einträge)</span>
<?php if ($page < $pages): ?><a class="btn" href="<?= h($pageUrl($page + 1)) ?>">Ältere</a><?php endif; ?>
</nav>
<?php endif; ?>
