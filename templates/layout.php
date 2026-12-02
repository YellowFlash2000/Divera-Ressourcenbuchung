<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * Rahmen des Verwaltungsbereichs.
 *
 * @var string $title
 * @var string $content
 * @var string $unitName
 * @var string $nav
 * @var ?array $user
 * @var list<array{type:string,text:string}> $flashes
 */
defined('APP_ROOT') or exit;

$items = [
    'dashboard' => ['/admin', 'Übersicht'],
    'bookings'  => ['/admin/buchungen', 'Buchungen'],
    'resources' => ['/admin/ressourcen', 'Ressourcen'],
    'links'     => ['/admin/links', 'Links'],
    'users'     => ['/admin/benutzer', 'Benutzer'],
    'settings'  => ['/admin/einstellungen', 'Einstellungen'],
    'system'    => ['/admin/system', 'System'],
    'audit'     => ['/admin/protokoll', 'Protokoll'],
];
?>
<!doctype html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="color-scheme" content="light dark">
  <title><?= h($title) ?> – <?= h($unitName) ?></title>
<?php include APP_ROOT . '/templates/partials/head-icons.php'; ?>
  <link rel="stylesheet" href="<?= h(asset('style.css')) ?>">
  <script src="<?= h(asset('app.js')) ?>" defer></script>
</head>
<body>
<a class="skip" href="#main">Zum Inhalt springen</a>
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand" href="<?= h(url('/admin')) ?>"><?= h($unitName) ?> · Ressourcenbuchung</a>
<?php if ($user): ?>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="menu" data-nav-toggle>Menü</button>
    <div class="topbar-menu" id="menu">
      <nav aria-label="Hauptmenü">
        <ul class="nav">
<?php foreach ($items as $key => [$path, $label]): ?>
          <li><a href="<?= h(url($path)) ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?= h($label) ?></a></li>
<?php endforeach; ?>
        </ul>
      </nav>
      <div class="userbox">
        <a href="<?= h(url('/admin/passwort')) ?>" title="Passwort ändern"><?= h($user['display_name']) ?></a>
        <form class="inline" method="post" action="<?= h(url('/admin/logout')) ?>">
          <?= csrf_field() ?>
          <button class="btn btn-small" type="submit">Abmelden</button>
        </form>
      </div>
    </div>
<?php endif; ?>
  </div>
</header>
<main id="main">
<?php foreach ($flashes as $flash): ?>
  <div class="flash flash-<?= h($flash['type']) ?>" role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>"><?= h($flash['text']) ?></div>
<?php endforeach; ?>
<?= $content ?>
</main>
</body>
</html>
