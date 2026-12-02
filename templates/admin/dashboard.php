<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var array{resources:int,inactive:int,users:int,bookings:int} $stats
 * @var list<array{0:string,1:string,2:string}> $hints
 */
defined('APP_ROOT') or exit;
?>
<h1>Übersicht</h1>

<?php if ($hints): ?>
<section class="card hints" aria-labelledby="todo">
  <h2 id="todo">Zu erledigen</h2>
  <ul>
<?php foreach ($hints as [$text, $link, $label]): ?>
    <li><?= h($text) ?> <a href="<?= h(url($link)) ?>"><?= h($label) ?></a></li>
<?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<div class="stats">
  <div class="stat"><div class="stat-value"><?= (int)$stats['resources'] ?></div><div class="stat-label">Aktive Ressourcen</div></div>
  <div class="stat"><div class="stat-value"><?= (int)$stats['inactive'] ?></div><div class="stat-label">Deaktivierte Ressourcen</div></div>
  <div class="stat"><div class="stat-value"><?= (int)$stats['bookings'] ?></div><div class="stat-label">Laufende und kommende Buchungen</div></div>
  <div class="stat"><div class="stat-value"><?= (int)$stats['users'] ?></div><div class="stat-label">Benutzer</div></div>
</div>
