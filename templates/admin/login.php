<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
defined('APP_ROOT') or exit;
?>
<section class="card card-narrow">
  <h1>Anmelden</h1>
  <form method="post" action="<?= h(url('/admin/login')) ?>">
    <?= csrf_field() ?>
    <div class="field">
      <label for="email">E-Mail-Adresse</label>
      <input id="email" name="email" type="email" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
    </div>
    <div class="field">
      <label for="password">Passwort</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">Anmelden</button>
      <a href="<?= h(url('/admin/passwort-vergessen')) ?>">Passwort vergessen?</a>
    </div>
  </form>
</section>
