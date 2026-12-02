<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/** @var list<string> $fail */
defined('APP_ROOT') or exit;
?>
<h1>Die Einrichtung kann noch nicht starten</h1>
<div class="flash flash-error" role="alert">
  <ul>
<?php foreach ($fail as $f): ?>
    <li><?= h($f) ?></li>
<?php endforeach; ?>
  </ul>
</div>
<p>Wenn das behoben ist, laden Sie diese Seite einfach neu.</p>
