<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * Konflikte bei der Mehrfachbuchung aus Divera-Terminen.
 *
 * @var array<string,mixed> $v name, email, resources, divera_ids
 * @var list<array<string,mixed>> $preview
 * @var list<string> $errors
 * @var bool $allDay
 * @var int $free
 */
defined('APP_ROOT') or exit;

$isAdmin = true;
?>
<h1>Konflikte mit bestehenden Buchungen</h1>
<?php include APP_ROOT . '/templates/partials/errors.php'; ?>
<section class="card">
  <p>Die gewählten Ressourcen sind zum Teil schon gebucht. <strong>Beim Überschreiben wird die betroffene Ressource bei den bestehenden Buchungen entfernt</strong>; bleibt keine Ressource übrig, wird die Buchung gelöscht. Die Ersteller erhalten eine E-Mail mit Ihrer Begründung (soweit eine Adresse hinterlegt ist). Alles wird im Protokoll festgehalten.</p>
<?php include APP_ROOT . '/templates/booking/preview.php'; ?>
  <form method="post" action="<?= h(url('/admin/buchungen/neu')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="quelle" value="divera">
    <input type="hidden" name="name" value="<?= h($v['name']) ?>">
    <input type="hidden" name="email" value="<?= h($v['email']) ?>">
<?php foreach ((array)$v['divera_ids'] as $id): ?>
    <input type="hidden" name="divera_ids[]" value="<?= (int)$id ?>">
<?php endforeach; ?>
<?php foreach ((array)$v['resources'] as $r): ?>
    <input type="hidden" name="resources[]" value="<?= (int)$r ?>">
<?php endforeach; ?>
    <div class="field">
      <label for="reason">Begründung (Pflicht beim Überschreiben)</label>
      <textarea id="reason" name="reason" rows="3" maxlength="500"><?= h(\App\Request::post('reason')) ?></textarea>
    </div>
    <div class="form-actions">
      <button class="btn btn-danger" type="submit" name="confirm" value="override">Überschreiben</button>
<?php if ($free > 0): ?>
      <button class="btn" type="submit" name="confirm" value="skip">Nur die <?= (int)$free ?> freien Buchungen anlegen</button>
<?php endif; ?>
      <a class="btn" href="<?= h(url('/admin/buchungen/neu', ['quelle' => 'divera'])) ?>">Zurück</a>
    </div>
  </form>
</section>
