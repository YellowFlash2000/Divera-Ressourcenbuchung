<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var array<string,mixed> $v
 * @var list<string> $errors
 * @var list<array<string,mixed>> $resources
 * @var list<int> $busy
 * @var list<array{id:int,label:string,vals:array<string,string>}> $diveraOptions
 */
defined('APP_ROOT') or exit;
?>
<h1>Neue Buchung</h1>
<?php include APP_ROOT . '/templates/partials/errors.php'; ?>
<form method="post" action="<?= h(url('/buchen')) ?>" class="card" data-api="<?= h(url('/api/frei')) ?>" novalidate>
  <?= csrf_field() ?>
  <div class="hp" aria-hidden="true"><label>Bitte leer lassen <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
<?php
if (!empty($diveraOptions)): ?>
  <div class="field">
    <label for="divera_event">Zu einem Divera-Termin buchen (optional)</label>
    <select id="divera_event" name="divera_event" data-divera>
      <option value="">kein Divera-Termin</option>
<?php foreach ($diveraOptions as $o): ?>
      <option value="<?= (int)$o['id'] ?>"<?= (string)($v['divera_event'] ?? '') === (string)$o['id'] ? ' selected' : '' ?><?php foreach ($o['vals'] as $k => $val): ?> data-<?= h(str_replace('_', '-', $k)) ?>="<?= h($val) ?>"<?php endforeach; ?>><?= h($o['label']) ?></option>
<?php endforeach; ?>
    </select>
    <p class="hint">Zweck und Zeit werden aus dem Divera-Termin übernommen und lassen sich danach ändern. Zu einem Divera-Termin gibt es nur Einzelbuchungen, keine Wiederholungen.</p>
  </div>
<?php endif;
$admin = false; $showContact = true; $showRecurrence = true; $lockStart = false;
include APP_ROOT . '/templates/booking/fields.php';
?>
  <div class="form-actions">
    <button class="btn btn-primary" type="submit">Ressource buchen</button>
    <a class="btn" href="<?= h(url('/alle')) ?>">Alle Einträge ansehen</a>
  </div>
</form>
