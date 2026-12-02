<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/** @var array<string,mixed> $r */
defined('APP_ROOT') or exit;
?>
<h1>Einrichtung abgeschlossen</h1>

<?php foreach ($r['warnings'] as $w): ?>
<div class="flash flash-warn" role="status"><?= h($w) ?></div>
<?php endforeach; ?>

<?php if (!$r['configWritten']): ?>
<section class="card secret">
  <h2>Noch zu tun: Konfigurationsdatei anlegen</h2>
  <p>Legen Sie auf dem Webspace die Datei <code>storage/config.php</code> mit genau diesem Inhalt an. Er wird nur jetzt angezeigt und enthält Zugangsdaten.
     Solange die Datei fehlt, erscheint der Einrichtungsdialog erneut; die Datenbank ist bereits eingerichtet (dann „Vorhandene Installation übernehmen“ wählen).</p>
  <pre class="config-text"><?= h((string)$r['configText']) ?></pre>
</section>
<?php endif; ?>

<section class="card">
  <h2>Was wurde eingerichtet?</h2>
  <ul>
<?php if ($r['adopted']): ?>
    <li>Vorhandene Installation übernommen (Präfix <code><?= h($r['prefix']) ?></code>); die Konfigurationsdatei wurde neu erstellt. Bestehende Benutzer und Daten sind unverändert.</li>
<?php else: ?>
    <li>Datenbanktabellen angelegt<?= $r['prefix'] !== '' ? ' (Präfix <code>' . h($r['prefix']) . '</code>)' : '' ?>.</li>
    <li>Erster Administrator <strong><?= h($r['adminEmail']) ?></strong> angelegt (Anmeldung mit E-Mail-Adresse und Passwort).</li>
<?php if (!empty($r['testMail']) && $r['testMail']['ok']): ?>
    <li>Testnachricht an <?= h($r['testMail']['to']) ?> verschickt. Bitte prüfen, ob sie ankommt (auch im Spam-Ordner).</li>
<?php endif; ?>
<?php endif; ?>
<?php if ($r['configWritten']): ?>
    <li>Konfigurationsdatei <code>storage/config.php</code> geschrieben. Der Einrichtungsdialog ist damit gesperrt.</li>
<?php endif; ?>
  </ul>
  <div class="form-actions">
    <a class="btn btn-primary" href="<?= h((string)$r['loginUrl']) ?>">Zur Anmeldung</a>
  </div>
</section>

<section class="card">
  <h2>Nächste Schritte</h2>
  <ol>
    <li>Anmelden und unter <em>Ressourcen</em> die Räume und Fahrzeuge anlegen.</li>
    <li>Unter <em>Links</em> die Adresse der Terminliste kopieren und in Divera als eingebettete Seite (iframe) eintragen. Den Divera-Monitor bzw. das Dashboard so einstellen, dass es regelmäßig automatisch neu lädt (siehe README).</li>
    <li>Unter <em>Einstellungen</em> den E-Mail-Versand mit „Testnachricht senden“ prüfen, unter <em>System</em> die Prüfungen ansehen.</li>
    <li>Zeigt die Anmeldeseite einen Fehler 404, funktionieren die schönen Adressen auf Ihrem Server nicht:
        in <code>storage/config.php</code> <code>'pretty_urls' =&gt; false</code> setzen (siehe README).</li>
  </ol>
</section>
