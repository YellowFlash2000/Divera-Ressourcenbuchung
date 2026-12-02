<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var string $token
 * @var array<string,mixed> $series
 * @var list<array<string,mixed>> $bookings
 * @var string $now
 * @var string $rule
 * @var ?array{0:string,1:string} $notice
 */
defined('APP_ROOT') or exit;

use App\Booking\Planner;
?>
<h1>Ihre Buchungen</h1>
<?php if ($notice): ?>
<div class="flash flash-<?= h($notice[0]) ?>" role="status"><?= h($notice[1]) ?></div>
<?php endif; ?>
<section class="card">
  <p>Gebucht von <strong><?= h($series['contact_name']) ?></strong> (<?= h($series['contact_email']) ?>).<?= $rule !== '' ? '<br>Wiederholung: ' . h($rule) . '.' : '' ?></p>
  <p class="hint">Dieser Link ist persönlich. Bitte nicht weitergeben und nicht in öffentlichen Chats teilen.</p>
</section>

<div class="table-wrap">
<table>
  <thead><tr><th>Ressourcen und Zeit</th><th class="hide-sm">Status</th><th><span class="visually-hidden">Aktionen</span></th></tr></thead>
  <tbody>
<?php foreach ($bookings as $i => $b):
    $ended = $b['ends_at'] <= $now;
    $running = !$ended && $b['starts_at'] <= $now;
    $laterCount = count(array_filter($bookings, static fn(array $o): bool => $o['starts_at'] >= $b['starts_at']));
?>
    <tr class="<?= $ended ? 'row-inactive' : '' ?>">
      <td><?php foreach ($b['resources'] as $r): ?><span class="chip chip-big"><?= icon((string)$r['icon']) ?> <?= h($r['name']) ?></span> <?php endforeach; ?><br>
        <?= h(Planner::describe((string)$b['starts_at'], (string)$b['ends_at'], (int)$b['all_day'] === 1, true)) ?><br>
        <span class="muted-cell"><?= h($b['purpose']) ?></span></td>
      <td class="hide-sm"><?= $ended ? '<span class="badge">beendet</span>' : ($running ? '<span class="badge badge-warn">läuft</span>' : '<span class="badge badge-ok">geplant</span>') ?></td>
      <td class="actions">
<?php if (!$ended): ?>
        <a class="btn btn-small" href="<?= h(url('/t/' . $token . '/termin/' . (int)$b['id'])) ?>">Ändern</a>
<?php endif; ?>
        <form class="inline" method="post" action="<?= h(url('/t/' . $token . '/loeschen')) ?>" data-confirm="Diese Buchung wirklich löschen?">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><input type="hidden" name="scope" value="one">
          <button class="btn btn-small btn-danger" type="submit">Löschen</button>
        </form>
<?php if ($laterCount > 1): ?>
        <form class="inline" method="post" action="<?= h(url('/t/' . $token . '/loeschen')) ?>" data-confirm="Diese und alle folgenden Buchungen (<?= (int)$laterCount ?>) wirklich löschen?">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><input type="hidden" name="scope" value="following">
          <button class="btn btn-small btn-danger" type="submit">Diesen und folgende löschen</button>
        </form>
<?php endif; ?>
      </td>
    </tr>
<?php endforeach; ?>
  </tbody>
</table>
</div>
<?php if (count($bookings) > 1): ?>
<form method="post" action="<?= h(url('/t/' . $token . '/loeschen')) ?>" data-confirm="Wirklich ALLE <?= count($bookings) ?> Buchungen löschen?">
  <?= csrf_field() ?><input type="hidden" name="scope" value="all">
  <button class="btn btn-danger" type="submit">Alle Buchungen löschen</button>
</form>
<?php endif; ?>
