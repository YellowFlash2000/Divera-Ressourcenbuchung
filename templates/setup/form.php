<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * Einrichtungsformular.
 *
 * @var array<string,string> $v        Formularwerte (Kennwörter sind immer leer)
 * @var list<string>         $errors
 * @var bool                 $offerAdopt
 * @var list<string>         $notices
 */
defined('APP_ROOT') or exit;

$val = static fn(string $k): string => h($v[$k] ?? '');
$sel = static fn(string $k, string $x): string => ($v[$k] ?? '') === $x ? ' selected' : '';
?>
<h1>Ersteinrichtung</h1>
<p class="lead">Willkommen! Die Anwendung ist hochgeladen, aber noch nicht eingerichtet. Mit diesem Dialog legen Sie die Datenbank,
   den ersten Administrator und die wichtigsten Einstellungen fest. Alles Weitere lässt sich später im Verwaltungsbereich ändern.</p>

<?php foreach ($notices as $n): ?>
<div class="flash flash-warn" role="status"><?= h($n) ?></div>
<?php endforeach; ?>

<?php if ($errors): ?>
<div class="flash flash-error" role="alert">
  <strong>Die Einrichtung wurde noch nicht durchgeführt:</strong>
  <ul>
<?php foreach ($errors as $e): ?>
    <li><?= h($e) ?></li>
<?php endforeach; ?>
  </ul>
  <p class="hint">Aus Sicherheitsgründen müssen die Kennwörter erneut eingegeben werden.</p>
</div>
<?php endif; ?>

<form method="post" action="" autocomplete="off" novalidate>

  <section class="card">
    <h2><span class="step">1</span> Einrichtungscode</h2>
    <p class="hint">Damit nur Berechtigte die Einrichtung durchführen, legt die Anwendung die Datei <code>storage/setup-code.php</code> an.
       Öffnen Sie diese per FTP oder im Dateimanager des Hosters mit einem Texteditor; in der zweiten Zeile steht der Code (12 Zeichen).</p>
    <div class="field">
      <label for="code">Einrichtungscode</label>
      <input type="text" id="code" name="code" value="<?= $val('code') ?>" class="input-short" maxlength="12" autocapitalize="off" spellcheck="false" required>
    </div>
  </section>

  <section class="card">
    <h2><span class="step">2</span> Einheit und Adresse</h2>
    <div class="field">
      <label for="unit_name">Name der Einheit</label>
      <input type="text" id="unit_name" name="unit_name" value="<?= $val('unit_name') ?>" maxlength="100" placeholder="z. B. Freiwillige Feuerwehr Musterstadt" required>
      <p class="hint">Erscheint in der Kopfzeile und in E-Mails.</p>
    </div>
    <div class="field">
      <label for="base_url">Adresse der Anwendung</label>
      <input type="text" id="base_url" name="base_url" value="<?= $val('base_url') ?>" inputmode="url" spellcheck="false" required>
      <p class="hint">Mit <code>https://</code> und abschließendem Schrägstrich. Der Vorschlag wurde aus dem aktuellen Aufruf ermittelt – bitte prüfen.
         Empfohlen ist eine eigene Subdomain (z. B. <code>buchung.beispiel.de</code>), ein Unterverzeichnis funktioniert aber ebenso.</p>
    </div>
    <div class="field">
      <label class="check"><input type="checkbox" name="pretty_urls" value="1"<?= ($v['pretty_urls'] ?? '') === '1' ? ' checked' : '' ?>> Schöne Adressen verwenden (<code>/admin/login</code>)</label>
      <p class="hint">Benötigt Apache mit <code>mod_rewrite</code> (Normalfall). Ohne Haken lauten die Adressen <code>index.php?r=/admin/login</code>.</p>
    </div>
  </section>

  <section class="card">
    <h2><span class="step">3</span> Datenbank</h2>

    <p class="hint">Die Datenbank muss beim Hoster schon angelegt sein (im Kundenmenü des Webspace-Pakets). Tragen Sie ihre Zugangsdaten ein.</p>
    <div class="cols">
      <div class="field">
        <label for="db_name">Datenbankname</label>
        <input type="text" id="db_name" name="db_name" value="<?= $val('db_name') ?>" spellcheck="false">
      </div>
      <div class="field">
        <label for="db_user">Datenbankbenutzer</label>
        <input type="text" id="db_user" name="db_user" value="<?= $val('db_user') ?>" spellcheck="false" autocomplete="off">
      </div>
      <div class="field">
        <label for="db_password">Kennwort</label>
        <input type="password" id="db_password" name="db_password" autocomplete="new-password">
      </div>
    </div>

    <h3>Server und Tabellen</h3>
    <div class="cols">
      <div class="field">
        <label for="db_host">Datenbankserver</label>
        <input type="text" id="db_host" name="db_host" value="<?= $val('db_host') ?>" spellcheck="false">
        <p class="hint">Meist <code>localhost</code>; manche Hoster nennen einen eigenen Servernamen.</p>
      </div>
      <div class="field">
        <label for="db_port">Port</label>
        <input type="text" id="db_port" name="db_port" value="<?= $val('db_port') ?>" class="input-short" inputmode="numeric">
      </div>
      <div class="field">
        <label for="db_prefix">Tabellenpräfix (optional)</label>
        <input type="text" id="db_prefix" name="db_prefix" value="<?= $val('db_prefix') ?>" class="input-short" maxlength="20" spellcheck="false">
        <p class="hint">Wird jedem Tabellennamen vorangestellt, z. B. <code>rb_users</code>. Nützlich, wenn die Datenbank noch andere Anwendungen enthält. Leer lassen für Tabellen ohne Präfix.</p>
      </div>
    </div>

<?php if ($offerAdopt || ($v['adopt'] ?? '') === '1'): ?>
    <div class="field adopt">
      <label class="check"><input type="checkbox" name="adopt" value="1"<?= ($v['adopt'] ?? '') === '1' ? ' checked' : '' ?>> Vorhandene Installation übernehmen</label>
      <p class="hint">Die Datenbank enthält unter diesem Präfix bereits Tabellen und Benutzer (z. B. weil <code>storage/config.php</code> verloren ging).
         Es werden dann keine Daten verändert und kein neuer Administrator angelegt; nur die Konfigurationsdatei wird neu geschrieben.
         Die Angaben zum Administrator unten werden ignoriert.</p>
    </div>
<?php endif; ?>
  </section>

  <section class="card">
    <h2><span class="step">4</span> Erster Administrator</h2>
    <p class="hint">Zur Anmeldung genügen E-Mail-Adresse und Passwort. Weitere gleichberechtigte Administratoren lassen sich später im Verwaltungsbereich anlegen; sie vergeben ihr Passwort selbst über „Passwort vergessen“.</p>
    <div class="cols">
      <div class="field">
        <label for="admin_display">Name</label>
        <input id="admin_display" name="admin_display" type="text" value="<?= $val('admin_display') ?>" maxlength="100" autocomplete="off">
      </div>
      <div class="field">
        <label for="admin_email">E-Mail-Adresse</label>
        <input id="admin_email" name="admin_email" type="email" value="<?= $val('admin_email') ?>" maxlength="190" autocapitalize="none" spellcheck="false" autocomplete="off">
        <p class="hint">Damit melden Sie sich an. Die Testnachricht am Ende geht an diese Adresse.</p>
      </div>
      <div class="field">
        <label for="admin_password">Kennwort</label>
        <input type="password" id="admin_password" name="admin_password" autocomplete="new-password">
        <p class="hint">Mindestens 10 Zeichen.</p>
      </div>
      <div class="field">
        <label for="admin_password2">Kennwort wiederholen</label>
        <input type="password" id="admin_password2" name="admin_password2" autocomplete="new-password">
      </div>
    </div>
  </section>

  <section class="card">
    <h2><span class="step">5</span> E-Mail-Versand</h2>
    <p class="hint">Ohne SMTP-Server wird die einfache PHP-Funktion <code>mail()</code> verwendet, die auf vielen Webspaces im Spam-Ordner landet. Empfohlen sind die SMTP-Daten eines Postfachs Ihrer Domain.
       Einladungen neuer Benutzer und „Passwort vergessen“ laufen über E-Mail; am Ende der Einrichtung geht deshalb eine Testnachricht an den Administrator.</p>
    <div class="cols">
      <div class="field">
        <label for="smtp_host">SMTP-Server</label>
        <input type="text" id="smtp_host" name="smtp_host" value="<?= $val('smtp_host') ?>" spellcheck="false" autocapitalize="none" placeholder="z. B. smtp.beispiel.de">
      </div>
      <div class="field">
        <label for="smtp_port">Port</label>
        <input type="text" id="smtp_port" name="smtp_port" value="<?= $val('smtp_port') ?>" class="input-short" inputmode="numeric">
      </div>
      <div class="field">
        <label for="smtp_encryption">Verschlüsselung</label>
        <select id="smtp_encryption" name="smtp_encryption">
          <option value="starttls"<?= $sel('smtp_encryption', 'starttls') ?>>STARTTLS (Port 587)</option>
          <option value="ssl"<?= $sel('smtp_encryption', 'ssl') ?>>SSL/TLS (Port 465)</option>
          <option value="none"<?= $sel('smtp_encryption', 'none') ?>>keine (nur internes Netz)</option>
        </select>
      </div>
      <div class="field">
        <label for="smtp_user">Benutzername</label>
        <input type="text" id="smtp_user" name="smtp_user" value="<?= $val('smtp_user') ?>" spellcheck="false" autocapitalize="none" autocomplete="off">
      </div>
      <div class="field">
        <label for="smtp_password">Passwort</label>
        <input type="password" id="smtp_password" name="smtp_password" autocomplete="new-password">
      </div>
      <div class="field">
        <label class="check"><input type="checkbox" name="smtp_verify" value="1"<?= ($v['smtp_verify'] ?? '') === '1' ? ' checked' : '' ?>> Zertifikat des Mailservers prüfen</label>
      </div>
      <div class="field">
        <label for="mail_from_address">Absenderadresse</label>
        <input type="email" id="mail_from_address" name="mail_from_address" value="<?= $val('mail_from_address') ?>" maxlength="190" spellcheck="false" autocapitalize="none">
        <p class="hint">Am besten eine Adresse der eigenen Domain, passend zum SMTP-Postfach.</p>
      </div>
      <div class="field">
        <label for="mail_from_name">Absendername</label>
        <input type="text" id="mail_from_name" name="mail_from_name" value="<?= $val('mail_from_name') ?>" maxlength="100">
      </div>
    </div>
  </section>

  <div class="form-actions">
    <button class="btn btn-primary" type="submit">Einrichten</button>
    <span class="hint">Die Einrichtung legt die Tabellen an und schreibt <code>storage/config.php</code>. Das dauert nur wenige Sekunden.</span>
  </div>
</form>
