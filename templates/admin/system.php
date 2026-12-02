<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/** @var list<array{0:string,1:string,2:string}> $checks */
defined('APP_ROOT') or exit;

$badge = ['ok' => ['badge-ok', 'OK'], 'warn' => ['badge-warn', 'Hinweis'], 'fail' => ['badge-fail', 'Fehler'], 'info' => ['badge-info', 'Info']];
?>
<h1>Systemprüfung</h1>

<div class="table-wrap">
  <table>
    <thead><tr><th>Prüfung</th><th>Ergebnis</th><th>Angabe</th></tr></thead>
    <tbody>
<?php foreach ($checks as [$label, $status, $note]): ?>
      <tr>
        <td><?= h($label) ?></td>
        <td><span class="badge <?= h($badge[$status][0] ?? '') ?>"><?= h($badge[$status][1] ?? $status) ?></span></td>
        <td class="wrap"><?= h($note) ?></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table>
</div>
