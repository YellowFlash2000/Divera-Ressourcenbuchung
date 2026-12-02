<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * Rahmen der Seiten für Nutzer (Buchung, Gesamtliste, Bearbeitungslink).
 *
 * @var string $title
 * @var string $content
 * @var string $unitName
 * @var string $publicNav buchen|alle|''
 * @var bool $canNavigate Sitzung vorhanden, Menü anzeigen
 * @var ?bool $canBook Sitzung erlaubt das Buchen (Menüpunkt „Neue Buchung“)
 * @var list<array{type:string,text:string}> $flashes
 */
defined('APP_ROOT') or exit;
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
  <link rel="stylesheet" href="<?= h(asset('events.css')) ?>">
  <script src="<?= h(asset('app.js')) ?>" defer></script>
</head>
<body class="public">
<a class="skip" href="#main">Zum Inhalt springen</a>
<header class="topbar">
  <div class="topbar-inner">
    <span class="brand"><?= h($unitName) ?> · Ressourcenbuchung</span>
<?php if ($canNavigate): ?>
    <nav aria-label="Menü">
      <ul class="nav">
<?php if (!empty($canBook)): ?>
        <li><a href="<?= h(url('/buchen')) ?>"<?= $publicNav === 'buchen' ? ' aria-current="page"' : '' ?>>Neue Buchung</a></li>
<?php endif; ?>
        <li><a href="<?= h(url('/alle')) ?>"<?= $publicNav === 'alle' ? ' aria-current="page"' : '' ?>>Alle Einträge</a></li>
      </ul>
    </nav>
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
