<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/** @var string $title @var string $message */
defined('APP_ROOT') or exit;
?>
<section class="card card-narrow">
  <h1><?= h($title) ?></h1>
  <p><?= h($message) ?></p>
</section>
