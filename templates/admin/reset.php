<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var string $token
 * @var string $name
 */
defined('APP_ROOT') or exit;
?>
<section class="card card-narrow">
  <h1>Passwort festlegen</h1>
  <p class="hint">Hallo <?= h($name) ?>, bitte legen Sie hier Ihr Passwort fest.</p>
  <form method="post" action="<?= h(url('/admin/passwort-neu/' . $token)) ?>">
    <?= csrf_field() ?>
    <div class="field">
      <label for="new">Neues Passwort</label>
      <input id="new" name="new" type="password" autocomplete="new-password" minlength="<?= (int)\App\Auth::MIN_PASSWORD ?>" required autofocus>
      <p class="hint">Mindestens <?= (int)\App\Auth::MIN_PASSWORD ?> Zeichen. Ein Satz aus mehreren Wörtern ist sicher und leicht zu merken.</p>
    </div>
    <div class="field">
      <label for="new2">Passwort wiederholen</label>
      <input id="new2" name="new2" type="password" autocomplete="new-password" required>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">Passwort speichern</button>
    </div>
  </form>
</section>
