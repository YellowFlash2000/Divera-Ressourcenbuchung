<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var string $mode new|edit
 * @var ?array<string,mixed> $b
 * @var array<string,mixed> $f
 * @var array<string,mixed> $v
 * @var list<array<string,mixed>> $preview
 * @var list<string> $errors
 * @var bool $allDay
 * @var bool $isSeries
 * @var int $free
 */
defined('APP_ROOT') or exit;

$isAdmin = true;
$action = $mode === 'edit' ? url('/admin/buchungen/' . (int)$b['id']) : url('/admin/buchungen/neu');
?>
<h1>Konflikte mit bestehenden Buchungen</h1>
<?php include APP_ROOT . '/templates/partials/errors.php'; ?>
<section class="card">
  <p>Die gewählten Ressourcen sind zum Teil schon gebucht. <strong>Beim Überschreiben wird die betroffene Ressource bei den bestehenden Buchungen entfernt</strong>; bleibt keine Ressource übrig, wird die Buchung gelöscht. Die Ersteller erhalten eine E-Mail mit Ihrer Begründung (soweit eine Adresse hinterlegt ist). Alles wird im Protokoll festgehalten.</p>
<?php include APP_ROOT . '/templates/booking/preview.php'; ?>
  <form method="post" action="<?= h($action) ?>">
    <?= csrf_field() ?>
    <?php include APP_ROOT . '/templates/booking/hidden.php'; ?>
    <div class="field">
      <label for="reason">Begründung (Pflicht beim Überschreiben)</label>
      <textarea id="reason" name="reason" rows="3" maxlength="500"><?= h(\App\Request::post('reason')) ?></textarea>
    </div>
    <div class="form-actions">
      <button class="btn btn-danger" type="submit" name="confirm" value="override">Überschreiben</button>
<?php if ($isSeries && $free > 0 && $mode === 'new'): ?>
      <button class="btn" type="submit" name="confirm" value="skip">Nur die <?= (int)$free ?> freien Buchungen anlegen</button>
<?php endif; ?>
      <a class="btn" href="<?= h($mode === 'edit' ? url('/admin/buchungen/' . (int)$b['id']) : url('/admin/buchungen/neu')) ?>">Zurück</a>
    </div>
  </form>
</section>
