<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * Rahmen der Terminliste im iframe (kein JavaScript, keine Cookies).
 *
 * @var string $title
 * @var string $content
 * @var string $theme auto|light|dark
 */
defined('APP_ROOT') or exit;
?>
<!doctype html>
<html lang="de" data-theme="<?= h($theme) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= h($title) ?></title>
  <link rel="stylesheet" href="<?= h(asset('embed.css')) ?>">
  <link rel="stylesheet" href="<?= h(asset('events.css')) ?>">
</head>
<body>
<?= $content ?>
</body>
</html>
