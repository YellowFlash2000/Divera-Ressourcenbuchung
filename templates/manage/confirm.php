<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var string $token
 * @var int $id
 * @var array<string,mixed> $v
 * @var bool $allDay
 * @var list<array{0:int,1:array{date:string,start:string,end:string}}> $plan
 * @var array<int,list<array<string,mixed>>> $blocked
 */
defined('APP_ROOT') or exit;

use App\Booking\Planner;
?>
<h1>Änderung prüfen</h1>
<section class="card">
  <p>Bei <?= count($blocked) ?> von <?= count($plan) ?> Buchungen ist die gewählte Ressource im neuen Zeitraum belegt. Diese Buchungen bleiben unverändert.</p>
  <div class="table-wrap">
  <table>
    <thead><tr><th>Neuer Zeitraum</th><th>Status</th></tr></thead>
    <tbody>
<?php foreach ($plan as [$bid, $o]): ?>
      <tr>
        <td><?= h(Planner::describe($o['start'], $o['end'], $allDay, true)) ?></td>
        <td>
<?php if (isset($blocked[$bid])): ?>
          <span class="badge badge-fail">bleibt unverändert</span>
          <div class="muted small"><?= h($blocked[$bid][0]['resource_name']) ?>: <?= h($blocked[$bid][0]['purpose']) ?></div>
<?php else: ?>
          <span class="badge badge-ok">wird geändert</span>
<?php endif; ?>
        </td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <form method="post" action="<?= h(url('/t/' . $token . '/termin/' . (int)$id)) ?>">
    <?= csrf_field() ?>
    <?php include APP_ROOT . '/templates/booking/hidden.php'; ?>
    <input type="hidden" name="scope" value="following">
    <div class="form-actions">
      <button class="btn btn-primary" type="submit" name="confirm" value="yes">Die freien Buchungen ändern</button>
      <a class="btn" href="<?= h(url('/t/' . $token . '/termin/' . (int)$id)) ?>">Zurück</a>
    </div>
  </form>
</section>
