<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * @var array<string,string> $values
 * @var list<string> $errors
 * @var array<string,array{0:int,1:int,2:string,3?:bool}> $ints
 * @var string $currentEmail
 * @var array<string,mixed> $divera
 */
defined('APP_ROOT') or exit;

/** Zahlenfeld für eine Einstellung. */
$num = static function (string $key, string $hint = '') use ($values, $ints): void {
    [$min, $max, $label] = $ints[$key];
    $optional = $ints[$key][3] ?? false;
    ?>
      <div class="field">
        <label for="<?= h($key) ?>"><?= h($label) ?></label>
        <input id="<?= h($key) ?>" name="<?= h($key) ?>" type="number" inputmode="numeric" min="<?= (int)$min ?>" max="<?= (int)$max ?>" value="<?= h($values[$key]) ?>" class="input-short"<?= $optional ? '' : ' required' ?>>
        <p class="hint"><?= $optional ? 'Leer lassen = unbegrenzt. Sonst erlaubt: ' : 'Erlaubt: ' ?><?= (int)$min ?> bis <?= (int)$max ?>.<?= $hint !== '' ? ' ' . h($hint) : '' ?></p>
      </div>
    <?php
};
?>
<h1>Einstellungen</h1>

<?php include APP_ROOT . '/templates/partials/errors.php'; ?>

<form method="post" action="<?= h(url('/admin/einstellungen')) ?>" data-settings-form>
  <?= csrf_field() ?>

  <section class="card">
    <h2>Allgemein</h2>
    <div class="cols">
      <div class="field">
        <label for="unit_name">Name der Einheit</label>
        <input id="unit_name" name="unit_name" type="text" maxlength="80" value="<?= h($values['unit_name']) ?>" required>
        <p class="hint">Erscheint auf den Seiten und in E-Mails, z. B. „Freiwillige Feuerwehr Musterstadt“.</p>
      </div>
      <div class="field">
        <label for="theme_default">Farbschema der Terminliste</label>
        <select id="theme_default" name="theme_default">
          <option value="auto"<?= $values['theme_default'] === 'auto' ? ' selected' : '' ?>>Automatisch (folgt dem Gerät)</option>
          <option value="light"<?= $values['theme_default'] === 'light' ? ' selected' : '' ?>>Hell</option>
          <option value="dark"<?= $values['theme_default'] === 'dark' ? ' selected' : '' ?>>Dunkel</option>
        </select>
      </div>
    </div>
  </section>

  <section class="card">
    <h2>Terminliste (iframe)</h2>
    <div class="cols">
      <?php $num('list_weeks', 'So weit im Voraus (in Wochen) werden Einträge angezeigt; ohne Angabe alle künftigen Einträge.'); ?>
      <?php $num('list_max_entries', 'Ohne Angabe zeigt die Liste alle Einträge im Anzeigezeitraum; sonst führt „Alle Einträge anzeigen“ zu den übrigen.'); ?>
    </div>
  </section>

  <section class="card">
    <h2>Buchungsregeln für Nutzer</h2>
    <p class="hint">Für Admins gelten diese Grenzen nicht.</p>
    <div class="cols">
      <?php $num('max_duration_days'); ?>
      <?php $num('max_lead_months'); ?>
    </div>
    <div class="cols">
      <?php $num('booking_limit_mail', 'Schutz vor Missbrauch: Mehr Buchungen mit derselben E-Mail-Adresse werden in der Stunde abgelehnt. Eine Serie zählt als eine Buchung. Für viele Einzelbuchungen hintereinander (z. B. Jahresdienstplan) kurzzeitig erhöhen.'); ?>
      <?php $num('booking_limit_ip', 'Gilt für alle, die über denselben Internetanschluss buchen (z. B. alle im Feuerwehrhaus). Auch hier zählt eine Serie als eine Buchung.'); ?>
    </div>
  </section>

  <section class="card">
    <h2>Zugang und Sitzung</h2>
    <div class="cols">
      <?php $num('link_ttl_minutes', 'So lange ist ein aus Divera erzeugter Buchungslink gültig.'); ?>
      <?php $num('session_minutes', 'Dauer ohne Aktivität, nach der ein Nutzer neu über Divera einsteigen muss.'); ?>
    </div>
  </section>

  <section class="card">
    <h2>Aufbewahrung</h2>
    <div class="cols">
      <?php $num('retention_days', 'Danach werden Buchungen samt Name und E-Mail-Adresse gelöscht.'); ?>
      <?php $num('audit_retention_months', 'Mit 0 wird das Protokoll nie automatisch gekürzt (unbegrenzt).'); ?>
    </div>
  </section>

  <section class="card">
    <h2>Einbettung (Prüfung des Absenders)</h2>
    <div class="field">
      <label class="check"><input type="checkbox" name="embed_check" value="1"<?= $values['embed_check'] === '1' ? ' checked' : '' ?>> Embed-Prüfung einschalten</label>
      <p class="hint">Eingeschaltet wird die Terminliste nur ausgeliefert, wenn sie in einem iframe auf einer der erlaubten Seiten läuft. Ausgeschaltet genügt der geheime Link, dann lässt sich die Anwendung auch außerhalb von Divera nutzen. Die Prüfung ist eine Hürde, kein vollwertiger Schutz.</p>
    </div>
    <div class="field">
      <label for="embed_hosts">Erlaubte Absender (ein Host pro Zeile)</label>
      <textarea id="embed_hosts" name="embed_hosts" rows="3" spellcheck="false" autocapitalize="none"><?= h($values['embed_hosts']) ?></textarea>
      <p class="hint">Standard: <code>app.divera247.com</code>. Platzhalter am Anfang sind möglich, z. B. <code>*.beispiel.de</code>. Adressen werden auf den Host gekürzt.</p>
    </div>
  </section>

  <section class="card">
    <h2>E-Mail-Versand</h2>
    <p class="hint">Ohne SMTP-Server wird die einfache PHP-Funktion <code>mail()</code> verwendet, die auf vielen Webspaces im Spam-Ordner landet. Empfohlen sind die SMTP-Daten eines Postfachs Ihrer Domain.</p>
    <div class="cols">
      <div class="field">
        <label for="smtp_host">SMTP-Server</label>
        <input id="smtp_host" name="smtp_host" type="text" value="<?= h($values['smtp_host']) ?>" spellcheck="false" autocapitalize="none" placeholder="z. B. smtp.beispiel.de">
      </div>
      <div class="field">
        <label for="smtp_port">Port</label>
        <input id="smtp_port" name="smtp_port" type="text" inputmode="numeric" value="<?= h($values['smtp_port']) ?>" class="input-short">
      </div>
      <div class="field">
        <label for="smtp_encryption">Verschlüsselung</label>
        <select id="smtp_encryption" name="smtp_encryption">
          <option value="starttls"<?= $values['smtp_encryption'] === 'starttls' ? ' selected' : '' ?>>STARTTLS (Port 587)</option>
          <option value="ssl"<?= $values['smtp_encryption'] === 'ssl' ? ' selected' : '' ?>>SSL/TLS (Port 465)</option>
          <option value="none"<?= $values['smtp_encryption'] === 'none' ? ' selected' : '' ?>>keine (nur im internen Netz)</option>
        </select>
      </div>
      <div class="field">
        <label for="smtp_user">Benutzername</label>
        <input id="smtp_user" name="smtp_user" type="text" value="<?= h($values['smtp_user']) ?>" autocomplete="off" spellcheck="false" autocapitalize="none">
      </div>
      <div class="field">
        <label for="smtp_password">Passwort</label>
        <input id="smtp_password" name="smtp_password" type="password" autocomplete="new-password" placeholder="<?= $values['smtp_password'] !== '' ? '(gespeichert, leer lassen = unverändert)' : '' ?>">
<?php if ($values['smtp_password'] !== ''): ?>
        <label class="check check-small"><input type="checkbox" name="smtp_password_clear" value="1"> Gespeichertes Passwort entfernen</label>
<?php endif; ?>
        <p class="hint">Wird verschlüsselt in der Datenbank gespeichert; der Schlüssel liegt in <code>storage/config.php</code>.</p>
      </div>
      <div class="field">
        <label class="check"><input type="checkbox" name="smtp_verify" value="1"<?= $values['smtp_verify'] === '1' ? ' checked' : '' ?>> Zertifikat des Mailservers prüfen</label>
        <p class="hint">Nur bei Zertifikatsfehlern eines vertrauten Servers abschalten.</p>
      </div>
      <div class="field">
        <label for="mail_from_address">Absenderadresse</label>
        <input id="mail_from_address" name="mail_from_address" type="email" maxlength="190" value="<?= h($values['mail_from_address']) ?>" autocapitalize="none" spellcheck="false" required>
        <p class="hint">Am besten eine Adresse der eigenen Domain, passend zum SMTP-Postfach.</p>
      </div>
      <div class="field">
        <label for="mail_from_name">Absendername</label>
        <input id="mail_from_name" name="mail_from_name" type="text" maxlength="100" value="<?= h($values['mail_from_name']) ?>">
        <p class="hint">z. B. „Feuerwehr Musterstadt“. Leer lassen, um nur die Adresse zu zeigen.</p>
      </div>
    </div>
    <div class="test-block">
      <h3 id="testmail">E-Mail-Versand testen</h3>
      <p class="hint">Sendet eine Testnachricht an Ihre eigene Adresse (<?= h($currentEmail) ?>) und verwendet dabei die <strong>gespeicherten</strong> Einstellungen. Änderungen bitte <strong>vorher speichern</strong>.</p>
      <div class="flash flash-warn" role="alert" data-unsaved-msg hidden>Es gibt ungespeicherte Änderungen. Bitte speichern Sie die Einstellungen zuerst (Schaltfläche „Einstellungen speichern“ unten), sonst wird noch mit den alten Werten getestet.</div>
      <div class="form-actions">
        <button class="btn" type="submit" form="form-testmail" data-test-button aria-describedby="testmail">Testnachricht senden</button>
      </div>
    </div>
  </section>

  <section class="card" aria-labelledby="divera-h">
    <h2 id="divera-h">Divera-Termine</h2>
    <p class="hint">Holt die Termine aus Divera 24/7, zeigt sie zwischen den Buchungen und erlaubt es, Ressourcen zu einem Divera-Termin zu buchen. Welche Termine geliefert werden, bestimmt der Divera-Benutzer, zu dem der Zugangsschlüssel gehört. Dafür wird ein <strong>Monitor-Benutzer</strong> in Divera benötigt (kein normaler Benutzer); sein Autologin-Token wird hier eingetragen. Empfohlen: ein eigener Monitor-Benutzer nur für diese Übertragung, nur mit Berechtigung zum Einsehen der Termine. Als privat eingestellte Termine liefert Divera nie. Es werden nur Titel, Ort, Beginn und Ende (und auf Wunsch der Beschreibungstext) übernommen, keine Personendaten.</p>
    <div class="field">
      <label class="check"><input type="checkbox" name="divera_enabled" value="1"<?= $values['divera_enabled'] === '1' ? ' checked' : '' ?>> Divera-Termine abrufen</label>
    </div>
    <div class="field">
      <label for="divera_host">Divera-Server</label>
      <input id="divera_host" name="divera_host" type="text" value="<?= h($values['divera_host']) ?>" spellcheck="false" autocapitalize="none" maxlength="100">
      <p class="hint">Nur Adressen von <code>divera247.com</code>. Standard: <code>app.divera247.com</code>.</p>
    </div>
    <div class="field">
      <label for="divera_key">Zugangsschlüssel (Autologin-Token des Monitor-Benutzers)</label>
      <input id="divera_key" name="divera_key" type="password" autocomplete="new-password" spellcheck="false" autocapitalize="none" placeholder="<?= $values['divera_key'] !== '' ? '(gespeichert, leer lassen = unverändert)' : '' ?>">
      <p class="hint">Der Schlüssel wird verschlüsselt gespeichert und nie wieder angezeigt.</p>
<?php if ($values['divera_key'] !== ''): ?>
      <label class="check check-small"><input type="checkbox" name="divera_key_clear" value="1"> Gespeicherten Schlüssel entfernen</label>
<?php endif; ?>
    </div>
    <div class="field">
      <label class="check"><input type="checkbox" name="divera_show_all" value="1"<?= $values['divera_show_all'] === '1' ? ' checked' : '' ?>> Divera-Termine in der Gesamtliste anzeigen</label>
      <p class="hint">In der Terminliste für Divera (iframe) entscheidet der Link, den Sie unter „Links“ erzeugen.</p>
    </div>
    <div class="field">
      <label class="check"><input type="checkbox" name="divera_show_text" value="1"<?= $values['divera_show_text'] === '1' ? ' checked' : '' ?>> Beschreibungstext der Divera-Termine anzeigen</label>
      <p class="hint">Aus: Der Text wird weder gespeichert noch angezeigt. Beschreibungen können Namen oder Einsatzdetails enthalten. Bitte nur einschalten, wenn die Liste dafür geeignet ist.</p>
    </div>
    <div class="field">
      <label for="divera_on_delete">Wird ein Divera-Termin in Divera gelöscht, …</label>
      <select id="divera_on_delete" name="divera_on_delete">
        <option value="keep"<?= $values['divera_on_delete'] !== 'delete' ? ' selected' : '' ?>>bleiben die Ressourcenbuchungen dazu bestehen (Hinweis in der Liste unter „Buchungen“)</option>
        <option value="delete"<?= $values['divera_on_delete'] === 'delete' ? ' selected' : '' ?>>werden die Ressourcenbuchungen dazu automatisch gelöscht und die Ersteller per E-Mail informiert</option>
      </select>
      <p class="hint">Gilt nur für Termine, die noch nicht begonnen haben und die beim Abruf aus Divera verschwinden (gelöscht, archiviert oder für den Divera-Benutzer nicht mehr sichtbar). Bereits begonnene Buchungen und vergangene Divera-Termine bleiben immer bestehen. Ist die Antwort von Divera leer oder fehlen auf einmal sehr viele Termine, wird aus Sicherheitsgründen nichts gelöscht.</p>
    </div>
    <?php $num('divera_cache_minutes', 'So lange bleiben abgerufene Termine gültig, bevor im Hintergrund neu abgerufen wird.'); ?>
<?php if (!empty($divera)): ?>
    <p class="hint">Letzter erfolgreicher Abruf: <?= $divera['lastOk'] !== '' ? h(\App\Time::fmt($divera['lastOk'], 'd.m.Y H:i')) . ' Uhr' : 'noch keiner' ?>, gespeicherte Termine: <?= (int)$divera['stored'] ?>.<?= $divera['error'] !== '' ? ' Letzter Fehler: ' . h($divera['error']) : '' ?></p>
<?php endif; ?>
    <div class="test-block">
      <h3 id="divera-test">Divera-Verbindung testen</h3>
      <p class="hint">Ruft Divera mit den <strong>gespeicherten</strong> Einstellungen ab und zeigt Dauer und Zahl der Termine; dabei wird auch der Zwischenspeicher aktualisiert. Der Zugangsschlüssel wird nirgends angezeigt. Änderungen bitte <strong>vorher speichern</strong>.</p>
      <div class="flash flash-warn" role="alert" data-unsaved-msg hidden>Es gibt ungespeicherte Änderungen. Bitte speichern Sie die Einstellungen zuerst (Schaltfläche „Einstellungen speichern“ unten), sonst wird noch mit den alten Werten getestet.</div>
      <div class="form-actions">
        <button class="btn" type="submit" form="form-divera-test" data-test-button aria-describedby="divera-test"<?= empty($divera['ready']) ? ' disabled' : '' ?>>Verbindung testen</button>
      </div>
<?php if (empty($divera['ready'])): ?>
      <p class="hint">Der Test ist erst möglich, wenn die Divera-Anbindung eingeschaltet, der Zugangsschlüssel eingetragen und gespeichert ist.</p>
<?php endif; ?>
    </div>
  </section>

  <div class="form-actions">
    <button class="btn btn-primary" type="submit">Einstellungen speichern</button>
  </div>
</form>

<?php /* Die Test-Schaltflächen stehen in den Kästen oben und gehören über das Attribut form zu diesen kleinen Formularen. */ ?>
<form id="form-testmail" method="post" action="<?= h(url('/admin/einstellungen/testmail')) ?>">
  <?= csrf_field() ?>
</form>
<form id="form-divera-test" method="post" action="<?= h(url('/admin/einstellungen/divera-test')) ?>">
  <?= csrf_field() ?>
</form>
