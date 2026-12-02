<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/** @var list<string> $errors */
defined('APP_ROOT') or exit;
if (!empty($errors)): ?>
<div class="flash flash-error" role="alert">
  <strong>Bitte prüfen:</strong>
  <ul>
<?php foreach ($errors as $error): ?>
    <li><?= h($error) ?></li>
<?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>
