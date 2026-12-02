<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
defined('APP_ROOT') or exit;
?>
<section class="card card-narrow">
  <h1>Passwort ändern</h1>
  <form method="post" action="<?= h(url('/admin/passwort')) ?>">
    <?= csrf_field() ?>
    <div class="field">
      <label for="current">Aktuelles Passwort</label>
      <input id="current" name="current" type="password" autocomplete="current-password" required>
    </div>
    <div class="field">
      <label for="new">Neues Passwort</label>
      <input id="new" name="new" type="password" autocomplete="new-password" minlength="<?= (int)\App\Auth::MIN_PASSWORD ?>" required>
      <p class="hint">Mindestens <?= (int)\App\Auth::MIN_PASSWORD ?> Zeichen. Ein Satz aus mehreren Wörtern ist sicher und leicht zu merken.</p>
    </div>
    <div class="field">
      <label for="new2">Neues Passwort wiederholen</label>
      <input id="new2" name="new2" type="password" autocomplete="new-password" required>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">Passwort speichern</button>
    </div>
  </form>
</section>
