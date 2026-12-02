<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/** @var array{aborted:bool,created:int,conflicts:int,errors:int,past:int} $res @var string $file */
defined('APP_ROOT') or exit;
?>
<h1>Importergebnis</h1>
<section class="card">
<?php if ($res['aborted']): ?>
  <p class="flash flash-warn">Der Import wurde abgebrochen, weil <?= (int)$res['conflicts'] ?> Konflikt(e) vorhanden sind. Es wurde nichts gespeichert.</p>
<?php else: ?>
  <p class="flash flash-ok"><?= (int)$res['created'] ?> Buchungen wurden angelegt.</p>
  <ul>
    <li><?= (int)$res['conflicts'] ?> Zeilen wegen Konflikten übersprungen</li>
    <li><?= (int)$res['errors'] ?> fehlerhafte Zeilen übersprungen</li>
    <li><?= (int)$res['past'] ?> Zeilen in der Vergangenheit übersprungen</li>
  </ul>
<?php endif; ?>
  <div class="form-actions">
    <a class="btn btn-primary" href="<?= h(url('/admin/buchungen')) ?>">Zu den Buchungen</a>
    <a class="btn" href="<?= h(url('/admin/import')) ?>">Weitere Datei importieren</a>
  </div>
</section>
