<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/** @var int $count */ defined('APP_ROOT') or exit; ?>
<section class="card card-narrow">
  <h1>Buchungen gelöscht</h1>
  <p><?= (int)$count === 1 ? 'Die Buchung wurde' : 'Die ' . (int)$count . ' Buchungen wurden' ?> gelöscht. Ihr Name und Ihre E-Mail-Adresse wurden dabei ebenfalls entfernt. Der Link ist nun nicht mehr gültig.</p>
</section>
