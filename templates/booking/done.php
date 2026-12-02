<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/** @var array<string,mixed> $d */
defined('APP_ROOT') or exit;

use App\Booking\Planner;
?>
<h1>Buchung angelegt</h1>
<section class="card">
  <p><strong><?= h($d['purpose']) ?></strong><br>
<?php if ((int)$d['count'] === 1 && $d['first']): ?>
  <?= h(Planner::describe($d['first']['start'], $d['first']['end'], (bool)$d['allDay'], true)) ?><br>
<?php else: ?>
  <?= (int)$d['count'] ?> <?= (int)$d['count'] === 1 ? 'Buchung' : 'Buchungen' ?><?= $d['rule'] !== '' ? ' (' . h($d['rule']) . ')' : '' ?><br>
<?php endif; ?>
  <?= h(implode(', ', $d['names'])) ?></p>
<?php if ((int)$d['skipped'] > 0): ?>
  <p class="flash flash-warn"><?= (int)$d['skipped'] ?> Buchung(en) wurden nicht angelegt, weil die Ressource belegt war.</p>
<?php endif; ?>
<?php if ($d['mail']): ?>
  <p>Eine Bestätigung mit dem Link zum Ändern oder Löschen wurde an <strong><?= h($d['email']) ?></strong> gesendet.</p>
<?php else: ?>
  <p class="flash flash-warn">Die Bestätigung per E-Mail konnte nicht gesendet werden. Bitte speichern Sie den Link unten – nur darüber können Sie die Buchungen später ändern oder löschen.</p>
<?php endif; ?>
  <div class="field secret">
    <label for="editurl">Ihr persönlicher Link zum Ändern und Löschen</label>
    <input id="editurl" type="text" readonly value="<?= h($d['url']) ?>">
    <p class="hint">Bitte nicht weitergeben: Wer den Link kennt, kann die Buchungen ändern oder löschen.</p>
  </div>
  <div class="form-actions">
    <button class="btn" type="button" data-copy="editurl">Link kopieren</button>
    <a class="btn" href="<?= h($d['url']) ?>">Buchungen ansehen oder ändern</a>
    <a class="btn" href="<?= h(url('/buchen')) ?>">Weitere Ressource buchen</a>
  </div>
</section>
