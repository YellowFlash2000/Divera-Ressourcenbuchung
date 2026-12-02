<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
defined('APP_ROOT') or exit;
?>
<section class="card card-narrow">
  <h1>Passwort vergessen</h1>
  <p class="hint">Geben Sie Ihre E-Mail-Adresse ein. Wenn dazu ein Zugang besteht, erhalten Sie eine E-Mail mit einem Link, über den Sie ein Passwort festlegen. Das gilt auch, wenn Sie neu angelegt wurden und noch kein Passwort haben.</p>
  <form method="post" action="<?= h(url('/admin/passwort-vergessen')) ?>">
    <?= csrf_field() ?>
    <div class="field">
      <label for="email">E-Mail-Adresse</label>
      <input id="email" name="email" type="email" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">Link anfordern</button>
      <a href="<?= h(url('/admin/login')) ?>">Zurück zur Anmeldung</a>
    </div>
  </form>
</section>
