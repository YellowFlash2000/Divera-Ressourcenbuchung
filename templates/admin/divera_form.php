<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * Mehrere Divera-Termine auf einmal buchen (Verwaltungsbereich).
 *
 * @var array<string,mixed> $v name, email, resources, divera_ids
 * @var list<array<string,mixed>> $choices Divera-Termine (mit Zahl vorhandener Buchungen)
 * @var bool $choicesFull Liste ist abgeschnitten
 * @var string $now
 * @var list<array<string,mixed>> $resources
 */
defined('APP_ROOT') or exit;

use App\Booking\Planner;
use App\Time;

$selected = array_map('intval', (array)$v['divera_ids']);
$resourceHint = 'Die Ressourcen gelten für alle ausgewählten Termine. Belegungen werden beim Speichern geprüft; bei Überschneidungen sehen Sie vorher, welche Buchungen betroffen sind.';
$busy = [];
?>
<form method="post" action="<?= h(url('/admin/buchungen/neu')) ?>" class="card" data-dv novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="quelle" value="divera">
<?php if ($choices === []): ?>
  <p>Im Zwischenspeicher gibt es keine laufenden oder kommenden Divera-Termine. Prüfen Sie unter <em>Einstellungen</em> → <em>Divera-Termine</em> die Verbindung.</p>
<?php else: ?>
  <fieldset class="field">
    <legend>Divera-Termine</legend>
    <div class="dv-tools">
      <input type="search" data-dv-search placeholder="Suchen …" aria-label="Divera-Termine durchsuchen" autocomplete="off">
      <label class="check-inline"><input type="checkbox" data-dv-all> alle sichtbaren auswählen</label>
      <label class="check-inline"><input type="checkbox" data-dv-booked> auch Termine mit Buchung zeigen</label>
    </div>
    <ul class="dv-list" data-dv-list>
<?php foreach ($choices as $e):
    $id = (int)$e['divera_id'];
    $when = Planner::listWhen((string)$e['starts_at'], (string)$e['ends_at'], (int)$e['all_day'] === 1, $now);
    $local = Time::toLocal((string)$e['starts_at']);
    $search = mb_strtolower(trim((string)$e['title'] . ' ' . (string)$e['address'] . ' ' . $when['d'] . ' ' . ($local !== null ? $local->format('d.m.Y') : '')));
    $booked = (int)$e['booked']; ?>
      <li data-text="<?= h($search) ?>"<?= $booked > 0 ? ' data-booked="1"' : '' ?>>
        <label class="dv-row">
          <input type="checkbox" name="divera_ids[]" value="<?= $id ?>"<?= in_array($id, $selected, true) ? ' checked' : '' ?>>
          <span class="dv-when"><strong><?= h($when['d']) ?></strong> <span class="muted"><?= h($when['t']) ?></span></span>
          <span class="dv-title"><?= h($e['title']) ?><?php if ((string)$e['address'] !== ''): ?><span class="muted"> · <?= h($e['address']) ?></span><?php endif; ?><?php if ($booked > 0): ?> <span class="dv-flag">schon gebucht</span><?php endif; ?></span>
        </label>
      </li>
<?php endforeach; ?>
    </ul>
    <p class="dv-count" aria-live="polite"><span data-dv-count><?= count($selected) ?></span> <span data-dv-unit><?= count($selected) === 1 ? 'Termin' : 'Termine' ?></span> ausgewählt</p>
    <p class="hint">Suche nach Titel, Ort oder Datum (z. B. „03.12.“). Es werden Zweck, Datum und Uhrzeit unverändert aus Divera übernommen. Standardmäßig stehen nur Termine ohne Ressourcenbuchung in der Liste<?= $choicesFull ? ' (angezeigt werden die ersten 1000)' : '' ?>.</p>
  </fieldset>
<?php include APP_ROOT . '/templates/booking/resource-fieldset.php'; ?>
  <div class="cols">
    <div class="field">
      <label for="name">Name (optional)</label>
      <input id="name" name="name" type="text" maxlength="100" value="<?= h($v['name']) ?>" autocomplete="off">
      <p class="hint">Nur für Admins sichtbar.</p>
    </div>
    <div class="field">
      <label for="email">E-Mail-Adresse (optional)</label>
      <input id="email" name="email" type="email" maxlength="190" value="<?= h($v['email']) ?>" autocomplete="off" autocapitalize="none">
      <p class="hint">Wenn angegeben, erhält diese Adresse Hinweise bei Änderungen durch Admins. Eine Bestätigungsmail wird nicht verschickt.</p>
    </div>
  </div>
  <p class="hint">Für Admins gelten keine Grenzen bei Dauer und Vorlauf. Alle gewählten Termine werden als eine Serie ohne Bearbeitungslink angelegt.</p>
  <div class="form-actions">
    <button class="btn btn-primary" type="submit" data-dv-submit>Buchungen anlegen</button>
    <a class="btn" href="<?= h(url('/admin/buchungen')) ?>">Abbrechen</a>
  </div>
<?php endif; ?>
</form>
