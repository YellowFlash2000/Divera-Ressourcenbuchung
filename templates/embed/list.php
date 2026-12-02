<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var list<array<string,mixed>> $items
 * @var int $more
 * @var string $now
 * @var bool $showBook
 * @var string $bookUrl
 * @var string $allUrl
 * @var string $stand
 * @var ?int $weeks   Anzeigedauer in Wochen, null = unbegrenzt
 * @var string $view   list|tile
 * @var ?callable $bookLink  Adresse zum Buchen für einen Divera-Termin ohne Buchung, null = Buchen nicht möglich
 * @var bool $showText
 */
defined('APP_ROOT') or exit;

use App\Booking\Planner;
?>
<main class="em">
  <div class="em-stand">Stand: <?= h($stand) ?></div>
<?php if ($items === []): ?>
  <p class="em-empty"><?= $weeks !== null ? 'Keine Einträge in den nächsten ' . (int)$weeks . ' Wochen.' : 'Keine Einträge vorhanden.' ?></p>
<?php elseif ($view === 'list'): ?>
<?php $newTab = true; include APP_ROOT . '/templates/partials/event-list.php'; ?>
<?php else: ?>
  <ul class="em-list">
<?php foreach ($items as $b):
    $running = $b['starts_at'] <= $now;
?>
    <li class="em-item<?= $running ? ' em-running' : '' ?><?= !empty($b['divera']) ? ' em-divera' : '' ?>">
<?php if (!empty($b['divera'])): ?>
      <div class="em-res"><span class="em-tag">Divera</span></div>
<?php else: ?>
      <div class="em-res">
<?php foreach ($b['resources'] as $r): ?>
        <span class="em-r"><?= icon((string)$r['icon']) ?><?= h($r['name']) ?></span>
<?php endforeach; ?>
<?php if (($b['divera_title'] ?? '') !== ''): ?>
        <span class="em-tag" title="Zu Divera-Termin: <?= h($b['divera_title']) ?>">Divera</span>
<?php endif; ?>
      </div>
<?php endif; ?>
      <div class="em-when"><?= h(Planner::describe((string)$b['starts_at'], (string)$b['ends_at'], (int)$b['all_day'] === 1)) ?><?php if ($running): ?> <span class="em-badge">läuft</span><?php endif; ?></div>
<?php $link = !empty($b['divera']) && $bookLink !== null ? $bookLink($b) : null; ?>
      <div class="em-what"><?php if ($link !== null): ?><a class="ev-link" href="<?= h($link) ?>" target="_blank" rel="noopener" title="Ressource zu diesem Divera-Termin buchen"><?= h($b['purpose']) ?><span class="ev-plus" aria-hidden="true">+</span><span class="ev-vh"> – Ressource zu diesem Divera-Termin buchen</span></a><?php else: ?><?= h($b['purpose']) ?><?php endif; ?></div>
<?php if (!empty($b['divera'])): ?>
<?php if (($b['address'] ?? '') !== ''): ?>
      <div class="em-sub">Ort: <?= h($b['address']) ?></div>
<?php endif; ?>
<?php if ($showText && ($b['description'] ?? '') !== ''): ?>
      <div class="em-sub"><?= h(mb_strimwidth((string)$b['description'], 0, 200, '…')) ?></div>
<?php endif; ?>
<?php endif; ?>
    </li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
  <footer class="em-foot">
<?php if ($showBook): ?>
    <a class="em-btn" href="<?= h($bookUrl) ?>" target="_blank" rel="noopener">Ressource buchen</a>
<?php endif; ?>
<?php if ($more > 0): ?>
    <a class="em-link" href="<?= h($allUrl) ?>" target="_blank" rel="noopener">Alle Einträge anzeigen (<?= (int)$more ?> weitere)</a>
<?php endif; ?>
  </footer>
</main>
