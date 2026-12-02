<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var array<string,mixed> $resource
 * @var list<string> $errors
 * @var array<string,string> $icons
 */
defined('APP_ROOT') or exit;

$r = $resource;
$isNew = $r['id'] === null;
$uses = (int)($r['uses'] ?? 0);
$action = $isNew ? url('/admin/ressourcen/neu') : url('/admin/ressourcen/' . (int)$r['id']);
?>
<div class="page-head">
  <h1><?= $isNew ? 'Ressource anlegen' : 'Ressource bearbeiten' ?></h1>
  <a class="btn" href="<?= h(url('/admin/ressourcen')) ?>">Zur Liste</a>
</div>

<?php include APP_ROOT . '/templates/partials/errors.php'; ?>

<section class="card">
  <form method="post" action="<?= h($action) ?>">
    <?= csrf_field() ?>

    <div class="cols">
      <div class="field">
        <label for="name">Name</label>
        <input id="name" name="name" type="text" maxlength="80" value="<?= h($r['name']) ?>" required>
        <p class="hint">So erscheint die Ressource in Liste und Formular, z. B. „Schulungsraum“ oder „LF 10/6“. Kein „+“ verwenden.</p>
      </div>
      <div class="field">
        <label for="short_code">Kürzel (optional)</label>
        <input id="short_code" name="short_code" type="text" maxlength="20" value="<?= h($r['short_code'] ?? '') ?>" autocapitalize="none" spellcheck="false">
        <p class="hint">Kurz und ohne Leerzeichen, z. B. „LF20“. Wird beim CSV-Import zum Zuordnen verwendet.</p>
      </div>
    </div>

    <div class="cols">
      <div class="field">
        <label for="kind">Typ</label>
        <select id="kind" name="kind">
          <option value="raum"<?= $r['kind'] === 'raum' ? ' selected' : '' ?>>Raum</option>
          <option value="fahrzeug"<?= $r['kind'] === 'fahrzeug' ? ' selected' : '' ?>>Fahrzeug</option>
        </select>
      </div>
      <div class="field">
        <label for="sort_order">Reihenfolge</label>
        <input id="sort_order" name="sort_order" type="number" inputmode="numeric" min="-9999" max="9999" value="<?= (int)$r['sort_order'] ?>" class="input-short" required>
        <p class="hint">Kleinere Zahlen stehen weiter oben.</p>
      </div>
    </div>

    <div class="field">
      <label for="description">Beschreibung (optional)</label>
      <input id="description" name="description" type="text" maxlength="255" value="<?= h($r['description'] ?? '') ?>">
    </div>

    <fieldset class="field">
      <legend>Symbol</legend>
      <div class="icon-grid">
<?php foreach ($icons as $key => $label): ?>
        <label class="icon-option">
          <input class="visually-hidden" type="radio" name="icon" value="<?= h($key) ?>"<?= $r['icon'] === $key ? ' checked' : '' ?>>
          <span class="icon-card"><?= icon($key) ?><span><?= h($label) ?></span></span>
        </label>
<?php endforeach; ?>
      </div>
    </fieldset>

    <div class="field">
      <label class="check"><input type="checkbox" name="active" value="1"<?= (int)$r['active'] === 1 ? ' checked' : '' ?>> Aktiv (kann gebucht werden)</label>
      <p class="hint">Eine deaktivierte Ressource kann nicht mehr neu gebucht werden. Bestehende Buchungen bleiben erhalten.</p>
    </div>

    <div class="form-actions">
      <button class="btn btn-primary" type="submit">Speichern</button>
      <a class="btn" href="<?= h(url('/admin/ressourcen')) ?>">Abbrechen</a>
    </div>
  </form>
</section>

<?php if (!$isNew): ?>
<section class="card">
  <h2>Löschen</h2>
<?php if ($uses > 0): ?>
  <p>Diese Ressource ist in <strong><?= $uses ?></strong> Buchungen eingetragen und kann deshalb nicht gelöscht werden. Deaktivieren Sie sie stattdessen (Haken „Aktiv“ entfernen).</p>
<?php else: ?>
  <p>Diese Ressource wird in keiner Buchung verwendet und kann gelöscht werden.</p>
  <form method="post" action="<?= h(url('/admin/ressourcen/' . (int)$r['id'] . '/loeschen')) ?>" data-confirm="Ressource „<?= h($r['name']) ?>“ wirklich löschen?">
    <?= csrf_field() ?>
    <button class="btn btn-danger" type="submit">Ressource löschen</button>
  </form>
<?php endif; ?>
</section>
<?php endif; ?>
