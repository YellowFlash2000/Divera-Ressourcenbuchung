<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * Gemeinsame Felder des Buchungsformulars (Nutzer, Admin, Bearbeitungslink).
 *
 * @var array<string,mixed> $v        Formularwerte (siehe Booking\Form::parse)
 * @var list<array<string,mixed>> $resources  buchbare Ressourcen
 * @var bool $admin                   Admin-Formular (Name/E-Mail optional)
 * @var bool $showContact             Name und E-Mail abfragen
 * @var bool $showRecurrence          Wiederholung anbieten (nur beim Anlegen)
 * @var bool $lockStart               laufende Buchung: Beginn nicht änderbar
 * @var list<int> $busy               im gewählten Zeitraum belegte Ressourcen (nur zur Anzeige)
 */
defined('APP_ROOT') or exit;

$busy ??= [];
$lockStart ??= false;
$showContact ??= true;
$showRecurrence ??= true;

$timeSelect = static function (string $name, string $selected, string $label, bool $disabled = false): void {
    $id = $name;
    ?>
      <div class="field">
        <label for="<?= h($id) ?>"><?= h($label) ?></label>
        <select id="<?= h($id) ?>" name="<?= h($name) ?>"<?= $disabled ? ' disabled' : '' ?> data-when>
<?php for ($i = 0; $i < 48; $i++):
    $t = sprintf('%02d:%02d', intdiv($i, 2), ($i % 2) * 30); ?>
          <option value="<?= h($t) ?>"<?= $t === $selected ? ' selected' : '' ?>><?= h($t) ?> Uhr</option>
<?php endfor; ?>
        </select>
<?php if ($disabled): ?><input type="hidden" name="<?= h($name) ?>" value="<?= h($selected) ?>"><?php endif; ?>
      </div>
    <?php
};
$wd = ['1' => 'Montag', '2' => 'Dienstag', '3' => 'Mittwoch', '4' => 'Donnerstag', '5' => 'Freitag', '6' => 'Samstag', '7' => 'Sonntag'];
$wdShort = ['1' => 'Mo', '2' => 'Di', '3' => 'Mi', '4' => 'Do', '5' => 'Fr', '6' => 'Sa', '7' => 'So'];
?>
<div class="field">
  <label for="purpose">Zweck</label>
  <input id="purpose" name="purpose" type="text" maxlength="150" value="<?= h($v['purpose']) ?>" required>
  <p class="hint"><?= $admin ? 'Der Zweck ist in der Liste für alle sichtbar.' : 'Bitte keine personenbezogenen Daten eintragen – der Zweck ist für alle sichtbar.' ?></p>
</div>

<?php if ($showContact): ?>
<div class="cols">
  <div class="field">
    <label for="name">Name<?= $admin ? ' (optional)' : '' ?></label>
    <input id="name" name="name" type="text" maxlength="100" value="<?= h($v['name']) ?>" autocomplete="name"<?= $admin ? '' : ' required' ?>>
    <p class="hint"><?= $admin ? 'Nur für Admins sichtbar.' : 'Nur für die Verantwortlichen sichtbar, nicht in der Liste.' ?></p>
  </div>
  <div class="field">
    <label for="email">E-Mail-Adresse<?= $admin ? ' (optional)' : '' ?></label>
    <input id="email" name="email" type="email" maxlength="190" value="<?= h($v['email']) ?>" autocomplete="email" autocapitalize="none"<?= $admin ? '' : ' required' ?>>
    <p class="hint"><?= $admin ? 'Wenn angegeben, erhält diese Adresse Hinweise bei Änderungen durch Admins.' : 'Dorthin senden wir die Bestätigung mit dem Link zum Ändern oder Löschen.' ?></p>
  </div>
</div>
<?php endif; ?>

<fieldset class="field">
  <legend>Zeitraum</legend>
  <div class="cols">
    <div class="field">
      <label for="start_date">Beginn (Datum)</label>
      <input id="start_date" name="start_date" type="date" value="<?= h($v['start_date']) ?>" required<?= $lockStart ? ' readonly' : '' ?> data-when>
    </div>
    <?php $timeSelect('start_time', (string)$v['start_time'] !== '' ? (string)$v['start_time'] : '19:00', 'Beginn (Uhrzeit)', $lockStart); ?>
    <div class="field">
      <label for="end_date">Ende (Datum)</label>
      <input id="end_date" name="end_date" type="date" value="<?= h($v['end_date']) ?>" required data-when>
    </div>
    <?php $timeSelect('end_time', (string)$v['end_time'] !== '' ? (string)$v['end_time'] : '21:00', 'Ende (Uhrzeit)'); ?>
  </div>
  <label class="check"><input type="checkbox" name="all_day" value="1"<?= $v['all_day'] === '1' ? ' checked' : '' ?> data-when> ganztägig (dann zählen nur die Daten)</label>
<?php if ($lockStart): ?>
  <p class="hint">Diese Buchung läuft bereits: Der Beginn lässt sich nicht mehr ändern.</p>
<?php else: ?>
  <p class="hint">Uhrzeiten im 30-Minuten-Raster, Zeitzone Deutschland.</p>
<?php endif; ?>
</fieldset>

<?php include APP_ROOT . '/templates/booking/resource-fieldset.php'; ?>

<?php if ($showRecurrence): ?>
<details class="field recurrence"<?= $v['rec_type'] !== 'none' ? ' open' : '' ?>>
  <summary>Wiederholung (optional)</summary>
  <div class="details-body">
    <div class="field">
      <label for="rec_type">Die Buchung wiederholt sich</label>
      <select id="rec_type" name="rec_type">
        <option value="none"<?= $v['rec_type'] === 'none' ? ' selected' : '' ?>>nicht</option>
        <option value="weekly"<?= $v['rec_type'] === 'weekly' ? ' selected' : '' ?>>wöchentlich</option>
        <option value="monthly"<?= $v['rec_type'] === 'monthly' ? ' selected' : '' ?>>monatlich (z. B. jeden ersten Montag)</option>
      </select>
    </div>
    <h3 class="group-title">Wöchentlich</h3>
    <div class="field">
      <label for="rec_interval">Alle … Wochen</label>
      <select id="rec_interval" name="rec_interval" class="input-short">
<?php for ($i = 1; $i <= 4; $i++): ?>
        <option value="<?= $i ?>"<?= (int)$v['rec_interval'] === $i ? ' selected' : '' ?>><?= $i ?></option>
<?php endfor; ?>
      </select>
    </div>
    <div class="field">
      <span class="label-like">Am</span>
      <div class="wd-row">
<?php foreach ($wdShort as $n => $short): ?>
        <label class="wd"><input type="checkbox" name="rec_weekdays[]" value="<?= $n ?>"<?= in_array((int)$n, array_map('intval', (array)$v['rec_weekdays']), true) ? ' checked' : '' ?>> <?= h($short) ?></label>
<?php endforeach; ?>
      </div>
    </div>
    <h3 class="group-title">Monatlich</h3>
    <div class="cols">
      <div class="field">
        <label for="rec_nth">Am</label>
        <select id="rec_nth" name="rec_nth">
<?php foreach (['1' => 'ersten', '2' => 'zweiten', '3' => 'dritten', '4' => 'vierten', '5' => 'letzten'] as $n => $t): ?>
          <option value="<?= $n ?>"<?= (string)$v['rec_nth'] === (string)$n ? ' selected' : '' ?>><?= h($t) ?></option>
<?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="rec_weekday">Wochentag</label>
        <select id="rec_weekday" name="rec_weekday">
<?php foreach ($wd as $n => $t): ?>
          <option value="<?= $n ?>"<?= (string)$v['rec_weekday'] === (string)$n ? ' selected' : '' ?>><?= h($t) ?></option>
<?php endforeach; ?>
        </select>
      </div>
    </div>
    <h3 class="group-title">Ende der Wiederholung</h3>
    <div class="field">
      <label class="check"><input type="radio" name="rec_end" value="until"<?= $v['rec_end'] === 'until' ? ' checked' : '' ?>> bis zum Datum</label>
      <input id="rec_until" name="rec_until" type="date" value="<?= h($v['rec_until']) ?>" aria-label="Wiederholung bis Datum" class="input-medium">
    </div>
    <div class="field">
      <label class="check"><input type="radio" name="rec_end" value="count"<?= $v['rec_end'] === 'count' ? ' checked' : '' ?>> nach</label>
      <input id="rec_count" name="rec_count" type="number" min="1" max="100" value="<?= h($v['rec_count']) ?>" aria-label="Anzahl der Buchungen" class="input-short"> Buchungen
    </div>
    <p class="hint">Höchstens 100 Buchungen<?= $admin ? '' : ' und nur im erlaubten Vorlauf' ?>. Vor dem Speichern sehen Sie, welche Buchungen frei sind.</p>
  </div>
</details>
<?php endif; ?>
