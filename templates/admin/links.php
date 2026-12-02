<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var string $key
 * @var array<string,array<string,string>> $urls
 * @var bool $diveraReady
 * @var bool $check
 * @var list<string> $hosts
 * @var list<array<string,mixed>> $log
 */
defined('APP_ROOT') or exit;

use App\Time;

$reasons = ['kein_iframe' => 'nicht als iframe geladen', 'kein_referer' => 'kein Absender (Referer)', 'absender_nicht_erlaubt' => 'Absender nicht erlaubt'];
?>
<h1>Links</h1>

<section class="card">
  <h2>Adresse der Terminliste (iframe)</h2>
  <p>Diese Adresse tragen Sie in Divera als eingebettete Seite (iframe) ein. Der Schlüssel in der Adresse ist geheim: Wer die Adresse kennt, sieht die Terminliste.</p>
  <p>Über die Optionen über jeder Adresse legen Sie fest, wie die Liste aussieht und was man mit ihr tun kann. Die Optionen wirken auf die Adresse im Textfeld darunter und auf „URL kopieren“.</p>
  <ul>
    <li><strong>Ansicht:</strong> <em>Liste</em> (<code>view=list</code>, Standard) zeigt kompakte Zeilen wie die Divera-Terminliste, <em>Kacheln</em> (<code>view=tile</code>) zeigt jeden Termin als Kachel.</li>
    <li><strong>Buchen möglich</strong> (<code>buchen=1</code>): Unter der Liste erscheint der Button „Ressource buchen“, und bei Divera-Terminen ohne Ressourcenbuchung führt ein Klick auf den Titel zum Buchen. Auch die Seite „Alle Einträge“, zu der der Link unter der Liste führt, erlaubt dann das Buchen. Ohne die Option (<code>buchen=0</code>, oder wenn <code>buchen=1</code> fehlt) lassen sich die Einträge nur ansehen; die Buchungsseiten sind dann gesperrt. Das trennt Adressen für „nur Info“ und „mit Buchen“; es ist kein Schutz gegen Personen, die die Adresse kennen und sie selbst ändern.</li>
<?php if ($diveraReady): ?>
    <li><strong>Divera-Termine ohne Ressourcenbuchung anzeigen</strong> (<code>divera=1</code>): Die Liste zeigt zusätzlich die Divera-Termine, zu denen noch keine Ressource gebucht ist. Ohne die Option erscheinen nur Buchungen. Divera-Termine mit gebuchten Ressourcen erscheinen immer nur als Buchung mit dem Kasten „Divera“.</li>
<?php endif; ?>
  </ul>
<?php $i = 0; foreach ($urls as $label => $variant): $i++; $first = $variant['b1d0vl']; ?>
  <div class="field url-group" data-url-group>
    <div class="url-title" id="urlt<?= $i ?>"><?= h($label) ?></div>
    <div class="url-options" role="group" aria-labelledby="urlt<?= $i ?>">
      <label class="check-inline"><input type="radio" name="view<?= $i ?>" value="l" checked data-url-toggle="url<?= $i ?>" data-view> Liste</label>
      <label class="check-inline"><input type="radio" name="view<?= $i ?>" value="t" data-url-toggle="url<?= $i ?>" data-view> Kacheln</label>
      <label class="check-inline"><input type="checkbox" checked data-url-toggle="url<?= $i ?>" data-btn="1"> Buchen möglich</label>
<?php if ($diveraReady): ?>
      <label class="check-inline"><input type="checkbox" data-url-toggle="url<?= $i ?>" data-div="1"> Divera-Termine ohne Ressourcenbuchung anzeigen</label>
<?php endif; ?>
    </div>
    <label class="visually-hidden" for="url<?= $i ?>">Adresse: <?= h($label) ?></label>
    <input id="url<?= $i ?>" class="url-input" type="text" readonly value="<?= h($first) ?>"<?php foreach ($variant as $vk => $vu): ?> data-<?= h($vk) ?>="<?= h($vu) ?>"<?php endforeach; ?>>
    <div class="url-actions"><button class="btn" type="button" data-copy="url<?= $i ?>">URL kopieren</button></div>
  </div>
<?php endforeach; ?>
  <div class="field">
    <label for="key">Nur der Schlüssel</label>
    <input id="key" class="url-input" type="text" readonly value="<?= h($key) ?>">
    <div class="url-actions"><button class="btn" type="button" data-copy="key">Schlüssel kopieren</button></div>
  </div>
  <p class="hint">Die Seite lädt sich in Divera etwa jede Minute neu. Der Divera-Monitor muss dafür automatisch neu laden, siehe README.</p>
</section>

<section class="card">
  <h2>Neuen Schlüssel erzeugen</h2>
  <p>Der bisherige Schlüssel wird <strong>sofort ungültig</strong>. Die neue Adresse muss danach in Divera neu eingetragen werden. Sinnvoll, wenn die Adresse an Unbefugte geraten ist.</p>
  <form method="post" action="<?= h(url('/admin/links/schluessel')) ?>" data-confirm="Neuen Schlüssel erzeugen? Die bisherige Adresse funktioniert dann sofort nicht mehr.">
    <?= csrf_field() ?>
    <button class="btn btn-danger" type="submit">Neuen Schlüssel erzeugen</button>
  </form>
</section>

<section class="card">
  <h2>Embed-Prüfung</h2>
  <p>Die Prüfung ist <strong><?= $check ? 'eingeschaltet' : 'ausgeschaltet' ?></strong> (Einstellungen). <?php if ($check): ?>Erlaubte Absender: <?= h(implode(', ', $hosts)) ?>.<?php else: ?>Die Liste funktioniert mit dem Schlüssel auch direkt im Browser.<?php endif; ?></p>
<?php if ($check): ?>
  <h3>Zuletzt abgelehnte Aufrufe</h3>
<?php if ($log === []): ?>
  <p class="muted">Keine abgelehnten Aufrufe. Wird die Liste in Divera nicht angezeigt, erscheint die Ursache hier (höchstens ein Eintrag pro Minute, 30 Tage lang gespeichert).</p>
<?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Zeit</th><th>Grund</th><th>Absender</th><th class="hide-sm">Sec-Fetch-Dest</th><th class="hide-sm">Browser</th></tr></thead>
    <tbody>
<?php foreach ($log as $e): ?>
      <tr>
        <td><?= h(Time::fmt((string)$e['created_at'])) ?></td>
        <td><?= h($reasons[$e['reason']] ?? $e['reason']) ?></td>
        <td><?= h($e['referer_host'] ?: '–') ?></td>
        <td class="hide-sm"><?= h($e['fetch_dest'] ?: '–') ?></td>
        <td class="hide-sm small"><?= h($e['user_agent'] ?: '–') ?></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table></div>
<?php endif; ?>
<?php endif; ?>
</section>
