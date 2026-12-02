<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var array<string,mixed> $v
 * @var list<string> $errors
 * @var list<array<string,mixed>> $preview
 * @var int $free
 * @var bool $allDay
 * @var string $rule
 * @var list<string> $resourceNames
 */
defined('APP_ROOT') or exit;
$total = count($preview);
?>
<h1>Buchungen prüfen</h1>
<?php include APP_ROOT . '/templates/partials/errors.php'; ?>
<section class="card">
  <p><strong><?= h($v['purpose']) ?></strong> – <?= h($rule) ?>.<br>
  <?= (int)$free ?> von <?= (int)$total ?> Buchungen sind frei.<br>
  Ressourcen: <?= h(implode(', ', $resourceNames)) ?></p>
<?php include APP_ROOT . '/templates/booking/preview.php'; ?>
  <form method="post" action="<?= h(url('/buchen')) ?>">
    <?= csrf_field() ?>
    <?php include APP_ROOT . '/templates/booking/hidden.php'; ?>
    <div class="form-actions">
<?php if ($free === $total): ?>
      <button class="btn btn-primary" type="submit" name="confirm" value="yes">Alle <?= (int)$total ?> Buchungen anlegen</button>
<?php elseif ($free > 0): ?>
      <button class="btn btn-primary" type="submit" name="confirm" value="skip">Nur die <?= (int)$free ?> freien Buchungen anlegen</button>
<?php else: ?>
      <span class="muted">Keine Buchung ist frei.</span>
<?php endif; ?>
    </div>
  </form>
  <form method="post" action="<?= h(url('/buchen/aendern')) ?>">
    <?= csrf_field() ?>
    <?php include APP_ROOT . '/templates/booking/hidden.php'; ?>
    <div class="form-actions"><button class="btn" type="submit">Eingaben ändern</button></div>
  </form>
</section>
