<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var string $file
 * @var list<array<string,mixed>> $rows
 * @var array<string,int> $counts
 */
defined('APP_ROOT') or exit;

use App\Booking\Planner;

$badge = ['ready' => ['badge-ok', 'bereit'], 'conflict' => ['badge-fail', 'Konflikt'], 'error' => ['badge-fail', 'Fehler'], 'past' => ['badge-warn', 'Vergangenheit']];
?>
<h1>Import prüfen</h1>
<section class="card">
  <p>Datei <strong><?= h($file) ?></strong>: <?= count($rows) ?> Zeilen – <?= (int)$counts['ready'] ?> bereit, <?= (int)$counts['conflict'] ?> Konflikte, <?= (int)$counts['error'] ?> Fehler, <?= (int)$counts['past'] ?> in der Vergangenheit. <strong>Es wurde noch nichts gespeichert.</strong></p>
  <div class="table-wrap"><table>
    <thead><tr><th>Zeile</th><th>Buchung</th><th>Ressourcen</th><th>Status</th></tr></thead>
    <tbody>
<?php foreach ($rows as $r): [$cls, $label] = $badge[$r['status']]; ?>
      <tr>
        <td><?= (int)$r['line'] ?></td>
        <td><?php if ($r['start'] !== ''): ?><strong><?= h($r['purpose']) ?></strong><br><?= h(Planner::describe($r['start'], $r['end'], (bool)$r['all_day'], true)) ?><?php else: ?><?= h($r['purpose']) ?><?php endif; ?></td>
        <td><?= h(implode(', ', $r['resource_names'])) ?></td>
        <td><span class="badge <?= h($cls) ?>"><?= h($label) ?></span><?php if ($r['message'] !== ''): ?><div class="muted small"><?= h($r['message']) ?></div><?php endif; ?></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table></div>
<?php if ($counts['ready'] === 0): ?>
  <p>Es gibt nichts zu importieren. Bitte die Datei korrigieren und erneut hochladen.</p>
  <a class="btn" href="<?= h(url('/admin/import')) ?>">Andere Datei wählen</a>
<?php else: ?>
  <form method="post" action="<?= h(url('/admin/import/ausfuehren')) ?>" data-confirm="Jetzt importieren?">
    <?= csrf_field() ?>
<?php if ($counts['conflict'] > 0): ?>
    <fieldset class="field">
      <legend>Bei Konflikten</legend>
      <label class="check"><input type="radio" name="mode" value="skip" checked> Konfliktzeilen überspringen, den Rest importieren</label>
      <label class="check"><input type="radio" name="mode" value="abort"> alles abbrechen, wenn Konflikte vorhanden sind</label>
    </fieldset>
<?php endif; ?>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= (int)$counts['ready'] ?> Buchungen importieren</button>
      <a class="btn" href="<?= h(url('/admin/import')) ?>">Abbrechen</a>
    </div>
  </form>
<?php endif; ?>
</section>
