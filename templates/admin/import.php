<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/** @var list<string> $errors */
defined('APP_ROOT') or exit;
?>
<h1>CSV-Import</h1>
<?php include APP_ROOT . '/templates/partials/errors.php'; ?>
<section class="card">
  <p>Mit dem Import übernehmen Sie bestehende Buchungen, z. B. aus Excel. Zuerst sehen Sie eine Vorschau; gespeichert wird erst nach Ihrer Bestätigung. Importierte Buchungen haben keinen Namen, keine E-Mail-Adresse und keinen Bearbeitungslink, es werden keine E-Mails versendet.</p>
  <form method="post" action="<?= h(url('/admin/import')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="field">
      <label for="csv">CSV-Datei (höchstens 1 MB, 500 Zeilen)</label>
      <input id="csv" name="csv" type="file" accept=".csv,text/csv,text/plain" required>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">Datei prüfen</button>
      <a class="btn" href="<?= h(url('/admin/import/vorlage')) ?>">Vorlage herunterladen</a>
    </div>
  </form>
</section>
<section class="card">
  <h2>Format</h2>
  <p>UTF-8 (auch Excel „CSV UTF-8“; Windows-1252 wird erkannt). Das Trennzeichen <code>;</code> oder <code>,</code> wird erkannt. Die erste Zeile enthält die Spaltenüberschriften.</p>
  <div class="table-wrap"><table>
    <thead><tr><th>Spalte</th><th>Pflicht</th><th>Inhalt</th></tr></thead>
    <tbody>
      <tr><td>Datum</td><td>ja</td><td><code>TT.MM.JJJJ</code> oder <code>JJJJ-MM-TT</code></td></tr>
      <tr><td>Beginn</td><td>ja</td><td><code>HH:MM</code> im 30-Minuten-Raster oder <code>ganztägig</code></td></tr>
      <tr><td>Ende</td><td>ja</td><td><code>HH:MM</code> im 30-Minuten-Raster, leer bei „ganztägig“</td></tr>
      <tr><td>Zweck</td><td>ja</td><td>höchstens 150 Zeichen</td></tr>
      <tr><td>Ressourcen</td><td>ja</td><td>eine oder mehrere, getrennt durch <code>+</code> (Kürzel oder Name)</td></tr>
      <tr><td>Enddatum</td><td>nein</td><td>nur bei mehrtägigen Buchungen</td></tr>
    </tbody>
  </table></div>
<pre class="code">Datum;Beginn;Ende;Zweck;Ressourcen
18.11.2026;19:00;21:30;Übungsdienst;Schulungsraum+LF 20
19.11.2026;ganztägig;;TÜV;MTW</pre>
  <p class="hint">Ressourcen werden ohne Beachtung der Groß-/Kleinschreibung zuerst über das Kürzel, dann über den Namen gefunden. Unbekannte oder deaktivierte Ressourcen machen die Zeile fehlerhaft. Jede Zeile ist eine Einzelbuchung; Wiederholungen stehen als einzelne Zeilen in der Datei.</p>
</section>
