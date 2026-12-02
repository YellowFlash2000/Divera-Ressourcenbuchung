<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var string $mode new|edit
 * @var ?array<string,mixed> $b
 * @var array<string,mixed> $v
 * @var list<string> $errors
 * @var list<array<string,mixed>> $resources
 * @var list<int> $busy
 * @var ?string $source eigen|divera (nur beim Anlegen)
 */
defined('APP_ROOT') or exit;

use App\Booking\Planner;

$edit = $mode === 'edit';
$source ??= 'eigen';
$diveraOn = !$edit && \App\Divera\Events::enabled();
$action = $edit ? url('/admin/buchungen/' . (int)$b['id']) : url('/admin/buchungen/neu');
$api = $edit ? url('/admin/buchungen/frei', ['id' => (int)$b['id']]) : url('/admin/buchungen/frei');
?>
<h1><?= $edit ? 'Buchung bearbeiten' : 'Buchung anlegen' ?></h1>
<?php if ($diveraOn): ?>
<nav class="seg" aria-label="Art der Buchung">
  <a href="<?= h(url('/admin/buchungen/neu')) ?>"<?= $source !== 'divera' ? ' aria-current="page"' : '' ?>>Eigene Buchung</a>
  <a href="<?= h(url('/admin/buchungen/neu', ['quelle' => 'divera'])) ?>"<?= $source === 'divera' ? ' aria-current="page"' : '' ?>>Aus Divera-Terminen</a>
</nav>
<?php endif; ?>
<?php include APP_ROOT . '/templates/partials/errors.php'; ?>
<?php if ($source === 'divera' && $diveraOn) { include APP_ROOT . '/templates/admin/divera_form.php'; return; } ?>
<?php if ($edit && (!empty($b['contact_name']) || !empty($b['contact_email']))): ?>
<p class="hint">Gebucht von <?= h($b['contact_name']) ?> (<?= h($b['contact_email']) ?>). Name und E-Mail-Adresse lassen sich nicht ändern.</p>
<?php endif; ?>
<form method="post" action="<?= h($action) ?>" class="card" data-api="<?= h($api) ?>" novalidate>
  <?= csrf_field() ?>
<?php
$admin = true; $showContact = !$edit; $showRecurrence = !$edit; $lockStart = false;
include APP_ROOT . '/templates/booking/fields.php';
?>
  <p class="hint">Für Admins gelten keine Grenzen bei Dauer und Vorlauf. Bei einer Überschneidung sehen Sie vor dem Speichern, welche Buchungen betroffen sind.</p>
  <div class="form-actions">
    <button class="btn btn-primary" type="submit"><?= $edit ? 'Speichern' : 'Buchung anlegen' ?></button>
    <a class="btn" href="<?= h(url('/admin/buchungen')) ?>">Abbrechen</a>
  </div>
</form>

<?php if ($edit): ?>
<section class="card">
  <h2>Buchung löschen</h2>
<?php $series = (int)\App\Db::value('SELECT COUNT(*) FROM bookings WHERE series_id = ?', [$b['series_id']]); ?>
  <form method="post" action="<?= h(url('/admin/buchungen/' . (int)$b['id'] . '/loeschen')) ?>" data-confirm="Buchung wirklich löschen?">
    <?= csrf_field() ?>
<?php if ($series > 1): ?>
    <fieldset class="field">
      <legend>Umfang</legend>
      <label class="check"><input type="radio" name="scope" value="one" checked> nur diese Buchung</label>
      <label class="check"><input type="radio" name="scope" value="series"> die ganze Serie (<?= $series ?> Buchungen)</label>
    </fieldset>
<?php endif; ?>
    <div class="field">
      <label for="reason">Begründung<?= !empty($b['contact_email']) ? '' : ' (optional)' ?></label>
      <textarea id="reason" name="reason" rows="2" maxlength="500"<?= !empty($b['contact_email']) ? ' required' : '' ?>></textarea>
      <p class="hint"><?= !empty($b['contact_email']) ? 'Der Ersteller (' . h($b['contact_email']) . ') erhält eine E-Mail mit dieser Begründung.' : 'Der Ersteller hat keine E-Mail-Adresse hinterlegt und wird nicht benachrichtigt.' ?></p>
    </div>
    <button class="btn btn-danger" type="submit">Löschen</button>
  </form>
</section>
<?php endif; ?>
