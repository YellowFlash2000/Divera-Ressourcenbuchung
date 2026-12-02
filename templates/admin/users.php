<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var list<array<string,mixed>> $users
 * @var array<string,string> $old
 * @var list<string> $errors
 * @var string $now
 * @var int $meId
 */
defined('APP_ROOT') or exit;
?>
<h1>Benutzer</h1>

<div class="table-wrap">
  <table>
    <thead>
      <tr><th>Name</th><th>E-Mail-Adresse</th><th>Letzte Anmeldung</th><th>Status</th><th></th></tr>
    </thead>
    <tbody>
<?php foreach ($users as $u): ?>
      <tr>
        <td><?= h($u['display_name']) ?><?= (int)$u['id'] === $meId ? ' <span class="badge badge-info">Sie</span>' : '' ?></td>
        <td class="wrap"><?= h($u['email']) ?></td>
        <td><?= h(\App\Time::fmt($u['last_login_at'])) ?></td>
        <td>
<?php if (!empty($u['locked_until']) && $u['locked_until'] > $now): ?>
          <span class="badge badge-warn">gesperrt bis <?= h(\App\Time::fmt($u['locked_until'], 'H:i')) ?> Uhr</span>
<?php elseif (($u['password_hash'] ?? '') === ''): ?>
          <span class="badge badge-info">wartet auf Passwort</span>
<?php else: ?>
          <span class="badge badge-ok">aktiv</span>
<?php endif; ?>
        </td>
        <td class="actions">
<?php if ((int)$u['id'] !== $meId): ?>
          <form class="inline" method="post" action="<?= h(url('/admin/benutzer/' . (int)$u['id'] . '/link')) ?>"
                data-confirm="An „<?= h($u['email']) ?>“ einen Link zum Festlegen eines neuen Passworts schicken? Das bisherige Passwort bleibt gültig, bis es ersetzt wird.">
            <?= csrf_field() ?>
            <button class="btn btn-small" type="submit">Link zum Passwort senden</button>
          </form>
          <form class="inline" method="post" action="<?= h(url('/admin/benutzer/' . (int)$u['id'] . '/loeschen')) ?>"
                data-confirm="Benutzer „<?= h($u['display_name']) ?>“ wirklich löschen?">
            <?= csrf_field() ?>
            <button class="btn btn-small btn-danger" type="submit">Löschen</button>
          </form>
<?php else: ?>
          <a class="btn btn-small" href="<?= h(url('/admin/passwort')) ?>">Passwort ändern</a>
<?php endif; ?>
        </td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table>
</div>

<section class="card" aria-labelledby="new-user">
  <h2 id="new-user">Benutzer anlegen</h2>
  <p class="hint">Alle Benutzer haben alle Rechte. Der neue Benutzer erhält eine E-Mail mit dem Link zur Ressourcenverwaltung und dem Hinweis, sich über „Passwort vergessen“ ein Passwort zu vergeben.</p>
<?php include APP_ROOT . '/templates/partials/errors.php'; ?>
  <form method="post" action="<?= h(url('/admin/benutzer')) ?>">
    <?= csrf_field() ?>
    <div class="cols">
      <div class="field">
        <label for="display_name">Name</label>
        <input id="display_name" name="display_name" type="text" value="<?= h($old['display_name'] ?? '') ?>" autocomplete="off" required>
      </div>
      <div class="field">
        <label for="email">E-Mail-Adresse</label>
        <input id="email" name="email" type="email" value="<?= h($old['email'] ?? '') ?>" autocomplete="off" autocapitalize="none" spellcheck="false" required>
        <p class="hint">Damit meldet sich der Benutzer an.</p>
      </div>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">Benutzer anlegen und einladen</button>
    </div>
  </form>
</section>
