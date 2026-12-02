<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * Terminliste in Zeilen (Listenansicht der iframe-Seite und Seite „Alle Termine“), an die Divera-Terminliste angelehnt.
 *
 * @var list<array<string,mixed>> $items
 * @var string $now
 * @var bool $showText
 * @var ?callable $bookLink  liefert für einen Divera-Termin ohne Buchung die Adresse zum Buchen (oder null); null = Buchen nicht möglich
 * @var bool $newTab         Links in neuem Tab öffnen (im iframe)
 *
 * Der Kasten „Divera“ steht zweimal im Text: breit bei den Ressourcen (.ev-tag), schmal am Ende der ersten Zeile (.ev-dtag).
 * Das Stylesheet blendet jeweils den anderen mit display:none aus, so dass Screenreader ihn nur einmal lesen.
 */
defined('APP_ROOT') or exit;

use App\Booking\Planner;

$bookText = 'Ressource zu diesem Divera-Termin buchen';
?>
<ul class="ev-list">
<?php foreach ($items as $b):
    $running = $b['starts_at'] <= $now;
    $divera = !empty($b['divera']);
    $when = Planner::listWhen((string)$b['starts_at'], (string)$b['ends_at'], (int)$b['all_day'] === 1, $now);
    $link = $divera && $bookLink !== null ? $bookLink($b) : null;
?>
  <li class="ev-row<?= $running ? ' ev-running' : '' ?><?= $divera ? ' ev-divera' : '' ?>">
    <div class="ev-when"><span class="ev-d"><?= h($when['d']) ?></span><?php if ($when['t'] !== ''): ?>, <span class="ev-t"><?= h($when['t']) ?></span><?php endif; ?><?php if ($running): ?> <span class="ev-badge">läuft</span><?php endif; ?><?php if ($divera): ?> <span class="ev-dtag">Divera</span><?php elseif (($b['divera_title'] ?? '') !== ''): ?> <span class="ev-dtag" title="Zu Divera-Termin: <?= h($b['divera_title']) ?>">Divera</span><?php endif; ?></div>
    <div class="ev-main">
      <span class="ev-what"><?php if ($link !== null): ?><a class="ev-link" href="<?= h($link) ?>"<?= !empty($newTab) ? ' target="_blank" rel="noopener"' : '' ?> title="<?= h($bookText) ?>"><?= h($b['purpose']) ?><span class="ev-plus" aria-hidden="true">+</span><span class="ev-vh"> – <?= h($bookText) ?></span></a><?php else: ?><?= h($b['purpose']) ?><?php endif; ?></span>
<?php if ($divera && ($b['address'] ?? '') !== ''): ?>
      <span class="ev-place"> · <?= h($b['address']) ?></span>
<?php endif; ?>
<?php if ($divera && $showText && ($b['description'] ?? '') !== ''): ?>
      <div class="ev-sub"><?= h(mb_strimwidth((string)$b['description'], 0, 200, '…')) ?></div>
<?php endif; ?>
    </div>
    <div class="ev-res">
<?php if ($divera): ?>
      <span class="ev-tag">Divera</span>
<?php else: ?>
<?php foreach ($b['resources'] as $r): ?>
      <span class="ev-chip"><?= icon((string)$r['icon']) ?><?= h($r['name']) ?></span>
<?php endforeach; ?>
<?php if (($b['divera_title'] ?? '') !== ''): ?>
      <span class="ev-tag" title="Zu Divera-Termin: <?= h($b['divera_title']) ?>">Divera</span>
<?php endif; ?>
<?php endif; ?>
    </div>
  </li>
<?php endforeach; ?>
</ul>
