<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * Rahmen des Einrichtungsdialogs.
 *
 * @var string $title
 * @var string $content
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
  <title><?= h($title) ?> – Ressourcenbuchung</title>
<?php include APP_ROOT . '/templates/partials/head-icons.php'; ?>
  <link rel="stylesheet" href="<?= h(asset('style.css')) ?>">
</head>
<body>
<header class="topbar">
  <div class="topbar-inner"><span class="brand">Ressourcenbuchung · Ersteinrichtung</span></div>
</header>
<main id="main" class="setup">
<?= $content ?>
</main>
</body>
</html>
