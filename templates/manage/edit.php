<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var string $token
 * @var array<string,mixed> $b
 * @var array<string,mixed> $v
 * @var list<string> $errors
 * @var list<array<string,mixed>> $resources
 * @var list<int> $busy
 * @var bool $running
 * @var bool $hasFollowing
 */
defined('APP_ROOT') or exit;
?>
<h1>Buchung ändern</h1>
<?php include APP_ROOT . '/templates/partials/errors.php'; ?>
<form method="post" action="<?= h(url('/t/' . $token . '/termin/' . (int)$b['id'])) ?>" class="card" data-api="<?= h(url('/t/' . $token . '/frei', ['id' => (int)$b['id']])) ?>" novalidate>
  <?= csrf_field() ?>
<?php
$admin = false; $showContact = false; $showRecurrence = false; $lockStart = $running;
include APP_ROOT . '/templates/booking/fields.php';
?>
<?php if ($hasFollowing): ?>
  <fieldset class="field">
    <legend>Gilt für</legend>
    <label class="check"><input type="radio" name="scope" value="one" checked> nur diese Buchung</label>
    <label class="check"><input type="radio" name="scope" value="following"> diese und alle folgenden Buchungen der Serie</label>
    <p class="hint">Bei „alle folgenden“ gelten Zweck, Uhrzeit, Dauer und Ressourcen für jede spätere Buchung; das Datum bleibt dort wie es ist. Buchungen mit belegter Ressource bleiben unverändert – Sie sehen vorher, welche.</p>
  </fieldset>
<?php endif; ?>
  <div class="form-actions">
    <button class="btn btn-primary" type="submit">Änderung speichern</button>
    <a class="btn" href="<?= h(url('/t/' . $token)) ?>">Abbrechen</a>
  </div>
</form>
