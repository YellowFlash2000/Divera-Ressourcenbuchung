<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/** @var list<array<string,mixed>> $resources */
defined('APP_ROOT') or exit;

$groups = ['raum' => ['Räume', []], 'fahrzeug' => ['Fahrzeuge', []]];
foreach ($resources as $r) {
    $groups[$r['kind'] === 'raum' ? 'raum' : 'fahrzeug'][1][] = $r;
}
?>
<div class="page-head">
  <h1>Ressourcen</h1>
  <a class="btn btn-primary" href="<?= h(url('/admin/ressourcen/neu')) ?>">Ressource anlegen</a>
</div>

<?php if (!$resources): ?>
<section class="card">
  <p>Es sind noch keine Ressourcen angelegt. Legen Sie zuerst die Räume und Fahrzeuge an, die gebucht werden können.</p>
</section>
<?php endif; ?>

<?php foreach ($groups as [$heading, $rows]): ?>
<?php if (!$rows) { continue; } ?>
<h2 class="section-title"><?= h($heading) ?></h2>
<div class="table-wrap">
  <table>
    <thead>
      <tr><th>Name</th><th class="hide-sm">Kürzel</th><th class="hide-sm">Beschreibung</th><th class="hide-sm">Reihenfolge</th><th>Status</th><th class="hide-sm">Buchungen</th><th></th></tr>
    </thead>
    <tbody>
<?php foreach ($rows as $r): ?>
      <tr<?= (int)$r['active'] === 0 ? ' class="row-inactive"' : '' ?>>
        <td><span class="name-cell"><?= icon((string)$r['icon']) ?><span><?= h($r['name']) ?></span></span></td>
        <td class="hide-sm"><?= $r['short_code'] !== null && $r['short_code'] !== '' ? '<code>' . h($r['short_code']) . '</code>' : '<span class="muted">–</span>' ?></td>
        <td class="wrap hide-sm"><?= $r['description'] !== null && $r['description'] !== '' ? h($r['description']) : '<span class="muted">–</span>' ?></td>
        <td class="hide-sm"><?= (int)$r['sort_order'] ?></td>
        <td><?= (int)$r['active'] === 1 ? '<span class="badge badge-ok">aktiv</span>' : '<span class="badge">deaktiviert</span>' ?></td>
        <td class="hide-sm"><?= (int)$r['uses'] ?></td>
        <td class="actions"><a class="btn btn-small" href="<?= h(url('/admin/ressourcen/' . (int)$r['id'])) ?>">Bearbeiten</a></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endforeach; ?>
