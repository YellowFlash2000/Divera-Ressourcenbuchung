<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * Vorschau einer Serie: Status je Buchung.
 *
 * @var list<array{occ:array,conflicts:list<array<string,mixed>>,own:bool}> $preview
 * @var bool $allDay
 */
defined('APP_ROOT') or exit;

use App\Booking\Planner;
use App\Time;
?>
<div class="table-wrap">
<table>
  <thead><tr><th>Buchung</th><th>Status</th></tr></thead>
  <tbody>
<?php foreach ($preview as $p):
    $isFree = $p['conflicts'] === [] && !$p['own']; ?>
    <tr>
      <td>
<?php if (isset($p['occ']['purpose'])): ?>
        <strong><?= h($p['occ']['purpose']) ?></strong><br>
<?php endif; ?>
        <?= h(Planner::describe($p['occ']['start'], $p['occ']['end'], $p['occ']['all_day'] ?? $allDay, true)) ?>
      </td>
      <td>
<?php if ($isFree): ?>
        <span class="badge badge-ok">frei</span>
<?php elseif ($p['own'] && $p['conflicts'] === []): ?>
        <span class="badge badge-fail">überschneidet sich mit einer anderen Buchung derselben Serie bzw. Auswahl</span>
<?php else: ?>
        <span class="badge badge-fail">Konflikt</span>
<?php foreach ($p['conflicts'] as $c): ?>
        <div class="muted small"><?= h($c['resource_name']) ?>: <?= h($c['purpose']) ?>, <?= h(Planner::describe((string)$c['starts_at'], (string)$c['ends_at'], (int)$c['all_day'] === 1)) ?><?php if (!empty($isAdmin) && (!empty($c['contact_name']) || !empty($c['contact_email']))): ?> (<?= h(trim(($c['contact_name'] ?? '') . ' ' . ($c['contact_email'] ?? ''))) ?>)<?php endif; ?></div>
<?php endforeach; ?>
<?php endif; ?>
      </td>
    </tr>
<?php endforeach; ?>
  </tbody>
</table>
</div>
