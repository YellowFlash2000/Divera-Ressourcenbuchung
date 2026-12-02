<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

/**
 * Automatische Tests. Aufruf auf der Kommandozeile:   php tests/run.php
 * Es werden keine echten Daten berührt: Die Tests nutzen eine SQLite-Datenbank im Arbeitsspeicher
 * und einen kleinen Test-Mailserver auf dem eigenen Rechner.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/src/Bootstrap.php';

use App\AccountMail;
use App\Audit;
use App\Auth;
use App\Config;
use App\Crypto;
use App\Db;
use App\Icons;
use App\Installer;
use App\Mailer;
use App\Migrator;
use App\RateLimiter;
use App\Request;
use App\Router;
use App\Routes;
use App\Security;
use App\Settings;
use App\Time;
use App\Setup\ConfigFile;
use App\Setup\DatabaseSetup;
use App\Setup\Wizard;
use App\Validate;

mb_internal_encoding('UTF-8');
date_default_timezone_set('UTC');

$total = 0;
$failed = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $total, $failed;
    $total++;
    if (!$ok) {
        $failed++;
        echo "  FEHLER: $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}

function same(string $name, mixed $expected, mixed $actual): void
{
    check($name, $expected === $actual, 'erwartet ' . var_export($expected, true) . ', erhalten ' . var_export($actual, true));
}

function section(string $title): void
{
    echo "$title\n";
}

function config(string $baseUrl = 'https://x.test/', bool $pretty = true, array $extra = []): void
{
    Config::loadArray(array_replace_recursive([
        'base_url'    => $baseUrl,
        'pretty_urls' => $pretty,
        'app_key'  => str_repeat('k', 40),
        'db'          => ['dsn' => 'sqlite::memory:'],
    ], $extra));
}

// ------------------------------------------------------------------------------------------------
section('Prüfregeln');

[$v, $e] = Validate::resourceName('  LF   10/6 ');
same('Name wird bereinigt', 'LF 10/6', $v);
same('Name mit Schrägstrich ist erlaubt', null, $e);
check('Leerer Name wird abgelehnt', Validate::resourceName('   ')[1] !== null);
check('Name mit "+" wird abgelehnt', Validate::resourceName('A+B')[1] !== null);
check('Zu langer Name wird abgelehnt', Validate::resourceName(str_repeat('a', 81))[1] !== null);

same('Leeres Kürzel ist erlaubt', [null, null], Validate::shortCode('  '));
same('Kürzel LF20', ['LF20', null], Validate::shortCode('LF20'));
same('Kürzel mit Sonderzeichen', ['MTW-1/2.a_b', null], Validate::shortCode('MTW-1/2.a_b'));
check('Kürzel mit Leerzeichen wird abgelehnt', Validate::shortCode('LF 20')[1] !== null);
check('Kürzel mit "+" wird abgelehnt', Validate::shortCode('LF+20')[1] !== null);
check('Kürzel mit mehr als 20 Zeichen wird abgelehnt', Validate::shortCode(str_repeat('a', 21))[1] !== null);
same('Kürzel mit Umlaut ist erlaubt', ['Löschzug', null], Validate::shortCode('Löschzug'));

same('E-Mail-Adresse wird kleingeschrieben', ['max.muster@example.de', null], Validate::emailAddress('  Max.Muster@Example.DE '));
check('Ungültige E-Mail-Adresse wird abgelehnt', Validate::emailAddress('max@')[1] !== null && Validate::emailAddress('')[1] !== null);

check('E-Mail gültig', Validate::email('a.b@feuerwehr-test.de'));
check('E-Mail ohne @ ungültig', !Validate::email('abc'));
check('E-Mail mit Zeilenumbruch ungültig', !Validate::email("a@b.de\r\nBcc: x@y.de"));

check('Passwort zu kurz', Validate::newPassword('kurz', 'kurz')[1] !== null);
check('Passwörter verschieden', Validate::newPassword('langes-passwort-1', 'langes-passwort-2')[1] !== null);
same('Passwort ok', null, Validate::newPassword('langes-passwort-1', 'langes-passwort-1')[1]);
check('Passwort darf nicht die E-Mail-Adresse sein', Validate::newPassword('Chef@Example.de', 'Chef@Example.de', 'chef@example.de')[1] !== null);
same('Anderes Passwort mit E-Mail-Angabe ist ok', null, Validate::newPassword('langes-passwort-1', 'langes-passwort-1', 'chef@example.de')[1]);
check('Passwort länger als 200 Zeichen wird abgelehnt', Validate::newPassword(str_repeat('a', 201), str_repeat('a', 201))[1] !== null);

same('Hosts: Adresse wird auf den Host gekürzt', [['app.divera247.com'], null], Validate::hosts("https://App.Divera247.com:8443/pfad?x=1#y"));
same('Hosts: mehrere, Platzhalter, Dubletten', [['app.divera247.com', '*.beispiel.de'], null], Validate::hosts("app.divera247.com, *.beispiel.de\napp.divera247.com"));
same('Hosts: leer', [[], null], Validate::hosts('  '));
check('Hosts: ohne Punkt ungültig', Validate::hosts('localhost')[1] !== null);
check('Hosts: Leerzeichen im Namen führen zu zwei Hosts, einer ungültig', Validate::hosts('app.example.de x_y')[1] !== null);

// ------------------------------------------------------------------------------------------------
section('Zeit');

same('Winterzeit', '2026-01-15 13:00', Time::fmt('2026-01-15 12:00:00', 'Y-m-d H:i'));
same('Sommerzeit', '2026-07-15 14:00', Time::fmt('2026-07-15 12:00:00', 'Y-m-d H:i'));
same('Umstellung Frühjahr: 00:30 UTC ist 01:30', '2026-03-29 01:30', Time::fmt('2026-03-29 00:30:00', 'Y-m-d H:i'));
same('Umstellung Frühjahr: 01:00 UTC ist 03:00', '2026-03-29 03:00', Time::fmt('2026-03-29 01:00:00', 'Y-m-d H:i'));
same('Umstellung Herbst: 00:30 UTC ist 02:30 (Sommerzeit)', '2026-10-25 02:30', Time::fmt('2026-10-25 00:30:00', 'Y-m-d H:i'));
same('Umstellung Herbst: 01:30 UTC ist 02:30 (Winterzeit)', '2026-10-25 02:30', Time::fmt('2026-10-25 01:30:00', 'Y-m-d H:i'));
same('Leerer Wert', '–', Time::fmt(null));
same('Ungültiger Wert', '–', Time::fmt('kein datum'));
check('nowUtc hat das erwartete Format', (bool)preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', Time::nowUtc()));

// ------------------------------------------------------------------------------------------------
section('Adressen');

config('https://x.test/', true);
same('Basispfad Wurzel', '/', Config::basePath());
same('url() schön, Wurzel', '/admin/login', url('/admin/login'));
same('url() mit Parametern', '/liste?k=a%20b', url('/liste', ['k' => 'a b']));
same('absUrl()', 'https://x.test/admin', absUrl('/admin'));

config('https://x.test/app/', true);
same('Basispfad Unterverzeichnis', '/app/', Config::basePath());
same('url() schön, Unterverzeichnis', '/app/admin', url('/admin'));
same('asset() Unterverzeichnis (ohne Datei)', '/app/assets/nichtda.css?v=0', asset('nichtda.css'));

config('https://x.test/app/', false);
same('url() ohne schöne Adressen', '/app/index.php?r=%2Fadmin%2Flogin', url('/admin/login'));
same('absUrl() ohne schöne Adressen', 'https://x.test/app/index.php?r=%2Fadmin', absUrl('/admin'));

config('http://127.0.0.1:8080/', true);
same('Port bleibt in der Ursprungsadresse', 'http://127.0.0.1:8080', Config::origin());
check('http wird erkannt', !Config::isHttps());

$pathCases = [
    // [Basisadresse, schöne Adressen, REQUEST_URI, GET r, erwarteter Pfad]
    ['https://x.test/', true, '/admin/login', null, '/admin/login'],
    ['https://x.test/', true, '/admin/login/', null, '/admin/login'],
    ['https://x.test/', true, '/', null, '/'],
    ['https://x.test/', true, '/index.php', null, '/'],
    ['https://x.test/', true, '/index.php/admin', null, '/admin'],
    ['https://x.test/', true, '/admin//benutzer?x=1', null, '/admin/benutzer'],
    ['https://x.test/app/', true, '/app/admin', null, '/admin'],
    ['https://x.test/app/', true, '/app', null, '/'],
    ['https://x.test/app/', true, '/app/', null, '/'],
    ['https://x.test/app/', false, '/app/index.php?r=/admin/system', '/admin/system', '/admin/system'],
    ['https://x.test/app/', false, '/app/index.php', '/buchen/', '/buchen'],
];
foreach ($pathCases as [$base, $pretty, $uri, $r, $expected]) {
    config($base, $pretty);
    $_SERVER['REQUEST_URI'] = $uri;
    $_GET = $r === null ? [] : ['r' => $r];
    same("Pfad $uri", $expected, Request::path());
}
$_GET = [];

// ------------------------------------------------------------------------------------------------
section('Sicherheit');

$t1 = Security::token();
$t2 = Security::token();
check('Token hat mindestens 43 Zeichen (256 Bit)', strlen($t1) >= 43);
check('Token enthält nur URL-sichere Zeichen', (bool)preg_match('/^[A-Za-z0-9_-]+$/', $t1));
check('Token ist jedes Mal anders', $t1 !== $t2);

$pw = Security::oneTimePassword();
check('Einmalpasswort hat 12 Zeichen ohne verwechselbare Zeichen', (bool)preg_match('/^[A-HJ-NP-Za-km-z2-9]{12}$/', $pw));

config();
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
same('Besucheradresse ohne Proxy-Header', '203.0.113.7', Security::clientIp());
config('https://x.test/', true, ['client_ip_header' => 'X-Forwarded-For']);
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.1, 203.0.113.99';
same('Besucheradresse aus Proxy-Header (letzter Eintrag)', '203.0.113.99', Security::clientIp());
$_SERVER['HTTP_X_FORWARDED_FOR'] = 'kein-ip-wert';
same('Ungültiger Proxy-Header wird ignoriert', '203.0.113.7', Security::clientIp());
unset($_SERVER['HTTP_X_FORWARDED_FOR']);
config();
// HTTPS-Weiterleitung
$httpsKeys = ['HTTPS', 'SERVER_PORT', 'REQUEST_SCHEME', 'HTTP_X_FORWARDED_PROTO', 'HTTP_X_FORWARDED_SSL', 'HTTP_CF_VISITOR', 'REQUEST_URI'];
foreach ($httpsKeys as $k) { unset($_SERVER[$k]); }
unset($_COOKIE['rb_https']);
config('https://x.test/app/', true, ['force_https' => true]);
$_SERVER['REQUEST_URI'] = '/app/liste?k=abc&theme=dark';
same('Weiterleitung auf https bei unverschlüsselter Anfrage', 'https://x.test/app/liste?k=abc&theme=dark', Security::httpsRedirectTarget());
$_SERVER['HOST'] = 'evil.test'; $_SERVER['HTTP_HOST'] = 'evil.test';
check('Ziel stammt nie aus dem Host-Kopf', !str_contains((string)Security::httpsRedirectTarget(), 'evil'));
$_SERVER['HTTPS'] = 'on';
same('keine Weiterleitung bei HTTPS-Variable', null, Security::httpsRedirectTarget());
$_SERVER['HTTPS'] = 'off';
check('HTTPS=off zählt als unverschlüsselt', Security::httpsRedirectTarget() !== null);
unset($_SERVER['HTTPS']);
$_SERVER['SERVER_PORT'] = '443';
same('keine Weiterleitung bei Port 443', null, Security::httpsRedirectTarget());
unset($_SERVER['SERVER_PORT']);
foreach ([['HTTP_X_FORWARDED_PROTO', 'https'], ['HTTP_X_FORWARDED_SSL', 'on'], ['HTTP_CF_VISITOR', '{"scheme":"https"}']] as [$h, $v]) {
    $_SERVER[$h] = $v;
    same("keine Weiterleitung bei Proxy-Hinweis $h", null, Security::httpsRedirectTarget());
    unset($_SERVER[$h]);
}
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';
check('Proxy meldet http: weiterleiten', Security::httpsRedirectTarget() !== null);
unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
$_COOKIE['rb_https'] = '1';
same('Schleifenschutz: nach einer Weiterleitung keine zweite', null, Security::httpsRedirectTarget());
unset($_COOKIE['rb_https']);
config('https://x.test/app/', true, ['force_https' => false]);
same('abgeschaltet: keine Weiterleitung', null, Security::httpsRedirectTarget());
config('http://x.test/app/', true, ['force_https' => true]);
same('http-Basisadresse: nie weiterleiten', null, Security::httpsRedirectTarget());
config('https://x.test/app/', true, ['force_https' => true]);
$_SERVER['REQUEST_URI'] = "x\r\nSet-Cookie: a=b";
same('Ungültiger Anfragepfad wird neutralisiert', 'https://x.test/', rtrim((string)Security::httpsRedirectTarget(), '/') . '/');
unset($_SERVER['REQUEST_URI'], $_SERVER['HTTP_HOST'], $_SERVER['HOST']);
config();
check('IP-Hash enthält nicht die Adresse', !str_contains(Security::ipHash(), '203'));
same('IP-Hash ist stabil', Security::ipHash('1.2.3.4'), Security::ipHash('1.2.3.4'));
check('IP-Hash unterscheidet Adressen', Security::ipHash('1.2.3.4') !== Security::ipHash('1.2.3.5'));

// ------------------------------------------------------------------------------------------------
section('Symbole');

check('Alle Symbole haben eine Zeichnung', count(Icons::all()) === 10);
foreach (array_keys(Icons::all()) as $key) {
    check("Symbol $key ist ein SVG", str_starts_with(Icons::svg($key), '<svg') && str_contains(Icons::svg($key), '<path') || str_contains(Icons::svg($key), '<rect'));
}
check('Unbekanntes Symbol fällt auf "sonstiges" zurück', Icons::svg('gibts-nicht') === Icons::svg('sonstiges'));
check('Symbole übernehmen die Textfarbe', str_contains(Icons::svg('lf'), 'currentColor'));

// ------------------------------------------------------------------------------------------------
section('Datenbank, Einstellungen, Installation');

config();
$pdo = Db::pdo();
check('Nicht installiert vor der Installation', !Installer::isInstalled($pdo));
same('Vor der Installation keine Tabellen vorhanden', [], Installer::existingTables($pdo, ''));
Installer::install($pdo, '', 'admin@example.de', 'Erster Admin', 'Start-Passwort-1', ['unit_name' => 'FF Teststadt']);
check('Installiert nach der Installation', Installer::isInstalled($pdo));
same('Ein Benutzer angelegt', 1, (int)Db::value('SELECT COUNT(*) FROM users'));
check('Passwort steht nur als Hash in der Datenbank', !str_contains((string)Db::value('SELECT password_hash FROM users'), 'Start-Passwort-1'));
check('Embed-Schlüssel wurde erzeugt', strlen(Settings::get('embed_key')) >= 20);
same('Name der Einheit aus der Installation', 'FF Teststadt', Settings::get('unit_name'));
same('Standardwert Listenzeitraum: leer (unbegrenzt)', '', Settings::get('list_weeks'));
same('Standardwert Höchstzahl: leer (unbegrenzt)', '', Settings::get('list_max_entries'));
same('optInt: leer = unbegrenzt', null, Settings::optInt('list_weeks'));
same('Standardlimit Buchungen je E-Mail-Adresse und Stunde', 20, Settings::int('booking_limit_mail'));
same('Standardlimit Buchungen je Anschluss und Stunde', 20, Settings::int('booking_limit_ip'));
same('Standardwert Höchstdauer', 14, Settings::int('max_duration_days'));
check('Embed-Prüfung ist standardmäßig aus', !Settings::bool('embed_check'));
Settings::set('list_weeks', '8');
same('Einstellung lässt sich ändern', '8', Settings::get('list_weeks'));
Settings::set('list_weeks', '9');
same('Einstellung lässt sich nochmal ändern', 9, Settings::int('list_weeks'));
same('optInt: Zahl', 9, Settings::optInt('list_weeks'));
Settings::set('list_weeks', '0');
same('optInt: 0 = unbegrenzt', null, Settings::optInt('list_weeks'));
Settings::set('list_weeks', '9');
$threw = false;
try {
    Settings::get('gibt_es_nicht');
} catch (\InvalidArgumentException) {
    $threw = true;
}
check('Unbekannte Einstellung wirft einen Fehler', $threw);
foreach (Db::TABLES as $table) {
    $pdo->query("SELECT 1 FROM $table LIMIT 1");
}
check('Alle Tabellen sind vorhanden', true);

$now = Time::nowUtc();
Db::run("INSERT INTO resources (name, kind, short_code, icon, sort_order, active, created_at) VALUES ('LF 20','fahrzeug','LF20','lf',10,1,?)", [$now]);
$dupFailed = false;
try {
    Db::run("INSERT INTO resources (name, kind, short_code, icon, sort_order, active, created_at) VALUES ('Zweites','fahrzeug','LF20','lf',20,1,?)", [$now]);
} catch (\PDOException) {
    $dupFailed = true;
}
check('Doppeltes Kürzel wird von der Datenbank abgelehnt', $dupFailed);
Db::run("INSERT INTO resources (name, kind, short_code, icon, sort_order, active, created_at) VALUES ('A','raum',NULL,'raum',30,1,?)", [$now]);
Db::run("INSERT INTO resources (name, kind, short_code, icon, sort_order, active, created_at) VALUES ('B','raum',NULL,'raum',40,1,?)", [$now]);
check('Mehrere Ressourcen ohne Kürzel sind erlaubt', (int)Db::value('SELECT COUNT(*) FROM resources') === 3);

same('Alle Tabellen werden erkannt', count(Db::TABLES), count(Installer::existingTables($pdo, '')));
check('Installer meldet bestehende Installation', Installer::isInstalled($pdo));

// Zähler
same('Zähler startet bei 0', 0, RateLimiter::count('t', 60));
same('Zähler zählt', 1, RateLimiter::hit('t', 60));
same('Zähler zählt weiter', 2, RateLimiter::hit('t', 60));
same('Zähler getrennt je Name', 0, RateLimiter::count('anderer', 60));

// ------------------------------------------------------------------------------------------------
section('Anmeldung');

// Die Zähler arbeiten mit festen 15-Minuten-Fenstern; nicht über eine Fenstergrenze hinweg testen.
if (time() % 900 > 840) {
    sleep(900 - time() % 900 + 1);
}

$_SERVER['REMOTE_ADDR'] = '198.51.100.20';
[$user, $err] = Auth::attempt('admin@example.de', 'Start-Passwort-1');
check('Richtige Zugangsdaten', $user !== null && $err === '');
[$user] = Auth::attempt('ADMIN@Example.DE', 'Start-Passwort-1');
check('E-Mail-Adresse ohne Beachtung der Groß-/Kleinschreibung', $user !== null);

Db::run('INSERT INTO users (email, display_name, password_hash, created_at) VALUES (?, ?, NULL, ?)', ['neu@example.de', 'Neu', Time::nowUtc()]);
[$user] = Auth::attempt('neu@example.de', '');
check('Benutzer ohne Passwort kann sich nicht anmelden (auch nicht mit leerem Passwort)', $user === null);
Db::run("DELETE FROM users WHERE email = 'neu@example.de'");

[$user, $err] = Auth::attempt('admin@example.de', 'falsch');
check('Falsches Passwort', $user === null && $err !== '');
[, $errUnknown] = Auth::attempt('gibt-es-nicht', 'falsch');
same('Meldung verrät nicht, ob der Benutzer existiert', $err, $errUnknown);
check('Fehlversuche werden gezählt', (int)Db::value("SELECT failed_logins FROM users WHERE email = 'admin@example.de'") === 1);

// Bisher 2 Fehlversuche der IP (falsch + unbekannt), am Konto 1. Vier weitere am Konto ergeben 5 und damit die Sperre.
Auth::attempt('admin@example.de', 'falsch');
Auth::attempt('admin@example.de', 'falsch');
Auth::attempt('admin@example.de', 'falsch');
Auth::attempt('admin@example.de', 'falsch');
check('Konto wird nach 5 Fehlversuchen gesperrt', Db::value("SELECT locked_until FROM users WHERE email = 'admin@example.de'") !== null);
[$user] = Auth::attempt('admin@example.de', 'Start-Passwort-1');
check('Gesperrtes Konto lässt auch das richtige Passwort nicht zu', $user === null);
check('Sperre wurde protokolliert', (int)Db::value("SELECT COUNT(*) FROM audit_log WHERE action = 'konto_gesperrt'") === 1);

Db::run("UPDATE users SET locked_until = ? WHERE email = 'admin@example.de'", [gmdate('Y-m-d H:i:s', time() - 5)]);
[$user] = Auth::attempt('admin@example.de', 'Start-Passwort-1');
check('Nach Ablauf der Sperre ist die Anmeldung wieder möglich', $user !== null);
same('Zähler der Fehlversuche wird zurückgesetzt', 0, (int)Db::value("SELECT failed_logins FROM users WHERE email = 'admin@example.de'"));

// Bisher 7 Fehlversuche dieser IP (2 + 4 + 1 am gesperrten Konto). Drei weitere erreichen die Grenze von 10.
Auth::attempt('x1', 'falsch');
Auth::attempt('x2', 'falsch');
Auth::attempt('x3', 'falsch');
[$user, $err] = Auth::attempt('admin@example.de', 'Start-Passwort-1');
check('Zu viele Versuche von einer Adresse werden gebremst', $user === null && str_contains($err, 'Zu viele'));
$_SERVER['REMOTE_ADDR'] = '198.51.100.21';
[$user] = Auth::attempt('admin@example.de', 'Start-Passwort-1');
check('Andere Adresse ist nicht betroffen', $user !== null);

// ------------------------------------------------------------------------------------------------
section('E-Mail-Aufbau');

$m = Mailer::build('absender@example.de', 'Feuerwehr Müller', 'empfaenger@example.de', "Betreff mit Umlaut äöü\r\nBcc: geheim@example.de", "Zeile 1\nZeile 2 mit Umlaut ä\n");
check('Kopfzeilen enthalten keine eingeschleuste Zeile', !str_contains($m['raw'], "\r\nBcc:"));
$head = explode("\r\n\r\n", $m['raw'], 2)[0];
check('Kopfzeilen enthalten nur ASCII-Zeichen', !preg_match('/[^\x00-\x7F]/', $head));
check('Betreff mit Umlauten wird kodiert', (bool)preg_match('/^Subject: [^\r\n]*=\?UTF-8\?B\?[A-Za-z0-9+\/=]+\?=/m', $head));
check('Absendername mit Umlaut wird kodiert', (bool)preg_match('/^From: [^\r\n]*=\?UTF-8\?B\?[A-Za-z0-9+\/=]+\?= <absender@example\.de>/m', $head));
check('Empfänger steht im Kopf', str_contains($head, "To: empfaenger@example.de\r\n"));
check('Text wird quoted-printable kodiert', str_contains($m['raw'], 'Content-Transfer-Encoding: quoted-printable') && str_contains($m['raw'], '=C3=A4'));
check('Trennung von Kopfzeilen und Text', str_contains($m['raw'], "\r\n\r\nZeile 1"));
same('Absender mit einfachem Namen', '"Feuerwehr Test" <a@b.de>', Mailer::formatAddress('a@b.de', 'Feuerwehr Test'));
same('Absender ohne Namen', 'a@b.de', Mailer::formatAddress('a@b.de', ''));
same('Zeilenumbruch im Absendernamen wird entfernt', '"Name Rest" <a@b.de>', Mailer::formatAddress('a@b.de', "Name\r\nRest"));

// ------------------------------------------------------------------------------------------------
section('E-Mail-Versand über SMTP (Test-Server)');

Settings::set('mail_from_address', 'absender@example.de');
Settings::set('mail_from_name', 'Feuerwehr Test');

$probe = stream_socket_server('tcp://127.0.0.1:0');
$port = (int)substr((string)strrchr((string)stream_socket_get_name($probe, false), ':'), 1);
fclose($probe);
$outFile = sys_get_temp_dir() . '/rb_smtp_' . bin2hex(random_bytes(4)) . '.json';

$proc = proc_open([PHP_BINARY, __DIR__ . '/fake_smtp.php', (string)$port, $outFile], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
$listening = false;
for ($i = 0; $i < 50 && !$listening; $i++) {
    $s = @stream_socket_client('tcp://127.0.0.1:' . $port, $en, $es, 0.2);
    if ($s !== false) {
        fclose($s);
        $listening = true;
    } else {
        usleep(100000);
    }
}
check('Test-Mailserver läuft', $listening);

if ($listening) {
    Settings::setMany(['smtp_host' => '127.0.0.1', 'smtp_port' => (string)$port, 'smtp_encryption' => 'none', 'smtp_user' => 'benutzer@example.de',
        'smtp_password' => Crypto::encrypt('geheim'), 'smtp_verify' => '0']);
    [$ok, $info] = Mailer::send('empfaenger@example.de', 'Grüße & Test', "Hallo Müller\n.Punkt am Zeilenanfang\nEnde");
    check('SMTP-Versand meldet Erfolg', $ok, $info);

    for ($i = 0; $i < 30 && !is_file($outFile); $i++) {
        usleep(100000);
    }
    $rec = is_file($outFile) ? json_decode((string)file_get_contents($outFile), true) : null;
    check('Test-Server hat eine Nachricht erhalten', is_array($rec));
    if (is_array($rec)) {
        same('Anmeldedaten (AUTH PLAIN) kamen an', "\0benutzer@example.de\0geheim", $rec['auth']);
        check('Absenderadresse im Umschlag', str_contains((string)$rec['from'], '<absender@example.de>'));
        check('Empfängeradresse im Umschlag', str_contains((string)$rec['to'], '<empfaenger@example.de>'));
        $parts = explode("\r\n\r\n", (string)$rec['data'], 2);
        check('Betreff ist kodiert', (bool)preg_match('/^Subject: [^\r\n]*=\?UTF-8\?B\?/m', $parts[0]));
        check('Absender mit Namen', str_contains($parts[0], 'From: "Feuerwehr Test" <absender@example.de>'));
        // Nach SMTP-Regeln endet der Text mit einem Zeilenumbruch.
        same('Text kommt unverändert an (inkl. Punkt am Zeilenanfang)', "Hallo Müller\r\n.Punkt am Zeilenanfang\r\nEnde\r\n", quoted_printable_decode($parts[1] ?? ''));
    }
    @unlink($outFile);
}
if (is_resource($proc)) {
    proc_terminate($proc);
    proc_close($proc);
}

// Prüfung der SMTP-Zugangsdaten ohne Versand (zweiter Test-Server)
$probe = stream_socket_server('tcp://127.0.0.1:0');
$port2 = (int)substr((string)strrchr((string)stream_socket_get_name($probe, false), ':'), 1);
fclose($probe);
$outFile2 = sys_get_temp_dir() . '/rb_smtp_' . bin2hex(random_bytes(4)) . '.json';
$proc2 = proc_open([PHP_BINARY, __DIR__ . '/fake_smtp.php', (string)$port2, $outFile2], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes2);
for ($i = 0, $up = false; $i < 50 && !$up; $i++) {
    $s = @stream_socket_client('tcp://127.0.0.1:' . $port2, $en, $es, 0.2);
    $up = $s !== false;
    if ($up) {
        fclose($s);
    } else {
        usleep(100000);
    }
}
same('SMTP-Prüfung ohne Versand meldet keinen Fehler', null, Mailer::checkSmtp(['host' => '127.0.0.1', 'port' => $port2, 'encryption' => 'none', 'user' => 'benutzer@example.de', 'password' => 'geheim', 'verify_tls' => false, 'helo' => 'x.test']));
if (is_resource($proc2)) {
    proc_terminate($proc2);
    proc_close($proc2);
}
@unlink($outFile2);

Settings::setMany(['smtp_host' => '127.0.0.1', 'smtp_port' => '1', 'smtp_encryption' => 'none', 'smtp_user' => '', 'smtp_password' => '']);
[$ok, $info] = Mailer::send('empfaenger@example.de', 'Test', 'Text');
check('Nicht erreichbarer Mailserver liefert eine verständliche Meldung', !$ok && str_contains($info, 'Keine Verbindung'), $info);

$bad = Mailer::checkSmtp(['host' => '127.0.0.1', 'port' => 1, 'encryption' => 'none']);
check('SMTP-Prüfung meldet unerreichbaren Server', is_string($bad) && str_contains($bad, 'Keine Verbindung'), (string)$bad);
same('SMTP-Prüfung ohne Server ist unkritisch', null, Mailer::checkSmtp(['host' => '']));

config();
Settings::setMany(['smtp_host' => '']);
Settings::set('mail_from_address', '');
[$ok, $info] = Mailer::send('empfaenger@example.de', 'Test', 'Text');
check('Ohne Absenderadresse wird nicht gesendet', !$ok && str_contains($info, 'Absenderadresse'), $info);
Settings::set('mail_from_address', 'absender@example.de');
[$ok] = Mailer::send("evil@example.de\r\nBcc: x@y.de", 'Test', 'Text');
check('Empfänger mit Zeilenumbruch wird abgelehnt', !$ok);

// ------------------------------------------------------------------------------------------------
section('Verschlüsselung der SMTP-Zugangsdaten');
$enc = Crypto::encrypt('Pa$$w0rd mit Ümlaut');
check('Verschlüsselter Wert verrät das Kennwort nicht', !str_contains($enc, 'Pa$$') && str_starts_with($enc, 'v1:'));
same('Entschlüsseln liefert das Kennwort', 'Pa$$w0rd mit Ümlaut', Crypto::decrypt($enc));
check('Zweimal verschlüsseln ergibt verschiedene Werte', Crypto::encrypt('x') !== Crypto::encrypt('x'));
same('Anderer Schlüssel kann nicht entschlüsseln', '', Crypto::decrypt($enc, str_repeat('z', 40)));
$tampered = substr($enc, 0, -3) . (substr($enc, -3) === 'AAA' ? 'BBB' : 'AAA');
same('Veränderter Wert wird erkannt', '', Crypto::decrypt($tampered));
same('Leerer Wert bleibt leer', '', Crypto::encrypt(''));
same('Beschädigter Wert ergibt leeren Text', '', Crypto::decrypt('v1:%%%'));

// ------------------------------------------------------------------------------------------------
section('Tabellenpräfix');

same('Präfix wird vor Tabellennamen gesetzt', 'SELECT * FROM rb_users u JOIN rb_resources r ON r.id = u.id', Db::applyPrefix('SELECT * FROM users u JOIN resources r ON r.id = u.id', 'rb_'));
same('Präfix bei INSERT/UPDATE/DELETE', 'INSERT INTO rb_settings (skey) VALUES (?)', Db::applyPrefix('INSERT INTO settings (skey) VALUES (?)', 'rb_'));
same('Präfix bei UPDATE', 'UPDATE rb_users SET a = 1', Db::applyPrefix('UPDATE users SET a = 1', 'rb_'));
same('Präfix bei CREATE TABLE IF NOT EXISTS', 'CREATE TABLE IF NOT EXISTS rb_bookings (', Db::applyPrefix('CREATE TABLE IF NOT EXISTS bookings (', 'rb_'));
same('Spaltennamen bleiben unverändert', 'SELECT users, settings FROM rb_users', Db::applyPrefix('SELECT users, settings FROM users', 'rb_'));
same('Ähnliche Namen werden nicht verwechselt', 'FROM rb_booking_series s JOIN rb_booking_resources br', Db::applyPrefix('FROM booking_series s JOIN booking_resources br', 'rb_'));
same('Ohne Präfix bleibt alles gleich', 'FROM users', Db::applyPrefix('FROM users', ''));
$ddl = implode(";\n", Installer::statements('rb_'));
check('Schema mit Präfix: alle Tabellen und Verweise', substr_count($ddl, 'rb_') >= 12 && !preg_match('/REFERENCES (?!rb_)/', $ddl) && !preg_match('/EXISTS (?!rb_)/', $ddl));

// Vollständige Installation und Betrieb mit Präfix
Db::reset('rb_');
config('https://x.test/', true, ['db' => ['dsn' => 'sqlite::memory:', 'prefix' => 'rb_']]);
$pdoP = Db::pdo();
Settings::flush();
same('Präfix kommt aus der Konfiguration', 'rb_', Db::prefix());
Installer::install($pdoP, 'rb_', 'admin@example.de', 'Admin', 'Start-Passwort-1', ['unit_name' => 'FF Präfix', 'mail_from_address' => 'a@example.de']);
same('Tabellen tragen das Präfix', count(Db::TABLES), count(Installer::existingTables($pdoP, 'rb_')));
same('Ohne Präfix gibt es keine Tabellen', [], Installer::existingTables($pdoP, ''));
check('Anwendung findet Tabellen über das Präfix', Installer::isInstalled($pdoP, 'rb_'));
same('Einstellungen werden mit Präfix gelesen', 'FF Präfix', Settings::get('unit_name'));
same('Einstellung "Absender" aus der Installation', 'a@example.de', Settings::get('mail_from_address'));
Settings::set('list_weeks', '3');
same('Einstellungen werden mit Präfix geschrieben', '3', (string)$pdoP->query('SELECT svalue FROM rb_settings WHERE skey = \'list_weeks\'')->fetchColumn());
check('Anmeldung funktioniert mit Präfix', Auth::attempt('admin@example.de', 'Start-Passwort-1')[0] !== null);
Installer::rollback($pdoP, 'rb_');
same('Rollback entfernt alle Tabellen', [], Installer::existingTables($pdoP, 'rb_'));
Db::reset();
Settings::flush();
config();

// ------------------------------------------------------------------------------------------------
section('Einrichtungsdialog: Prüfregeln');

same('Präfix ohne Unterstrich wird ergänzt', 'rb_', Validate::dbPrefix('rb')[0]);
same('Leeres Präfix ist erlaubt', ['', null], Validate::dbPrefix(' '));
check('Präfix mit Sonderzeichen wird abgelehnt', Validate::dbPrefix('rb-1; DROP')[1] !== null);
check('Präfix mit Ziffer am Anfang wird abgelehnt', Validate::dbPrefix('1rb')[1] !== null);
check('Datenbankname mit Semikolon (DSN-Einschleusung) wird abgelehnt', Validate::dbName('a;host=evil')[1] !== null);
check('Datenbankname mit Backtick wird abgelehnt', Validate::dbName('a`b')[1] !== null);
check('Üblicher Datenbankname ist erlaubt', Validate::dbName('db12345_buchung')[1] === null);
check('Datenbankbenutzer mit Anführungszeichen wird abgelehnt', Validate::dbUser("a'b")[1] !== null);
check('Datenbankserver mit Semikolon wird abgelehnt', Validate::dbHost('localhost;dbname=x')[1] !== null);
same('Leerer Datenbankserver ergibt localhost', 'localhost', Validate::dbHost('')[0]);
same('Port wird umgewandelt', 3307, Validate::port('3307')[0]);
check('Port 0 und Text werden abgelehnt', Validate::port('0')[1] !== null && Validate::port('abc')[1] !== null);
same('Basisadresse erhält abschließenden Schrägstrich', 'https://buchung.example.de/', Validate::baseUrl('https://buchung.example.de')[0]);
same('Basisadresse mit Pfad', 'https://example.de/res/', Validate::baseUrl('https://example.de/res')[0]);
check('Basisadresse ohne Schema wird abgelehnt', Validate::baseUrl('example.de')[1] !== null);
check('Basisadresse mit Anführungszeichen wird abgelehnt', Validate::baseUrl("https://example.de/'.phpinfo().'")[1] !== null);

// ------------------------------------------------------------------------------------------------
section('Einrichtungsdialog: Konfigurationsdatei und SQL');

$nasty = "pa'ss\"wo\\rd\$x{\$y}<?php exit; ?>\n#";
$cfgTest = [
    'base_url' => 'https://x.test/', 'pretty_urls' => false,
    'db' => ['host' => 'localhost', 'port' => 3306, 'name' => 'd', 'user' => 'u', 'password' => $nasty, 'prefix' => 'rb_'],
    'app_key' => str_repeat('s', 40), 'debug' => false,
];
$tmpDir = sys_get_temp_dir() . '/rb_cfg_' . bin2hex(random_bytes(4));
mkdir($tmpDir);
ConfigFile::$dirOverride = $tmpDir;
check('Konfigurationsdatei wird geschrieben', ConfigFile::write($cfgTest));
$back = (static function (string $file) {
    define('APP_ROOT_TEST', 1);
    return require $file;
})($tmpDir . '/config.php');
same('Konfiguration übersteht Schreiben und Lesen (auch mit Sonderzeichen im Kennwort)', $cfgTest, $back);
check('Konfigurationsdatei beginnt mit PHP und Schutzzeile', str_starts_with((string)file_get_contents($tmpDir . '/config.php'), "<?php\n") && str_contains((string)file_get_contents($tmpDir . '/config.php'), "defined('APP_ROOT') or exit;"));
same('Keine temporären Dateien bleiben liegen', ['config.php'], array_values(array_diff((array)scandir($tmpDir), ['.', '..'])));
ConfigFile::$dirOverride = $tmpDir . '/gibt-es-nicht';
check('Nicht beschreibbarer Ordner liefert false statt Fehler', ConfigFile::write($cfgTest) === false);
ConfigFile::$dirOverride = null;

// ------------------------------------------------------------------------------------------------
section('Einrichtungsdialog: Ablauf (SQLite als Ersatz)');

$dbFile = sys_get_temp_dir() . '/rb_wiz_' . bin2hex(random_bytes(4)) . '.db';
Wizard::$dsnOverride = 'sqlite:' . $dbFile;
ConfigFile::$dirOverride = $tmpDir;
@unlink($tmpDir . '/config.php');
$code = 'AbCdEfGh2345';
$base = [
    'code' => $code, 'unit_name' => 'FF  Teststadt', 'base_url' => 'https://buchung.example.de', 'pretty_urls' => '1',
    'db_host' => 'localhost', 'db_port' => '3306', 'db_prefix' => 'rb',
    'db_name' => 'testdb', 'db_user' => 'testuser', 'db_password' => 'pw',
    'admin_email' => 'chef@example.de', 'admin_display' => 'Der Chef', 'admin_password' => 'Sehr-geheim-123', 'admin_password2' => 'Sehr-geheim-123',
    'mail_from_address' => 'buchung@example.de', 'mail_from_name' => 'Feuerwehr',
];

$r = Wizard::execute(['code' => 'falsch'] + $base, $code);
check('Falscher Einrichtungscode wird abgelehnt', !$r['ok'] && str_contains($r['errors'][0], 'Einrichtungscode'));
check('Bei falschem Code wird nichts angelegt', !is_file($tmpDir . '/config.php') && !is_file($dbFile));

$r = Wizard::execute(['admin_password2' => 'anders', 'db_name' => 'a;b', 'base_url' => 'ftp://x', 'mail_from_address' => 'kaputt'] + $base, $code);
check('Ungültige Eingaben werden gesammelt gemeldet', !$r['ok'] && count($r['errors']) >= 4, implode(' | ', $r['errors']));
check('Bei ungültigen Eingaben wird nichts angelegt', !is_file($tmpDir . '/config.php') && !is_file($dbFile));

$r = Wizard::execute(['mail_from_address' => ''] + $base, $code);
check('Ohne Absenderadresse wird die Einrichtung abgelehnt', !$r['ok'] && str_contains(implode(' ', $r['errors']), 'Absenderadresse'), implode(' | ', $r['errors'] ?? []));

$r = Wizard::execute($base, $code);
check('Einrichtung gelingt', $r['ok'], implode(' | ', $r['errors'] ?? []));
check('Konfigurationsdatei wurde geschrieben', ($r['configWritten'] ?? false) && is_file($tmpDir . '/config.php'));
same('Anmeldeadresse (schöne Adressen)', 'https://buchung.example.de/admin/login', $r['loginUrl'] ?? '');
same('Präfix wurde mit Unterstrich ergänzt', 'rb_', $r['prefix'] ?? '');
$written = (static fn(string $f) => require $f)($tmpDir . '/config.php');
same('Präfix steht in der Konfiguration', 'rb_', $written['db']['prefix']);
check('app_key ist lang genug', strlen($written['app_key']) >= 32);
same('Adresse mit Schrägstrich gespeichert', 'https://buchung.example.de/', $written['base_url']);
$pdoW = new PDO('sqlite:' . $dbFile);
same('Tabellen mit Präfix angelegt', count(Db::TABLES), count(Installer::existingTables($pdoW, 'rb_')));
same('Name der Einheit bereinigt gespeichert', 'FF Teststadt', (string)$pdoW->query("SELECT svalue FROM rb_settings WHERE skey = 'unit_name'")->fetchColumn());
same('Absenderadresse gespeichert', 'buchung@example.de', (string)$pdoW->query("SELECT svalue FROM rb_settings WHERE skey = 'mail_from_address'")->fetchColumn());
$hash = (string)$pdoW->query("SELECT password_hash FROM rb_users WHERE email = 'chef@example.de'")->fetchColumn();
check('Admin angelegt, Kennwort nur als Hash', $hash !== '' && password_verify('Sehr-geheim-123', $hash));

// Zweiter Durchlauf: Installation ist schon vorhanden
@unlink($tmpDir . '/config.php');
$r = Wizard::execute($base, $code);
check('Vorhandene Installation wird nicht überschrieben', !$r['ok'] && $r['offerAdopt'] === true && !is_file($tmpDir . '/config.php'), implode(' | ', $r['errors'] ?? []));
same('Es bleibt bei einem Benutzer', 1, (int)$pdoW->query('SELECT COUNT(*) FROM rb_users')->fetchColumn());

$r = Wizard::execute(['adopt' => '1', 'admin_email' => '', 'admin_password' => '', 'admin_password2' => '', 'unit_name' => 'Anderer Name'] + $base, $code);
check('Vorhandene Installation lässt sich übernehmen', $r['ok'] && $r['adopted'] && is_file($tmpDir . '/config.php'), implode(' | ', $r['errors'] ?? []));
same('Übernehmen ändert keine Daten (Benutzer)', 1, (int)$pdoW->query('SELECT COUNT(*) FROM rb_users')->fetchColumn());
same('Übernehmen ändert keine Daten (Einstellungen)', 'FF Teststadt', (string)$pdoW->query("SELECT svalue FROM rb_settings WHERE skey = 'unit_name'")->fetchColumn());

// Anderes Präfix in derselben Datenbank
@unlink($tmpDir . '/config.php');
$r = Wizard::execute(['db_prefix' => 'zwei_', 'admin_email' => 'zweiter@example.de'] + $base, $code);
check('Zweite Installation mit anderem Präfix in derselben Datenbank', $r['ok'], implode(' | ', $r['errors'] ?? []));
same('Beide Installationen nebeneinander', 2 * count(Db::TABLES), count(Installer::existingTables($pdoW, 'rb_')) + count(Installer::existingTables($pdoW, 'zwei_')));

// Unvollständige Tabellen
@unlink($tmpDir . '/config.php');
$pdoW->exec('DROP TABLE zwei_rate_limits');
$r = Wizard::execute(['db_prefix' => 'zwei_'] + $base, $code);
check('Unvollständige Tabellen werden gemeldet und nicht angetastet', !$r['ok'] && str_contains(implode(' ', $r['errors']), 'einzelne Tabellen') && count(Installer::existingTables($pdoW, 'zwei_')) === count(Db::TABLES) - 1, implode(' | ', $r['errors'] ?? []));
$r = Wizard::execute(['adopt' => '1', 'db_prefix' => 'leer_'] + $base, $code);
check('Übernehmen ohne vorhandene Installation wird abgelehnt', !$r['ok'], implode(' | ', $r['errors'] ?? []));
same('Dabei werden keine Tabellen angelegt', [], Installer::existingTables($pdoW, 'leer_'));

// Konfigurationsordner nicht beschreibbar: Datenbank wird eingerichtet, Inhalt wird angezeigt
ConfigFile::$dirOverride = $tmpDir . '/gibt-es-nicht';
$r = Wizard::execute(['db_prefix' => 'drei_', 'admin_email' => 'dritter@example.de'] + $base, $code);
check('Ohne Schreibrecht wird der Dateiinhalt zurückgegeben', $r['ok'] && $r['configWritten'] === false && str_contains($r['configText'], "'prefix' => 'drei_'") && $r['warnings'] !== [], implode(' | ', $r['errors'] ?? []));

// Ungültiger SMTP-Server blockiert die Einrichtung nicht
ConfigFile::$dirOverride = $tmpDir;
@unlink($tmpDir . '/config.php');
$r = Wizard::execute(['db_prefix' => 'vier_', 'admin_email' => 'vierter@example.de', 'smtp_host' => '127.0.0.1', 'smtp_port' => '1', 'smtp_encryption' => 'none'] + $base, $code);
check('Fehlgeschlagene Testnachricht ergibt nur eine Warnung', $r['ok'] && count($r['warnings']) === 1 && str_contains($r['warnings'][0], 'Testnachricht'), implode(' | ', $r['errors'] ?? []) . ' ' . implode('|', $r['warnings'] ?? []));
$written = (static fn(string $f) => require $f)($tmpDir . '/config.php');
$pdoV = new PDO('sqlite:' . $dbFile);
$smtpRows = $pdoV->query("SELECT skey, svalue FROM vier_settings WHERE skey LIKE 'smtp_%'")->fetchAll(PDO::FETCH_KEY_PAIR);
same('SMTP-Angaben stehen in den Einstellungen (Datenbank)', ['127.0.0.1', '1', 'none'], [$smtpRows['smtp_host'], $smtpRows['smtp_port'], $smtpRows['smtp_encryption']]);
check('SMTP-Angaben stehen nicht in der Konfigurationsdatei', !isset($written['smtp']));

check('Adresse wird aus der Anfrage erkannt', (static function (): bool {
    $_SERVER['HTTP_HOST'] = 'buchung.example.de';
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['SCRIPT_NAME'] = '/ressourcen/index.php';
    return Wizard::detectBaseUrl() === 'https://buchung.example.de/ressourcen/';
})());
unset($_SERVER['HTTPS'], $_SERVER['HTTP_HOST'], $_SERVER['SCRIPT_NAME']);

Wizard::$dsnOverride = null;
ConfigFile::$dirOverride = null;
foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir);
@unlink($dbFile);

// ------------------------------------------------------------------------------------------------
section('Zeit, Wiederholungen und Formular');

use App\Booking\Form;
use App\Booking\Occurrences;
use App\Booking\Planner;
use App\Booking\Repository;
use App\Booking\Service;

same('Lokale Zeit im Winter nach UTC', '2026-11-16 18:00:00', Time::localToUtc('2026-11-16', '19:00'));
same('Lokale Zeit im Sommer nach UTC', '2026-07-01 17:00:00', Time::localToUtc('2026-07-01', '19:00'));
same('Nicht existierende Uhrzeit (Umstellung) rückt vor', '2026-03-29 01:30:00', Time::localToUtc('2026-03-29', '02:30'));
same('Ungültiges Datum wird abgelehnt', null, Time::localToUtc('2026-02-30', '10:00'));
check('Raster: 19:30 ja, 19:15 nein', Time::onGrid('19:30') && !Time::onGrid('19:15'));
same('Tage addieren über Monatsgrenze', '2026-12-02', Time::addDays('2026-11-30', 2));

same('Wöchentlich Mo und Mi', ['2026-11-16', '2026-11-18', '2026-11-23', '2026-11-25', '2026-11-30'],
    Occurrences::dates('2026-11-16', ['type' => 'weekly', 'interval' => 1, 'weekdays' => [1, 3], 'count' => 5], '2027-12-31'));
same('Alle 2 Wochen (Beginn mitten in der Woche)', ['2026-11-18', '2026-12-02', '2026-12-16'],
    Occurrences::dates('2026-11-18', ['type' => 'weekly', 'interval' => 2, 'weekdays' => [3], 'count' => 3], '2027-12-31'));
same('Erster Montag im Monat', ['2026-12-07', '2027-01-04', '2027-02-01'],
    Occurrences::dates('2026-11-16', ['type' => 'monthly', 'nth' => 1, 'weekday' => 1, 'count' => 3], '2027-12-31'));
same('Letzter Freitag im Monat mit Enddatum', ['2026-11-27', '2026-12-25', '2027-01-29', '2027-02-26'],
    Occurrences::dates('2026-11-16', ['type' => 'monthly', 'nth' => 5, 'weekday' => 5, 'until' => '2027-02-28'], '2027-12-31'));
same('Vorlaufgrenze begrenzt die Serie', ['2026-11-16', '2026-11-23'],
    Occurrences::dates('2026-11-16', ['type' => 'weekly', 'interval' => 1, 'weekdays' => [1], 'count' => 50], '2026-11-29'));
check('Höchstens 100 Termine', count(Occurrences::dates('2026-01-05', ['type' => 'weekly', 'interval' => 1, 'weekdays' => [1, 2, 3, 4, 5, 6, 7], 'count' => 500], '2030-12-31')) === 100);
same('Ohne Wochentag keine Termine', [], Occurrences::dates('2026-11-16', ['type' => 'weekly', 'weekdays' => [], 'count' => 3], '2027-12-31'));

// Uhrzeit bleibt über die Zeitumstellung gleich
$occ = Planner::occurrences('2026-10-19', '19:00', '2026-10-19', '21:00', false, ['type' => 'weekly', 'interval' => 1, 'weekdays' => [1], 'count' => 2], '2027-12-31');
same('Sommerzeit: 19:00 = 17:00 UTC', '2026-10-19 17:00:00', $occ[0]['start']);
$occ = Planner::occurrences('2026-10-19', '19:00', '2026-10-19', '21:00', false, ['type' => 'weekly', 'interval' => 1, 'weekdays' => [1], 'count' => 2], '2027-12-31');
same('Nach der Umstellung: 19:00 = 18:00 UTC', '2026-10-26 18:00:00', $occ[1]['start']);
$occ = Planner::occurrences('2026-11-16', '', '2026-11-18', '', true, null, '2027-12-31');
same('Mehrtägig ganztägig endet um 00:00 nach dem letzten Tag', ['2026-11-15 23:00:00', '2026-11-18 23:00:00'], [$occ[0]['start'], $occ[0]['end']]);
same('Beschreibung: gleicher Tag', 'Mo 16.11. 19:00 – 21:30', Planner::describe('2026-11-16 18:00:00', '2026-11-16 20:30:00', false));
same('Beschreibung: über Mitternacht', 'Mo 16.11. 19:00 – Di 17.11. 08:00', Planner::describe('2026-11-16 18:00:00', '2026-11-17 07:00:00', false));
same('Beschreibung: ganztägig', 'Mo 16.11., ganztägig', Planner::describe('2026-11-15 23:00:00', '2026-11-16 23:00:00', true));
// Listenansicht: Tag und Zeit getrennt, Heute/Morgen nach Ortszeit (jetzt: Do 26.11.2026 08:00 Ortszeit)
$ln = '2026-11-26 07:00:00';
same('Liste: heute', ['d' => 'Heute', 't' => '18:00 – 23:00'], Planner::listWhen('2026-11-26 17:00:00', '2026-11-26 22:00:00', false, $ln));
same('Liste: morgen', ['d' => 'Morgen', 't' => '14:00 – 23:30'], Planner::listWhen('2026-11-27 13:00:00', '2026-11-27 22:30:00', false, $ln));
same('Liste: späterer Tag mit Jahr', ['d' => 'Sa., 28.11.26', 't' => '10:00 – 19:00'], Planner::listWhen('2026-11-28 09:00:00', '2026-11-28 18:00:00', false, $ln));
same('Liste: mehrtägig', ['d' => 'So., 22.11.26', 't' => '15:00 – 27.11.26, 18:00'], Planner::listWhen('2026-11-22 14:00:00', '2026-11-27 17:00:00', false, $ln));
same('Liste: ganztägig', ['d' => 'Morgen', 't' => 'ganztägig'], Planner::listWhen('2026-11-26 23:00:00', '2026-11-27 23:00:00', true, $ln));
same('Liste: mehrere ganztägige Tage', ['d' => 'Mi., 02.12.26', 't' => 'ganztägig bis Fr., 04.12.26'], Planner::listWhen('2026-12-01 23:00:00', '2026-12-04 23:00:00', true, $ln));
same('Liste: Mitternacht gilt nach Ortszeit (23:30 UTC = Morgen 00:30)', 'Morgen', Planner::listWhen('2026-11-26 23:30:00', '2026-11-27 01:00:00', false, $ln)['d']);

// Datenbank für die folgenden Abschnitte neu aufsetzen
Db::reset();
Settings::flush();
config();
Installer::install(Db::pdo(), '', 'admin@example.de', 'Admin', 'Start-Passwort-1', ['unit_name' => 'FF Test']);
foreach ([['Schulungsraum', 'raum', 'SR'], ['Fahrzeughalle', 'raum', 'HALLE'], ['LF 20', 'fahrzeug', 'LF20'], ['MTW', 'fahrzeug', 'MTW']] as $i => [$n, $k, $c]) {
    Db::run('INSERT INTO resources (name, kind, short_code, icon, sort_order, active, created_at) VALUES (?, ?, ?, ?, ?, 1, ?)', [$n, $k, $c, 'sonstiges', $i, Time::nowUtc()]);
}
$rSR = (int)Db::value("SELECT id FROM resources WHERE short_code = 'SR'");
$rHalle = (int)Db::value("SELECT id FROM resources WHERE short_code = 'HALLE'");
$rLF = (int)Db::value("SELECT id FROM resources WHERE short_code = 'LF20'");
$rMTW = (int)Db::value("SELECT id FROM resources WHERE short_code = 'MTW'");

$nowTs = strtotime('2026-11-16 10:00:00 UTC');
$post = ['purpose' => '  Übungs   dienst ', 'name' => 'Max Muster', 'email' => 'Max@Example.DE', 'start_date' => '2026-11-18', 'start_time' => '19:00',
    'end_date' => '', 'end_time' => '21:30', 'resources' => [(string)$rSR, (string)$rLF]];
$f = Form::parse($post, false, $nowTs);
same('Formular ohne Fehler', [], $f['errors']);
same('Zweck wird bereinigt', 'Übungs dienst', $f['v']['purpose']);
same('E-Mail wird kleingeschrieben', 'max@example.de', $f['v']['email']);
same('Enddatum fehlt: gleicher Tag', '2026-11-18', $f['v']['end_date']);
same('Ein Einzeltermin', 1, count($f['occurrences']));
same('Beginn in UTC', '2026-11-18 18:00:00', $f['occurrences'][0]['start']);

$bad = static fn(array $over, bool $admin = false) => Form::parse($over + $post, $admin, $nowTs)['errors'];
check('Zweck fehlt', $bad(['purpose' => '']) !== []);
check('Zweck zu lang', $bad(['purpose' => str_repeat('x', 151)]) !== []);
check('Name fehlt', $bad(['name' => '']) !== []);
check('Name ist bei Admins optional', $bad(['name' => '', 'email' => ''], true) === []);
check('E-Mail ungültig', $bad(['email' => 'abc']) !== []);
check('Keine Ressource', $bad(['resources' => []]) !== []);
check('Unbekannte Ressource', $bad(['resources' => ['99999']]) !== []);
check('Uhrzeit nicht im Raster', $bad(['start_time' => '19:15']) !== []);
check('Ende vor Beginn', $bad(['end_time' => '18:30']) !== []);
check('Ende gleich Beginn', $bad(['end_time' => '19:00']) !== []);
check('Beginn in der Vergangenheit', $bad(['start_date' => '2026-11-10']) !== []);
check('Admin darf in die Vergangenheit', $bad(['start_date' => '2026-11-10', 'end_date' => '2026-11-10'], true) === []);
check('Zu lange Dauer (Nutzer)', $bad(['end_date' => '2026-12-20']) !== []);
check('Admin: Dauer unbegrenzt', $bad(['end_date' => '2026-12-20'], true) === []);
check('Zu weit in der Zukunft (Nutzer)', $bad(['start_date' => '2028-01-10', 'end_date' => '2028-01-10']) !== []);
check('Datum im deutschen Format wird akzeptiert', Form::date('18.11.2026') === '2026-11-18');
check('Ungültiges Datum', Form::date('31.02.2026') === '');
$f = Form::parse(['all_day' => '1', 'start_date' => '2026-11-18', 'end_date' => '2026-11-19', 'start_time' => '', 'end_time' => ''] + $post, false, $nowTs);
same('Ganztägig ohne Uhrzeiten', [], $f['errors']);
$f = Form::parse(['rec_type' => 'weekly', 'rec_weekdays' => ['3'], 'rec_end' => 'count', 'rec_count' => '4'] + $post, false, $nowTs);
same('Wöchentliche Serie: 4 Termine', 4, count($f['occurrences']));
check('Serie ohne Wochentag wird abgelehnt', Form::parse(['rec_type' => 'weekly', 'rec_weekdays' => [], 'rec_end' => 'count'] + $post, false, $nowTs)['errors'] !== []);
check('Serie ohne Ende wird abgelehnt', Form::parse(['rec_type' => 'weekly', 'rec_weekdays' => ['3'], 'rec_end' => 'until', 'rec_until' => ''] + $post, false, $nowTs)['errors'] !== []);

// ------------------------------------------------------------------------------------------------
section('Termine: Konflikte, Serien, Überschreiben');

$series = static fn(?string $email = 'ersteller@example.de'): array => ['token_hash' => hash('sha256', Security::token()), 'name' => 'Ersteller', 'email' => $email, 'recurrence' => null, 'user_id' => null];
$day = static fn(string $d, string $from, string $to): array => ['date' => $d, 'start' => Time::localToUtc($d, $from), 'end' => Time::localToUtc($d, $to)];

$r1 = Service::create($series(), 'Übung', false, [$day('2026-11-18', '19:00', '21:00')], [$rSR, $rLF], 'strict');
check('Erste Buchung gelingt', $r1['ok'] && count($r1['bookingIds']) === 1, $r1['error']);
$b1 = $r1['bookingIds'][0];
same('Ressourcen gespeichert', 2, (int)Db::value('SELECT COUNT(*) FROM booking_resources WHERE booking_id = ?', [$b1]));

$r2 = Service::create($series(), 'Doppelt', false, [$day('2026-11-18', '20:00', '22:00')], [$rLF, $rMTW], 'strict');
check('Überschneidung auf einer gemeinsamen Ressource wird abgelehnt', !$r2['ok'] && $r2['error'] === 'conflict');
same('Alles oder nichts: auch MTW ist nicht gebucht', 0, (int)Db::value('SELECT COUNT(*) FROM booking_resources WHERE resource_id = ?', [$rMTW]));
same('Die Meldung nennt die belegte Ressource', 'LF 20', $r2['skipped'][0]['conflicts'][0]['resource_name']);
same('Es wurde keine Serie angelegt', 1, (int)Db::value('SELECT COUNT(*) FROM booking_series'));

$r3 = Service::create($series(), 'Direkt danach', false, [$day('2026-11-18', '21:00', '22:00')], [$rSR, $rLF], 'strict');
check('Direkt aufeinanderfolgende Termine sind erlaubt', $r3['ok'], $r3['error']);
$r4 = Service::create($series(), 'Davor', false, [$day('2026-11-18', '18:00', '19:00')], [$rSR], 'strict');
check('Ende gleich Beginn ist erlaubt (davor)', $r4['ok'], $r4['error']);
$r5 = Service::create($series(), 'Andere Ressource', false, [$day('2026-11-18', '19:00', '21:00')], [$rHalle, $rMTW], 'strict');
check('Gleiche Zeit, andere Ressourcen: erlaubt', $r5['ok'], $r5['error']);
$r6 = Service::create($series(), 'Ganztägig', true, [['date' => '2026-11-18', 'start' => Time::localToUtc('2026-11-18', '00:00'), 'end' => Time::localToUtc('2026-11-19', '00:00')]], [$rHalle], 'strict');
check('Ganztägig kollidiert mit Termin in der Halle', !$r6['ok']);

// Deaktivierte Ressource
Db::run('UPDATE resources SET active = 0 WHERE id = ?', [$rMTW]);
$r7 = Service::create($series(), 'Mit MTW', false, [$day('2026-11-20', '19:00', '20:00')], [$rMTW], 'strict');
check('Deaktivierte Ressource ist nicht buchbar', !$r7['ok']);
Db::run('UPDATE resources SET active = 1 WHERE id = ?', [$rMTW]);

// Serie mit Konflikt: nur freie Termine
$occs = Planner::occurrences('2026-11-18', '19:00', '2026-11-18', '21:00', false, ['type' => 'weekly', 'interval' => 1, 'weekdays' => [3], 'count' => 3], '2027-12-31');
$prev = Service::preview($occs, [$rSR]);
same('Vorschau: erster Termin kollidiert, die anderen sind frei', [true, false, false], array_map(static fn($p) => $p['conflicts'] !== [], $prev));
$r8 = Service::create(['recurrence' => ['type' => 'weekly']] + $series(), 'Serie', false, $occs, [$rSR], 'strict');
check('Serie im Modus "alles oder nichts" wird abgelehnt', !$r8['ok']);
$r9 = Service::create(['recurrence' => ['type' => 'weekly']] + $series(), 'Serie', false, $occs, [$rSR], 'skip');
check('Serie im Modus "nur freie" bucht die freien Termine', $r9['ok'] && count($r9['bookingIds']) === 2 && count($r9['skipped']) === 1, $r9['error']);
same('Alle Termine einer Serie hängen an einer Serie', 1, (int)Db::value('SELECT COUNT(DISTINCT series_id) FROM bookings WHERE id IN (' . implode(',', $r9['bookingIds']) . ')'));

// Überschneidungen innerhalb einer Serie (zweitägig, täglich)
$occs2 = Planner::occurrences('2026-12-01', '10:00', '2026-12-02', '12:00', false, ['type' => 'weekly', 'interval' => 1, 'weekdays' => [1, 2, 3], 'count' => 3], '2027-12-31');
$r10 = Service::create(['recurrence' => ['type' => 'weekly']] + $series(), 'Überlappend', false, $occs2, [$rMTW], 'skip');
check('Überlappende Termine derselben Serie werden nicht doppelt gebucht', $r10['ok'] && count($r10['bookingIds']) === 2 && count($r10['skipped']) === 1, json_encode($r10['skipped']));

// Überschreiben durch Admin
$ov = Service::create(['token_hash' => null, 'name' => null, 'email' => null, 'recurrence' => null, 'user_id' => 1], 'Wichtig', false, [$day('2026-11-18', '20:00', '20:30')], [$rLF], 'override');
check('Überschreiben gelingt', $ov['ok'], $ov['error']);
same('Der überschriebene Termin verliert nur LF 20', [$rSR], array_map(static fn($r) => (int)$r['id'], Repository::find($b1)['resources']));
same('Ein Hinweis für den Ersteller', ['ersteller@example.de', ['LF 20'], false], [$ov['notices'][0]['email'], $ov['notices'][0]['resources'], $ov['notices'][0]['deleted']]);
$ov2 = Service::create(['token_hash' => null, 'name' => null, 'email' => null, 'recurrence' => null, 'user_id' => 1], 'Alles weg', false, [$day('2026-11-18', '19:00', '21:00')], [$rHalle, $rMTW], 'override');
check('Termin ohne verbleibende Ressource wird gelöscht', $ov2['ok'] && Repository::find($r5['bookingIds'][0]) === null);
same('Hinweis: Termin gelöscht', true, $ov2['notices'][0]['deleted']);
same('Dessen Serie ist mit Name und E-Mail gelöscht', 0, (int)Db::value('SELECT COUNT(*) FROM booking_series WHERE id = ?', [$r5['seriesId']]));
same('Admin-Termin ohne Kontakt erzeugt keinen Hinweis', [], Service::create($series(null), 'x', false, [$day('2026-11-18', '19:00', '19:30')], [$rHalle], 'override')['notices']);

// Ändern
$up = Service::update($r3['bookingIds'][0], 'Verschoben', false, Time::localToUtc('2026-11-18', '22:00'), Time::localToUtc('2026-11-18', '23:00'), [$rSR], 'strict');
check('Ändern auf freien Zeitraum', $up['ok'], $up['error']);
same('Zweck geändert', 'Verschoben', Repository::find($r3['bookingIds'][0])['purpose']);
$up = Service::update($r3['bookingIds'][0], 'Kollision', false, Time::localToUtc('2026-11-18', '19:30'), Time::localToUtc('2026-11-18', '20:30'), [$rSR], 'strict');
check('Ändern in einen belegten Zeitraum wird abgelehnt', !$up['ok'] && $up['error'] === 'conflict');
same('Der Termin blieb unverändert', 'Verschoben', Repository::find($r3['bookingIds'][0])['purpose']);
$up = Service::update($b1, 'Eigener Zeitraum', false, Time::localToUtc('2026-11-18', '19:00'), Time::localToUtc('2026-11-18', '21:00'), [$rSR], 'strict');
check('Ändern ignoriert den Termin selbst', $up['ok'], $up['error']);

// Löschen
Service::delete($b1);
same('Gelöscht samt Ressourcen', 0, (int)Db::value('SELECT COUNT(*) FROM booking_resources WHERE booking_id = ?', [$b1]));
same('Serie ohne Termine verschwindet', 0, (int)Db::value('SELECT COUNT(*) FROM booking_series WHERE id = ?', [$r1['seriesId']]));

// Listen
Db::run('DELETE FROM bookings'); Db::run('DELETE FROM booking_series');
foreach ([['2026-11-10', '08:00', '09:00'], ['2026-11-16', '09:00', '12:00'], ['2026-11-17', '19:00', '20:00'], ['2026-12-30', '19:00', '20:00'], ['2027-03-01', '19:00', '20:00']] as $i => [$d, $a, $b]) {
    Service::create($series(), 'Termin ' . $i, false, [$day($d, $a, $b)], [$rSR], 'strict');
}
$nowUtc = '2026-11-16 10:00:00';
same('Liste: laufender und künftige, nicht vergangene', ['Termin 1', 'Termin 2', 'Termin 3', 'Termin 4'], array_column(Repository::upcoming($nowUtc, null, 10), 'purpose'));
same('Liste: nur innerhalb von 6 Wochen', ['Termin 1', 'Termin 2'], array_column(Repository::upcoming($nowUtc, gmdate('Y-m-d H:i:s', strtotime($nowUtc . ' UTC') + 42 * 86400), 10), 'purpose'));
same('Anzahl der kommenden Termine', 4, Repository::countUpcoming($nowUtc));
same('Liste mit Begrenzung', 2, count(Repository::upcoming($nowUtc, null, 2)));
same('Liste ohne Begrenzung (null)', 4, count(Repository::upcoming($nowUtc, null, null)));
check('Liste enthält Ressourcen, aber keine Kontaktdaten', isset(Repository::upcoming($nowUtc, null, 1)[0]['resources']) && !isset(Repository::upcoming($nowUtc, null, 1)[0]['contact_email']));
same('Belegte Ressourcen im Zeitraum', [$rSR], Repository::busyResourceIds(Time::localToUtc('2026-11-17', '19:00'), Time::localToUtc('2026-11-17', '19:30')));
same('Keine belegten Ressourcen im freien Zeitraum', [], Repository::busyResourceIds(Time::localToUtc('2026-11-17', '20:00'), Time::localToUtc('2026-11-17', '21:00')));

// ------------------------------------------------------------------------------------------------
section('Zugangslinks, Einbettung, Aufräumen');

use App\Access;
use App\Embed;
use App\Maintenance;

$t0 = 1800000000;
$tok = Access::token('buchen', $t0, 1800);
same('Gültiger Link liefert das Ziel', 'buchen', Access::verify($tok, $t0 + 100));
same('Link für die Gesamtliste', 'alle', Access::verify(Access::token('alle', $t0, 60), $t0));
same('Link nur zur Ansicht (ohne Buchen)', 'ansicht', Access::verify(Access::token('ansicht', $t0, 60), $t0));
same('Ansichtslink führt zur Gesamtliste', '/alle', Access::TARGETS['ansicht']);
same('Abgelaufener Link wird abgelehnt', null, Access::verify($tok, $t0 + 1801));
same('Genau zur Ablaufzeit noch gültig', 'buchen', Access::verify($tok, $t0 + 1800));
$tampered = substr($tok, 0, -1) . (substr($tok, -1) === 'A' ? 'B' : 'A');
same('Veränderter Link wird abgelehnt', null, Access::verify($tampered, $t0));
$other = Access::token('alle', $t0, 1800);
same('Signatur eines anderen Links passt nicht', null, Access::verify(substr($tok, 0, 43) . substr($other, 43), $t0));
same('Zu kurzer Link', null, Access::verify('abc', $t0));
same('Unzulässige Zeichen', null, Access::verify($tok . '!', $t0));
same('Unbekanntes Ziel wird nicht akzeptiert', null, Access::verify(Access::token('admin', $t0, 60), $t0));
check('Link passt in die Routenvorgabe (16–128 Zeichen aus A-Za-z0-9_-)', (bool)preg_match('/^[A-Za-z0-9_-]{16,128}$/', $tok), $tok);
config('https://x.test/', true, ['app_key' => str_repeat('z', 40)]);
same('Mit anderem Schlüssel ungültig', null, Access::verify($tok, $t0));
config();

check('Host exakt', Embed::hostAllowed('app.divera247.com', ['app.divera247.com']));
check('Host groß geschrieben', Embed::hostAllowed('APP.Divera247.com', ['app.divera247.com']));
check('Fremder Host', !Embed::hostAllowed('evil.example', ['app.divera247.com']));
check('Anhängsel wird nicht akzeptiert', !Embed::hostAllowed('app.divera247.com.evil.example', ['app.divera247.com']));
check('Vorangestelltes Anhängsel wird nicht akzeptiert', !Embed::hostAllowed('evilapp.divera247.com', ['app.divera247.com']));
check('Platzhalter: Subdomain', Embed::hostAllowed('a.beispiel.de', ['*.beispiel.de']));
check('Platzhalter: nicht die Hauptdomain', !Embed::hostAllowed('beispiel.de', ['*.beispiel.de']));
check('Platzhalter: nicht ähnlich endend', !Embed::hostAllowed('xbeispiel.de', ['*.beispiel.de']));

Settings::set('embed_check', '0');
same('Prüfung aus: alles erlaubt', null, Embed::check([]));
Settings::set('embed_check', '1');
Settings::set('embed_hosts', "app.divera247.com\n*.example.org");
same('Erlaubter Absender im iframe', null, Embed::check(['HTTP_REFERER' => 'https://app.divera247.com/x?y=1', 'HTTP_SEC_FETCH_DEST' => 'iframe']));
same('Ältere Browser ohne Sec-Fetch-Dest, mit Referer', null, Embed::check(['HTTP_REFERER' => 'https://app.divera247.com/']));
same('Ohne Referer', 'kein_referer', Embed::check(['HTTP_SEC_FETCH_DEST' => 'iframe'])['reason'] ?? null);
same('Direktaufruf im Browser', 'kein_iframe', Embed::check(['HTTP_REFERER' => 'https://app.divera247.com/', 'HTTP_SEC_FETCH_DEST' => 'document'])['reason'] ?? null);
same('Fremder Absender', 'absender_nicht_erlaubt', Embed::check(['HTTP_REFERER' => 'https://x.test/', 'HTTP_SEC_FETCH_DEST' => 'iframe'])['reason'] ?? null);
same('frame-ancestors', 'https://app.divera247.com https://*.example.org', Embed::frameAncestors());
Db::run('DELETE FROM embed_log');
Embed::log(['reason' => 'kein_referer', 'referer_host' => '', 'fetch_dest' => 'iframe', 'message' => ''], 'TestBrowser');
Embed::log(['reason' => 'kein_referer', 'referer_host' => '', 'fetch_dest' => 'iframe', 'message' => ''], 'TestBrowser');
same('Protokoll: höchstens ein Eintrag pro Minute', 1, (int)Db::value('SELECT COUNT(*) FROM embed_log'));
$oldKey = Settings::get('embed_key');
$newKey = Embed::renewKey();
check('Neuer Schlüssel, alter ungültig', $newKey !== $oldKey && Embed::keyValid($newKey) && !Embed::keyValid($oldKey) && !Embed::keyValid(''));
Settings::set('embed_check', '0');

// Aufräumen
Db::run('DELETE FROM bookings'); Db::run('DELETE FROM booking_series');
$nowTs = strtotime('2026-11-16 12:00:00 UTC');
$mk = static function (string $purpose, string $end, ?string $email) use ($rSR): void {
    Db::run('INSERT INTO booking_series (contact_name, contact_email, created_at) VALUES (?, ?, ?)', [$email ? 'X' : null, $email, '2026-01-01 00:00:00']);
    $sid = (int)Db::value('SELECT MAX(id) FROM booking_series');
    Db::run('INSERT INTO bookings (series_id, purpose, starts_at, ends_at, all_day, created_at, updated_at) VALUES (?, ?, ?, ?, 0, ?, ?)', [$sid, $purpose, $end, $end, '2026-01-01 00:00:00', '2026-01-01 00:00:00']);
    $bid = (int)Db::value('SELECT MAX(id) FROM bookings');
    Db::run('INSERT INTO booking_resources (booking_id, resource_id) VALUES (?, ?)', [$bid, $rSR]);
};
$mk('alt', '2026-11-08 10:00:00', 'alt@example.de');       // 8 Tage nach Ende
$mk('knapp', '2026-11-10 10:00:00', 'knapp@example.de');   // 6 Tage nach Ende
$mk('kommt', '2026-11-20 10:00:00', 'neu@example.de');
Db::run('INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, ?, ?)', ['alt', $nowTs - 3 * 86400, 1]);
Db::run('INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, ?, ?)', ['neu', $nowTs - 60, 1]);
Db::run('INSERT INTO audit_log (created_at, actor, action, details) VALUES (?, ?, ?, ?)', [gmdate('Y-m-d H:i:s', $nowTs - 400 * 86400), 'x', 'alt', '']);
Db::run('INSERT INTO audit_log (created_at, actor, action, details) VALUES (?, ?, ?, ?)', [gmdate('Y-m-d H:i:s', $nowTs - 10 * 86400), 'x', 'neu', '']);
Db::run('INSERT INTO password_resets (token_hash, user_id, expires_at, created_at) VALUES (?, 1, ?, ?)', [str_repeat('a', 64), gmdate('Y-m-d H:i:s', $nowTs - 10), '2026-01-01 00:00:00']);
Settings::set('retention_days', '7');
Settings::set('last_cleanup', '');
$r = Maintenance::runIfDue($nowTs);
check('Aufräumen läuft beim ersten Aufruf des Tages', is_array($r));
same('Verbleibende Termine', ['knapp', 'kommt'], array_column(Db::all('SELECT purpose FROM bookings ORDER BY purpose'), 'purpose'));
same('Serie mit Name/E-Mail des gelöschten Termins ist weg', ['knapp@example.de', 'neu@example.de'], array_column(Db::all('SELECT contact_email FROM booking_series ORDER BY contact_email'), 'contact_email'));
same('Alte Ressourcenzuordnungen sind weg', 2, (int)Db::value('SELECT COUNT(*) FROM booking_resources'));
same('Alte Zähler gelöscht, neue bleiben', ['neu'], array_column(Db::all('SELECT bucket FROM rate_limits'), 'bucket'));
same('Protokoll: nur der neue Eintrag bleibt', ['neu'], array_column(Db::all("SELECT action FROM audit_log WHERE action IN ('alt','neu')"), 'action'));
same('Abgelaufene Passwort-Links gelöscht', 0, (int)Db::value('SELECT COUNT(*) FROM password_resets'));
same('Am selben Tag nicht noch einmal', null, Maintenance::runIfDue($nowTs + 3600));
check('Am nächsten Tag wieder', is_array(Maintenance::runIfDue($nowTs + 86400 + 7200)));
Settings::set('retention_days', '7');

// ------------------------------------------------------------------------------------------------
section('Migrator, auth_epoch, zentrale CSRF-Prüfung, Einladung');

same('Schema-Version der Neuinstallation', (string)Migrator::VERSION, Settings::get('schema_version'));
same('Ohne neue Schritte passiert nichts', 0, Migrator::run());

$ran = [];
$steps = [
    3 => ['Spalte a', static function () use (&$ran): void { $ran[] = 3; }],
    4 => ['Spalte b', static function () use (&$ran): void { $ran[] = 4; }],
];
same('Zwei Schritte werden ausgeführt', 2, Migrator::run($steps, 4));
same('Reihenfolge der Schritte', [3, 4], $ran);
same('Schema-Version steht danach auf 4', '4', Settings::get('schema_version'));
same('Zweiter Lauf tut nichts mehr', 0, Migrator::run($steps, 4));
$logged = Db::one("SELECT actor, details FROM audit_log WHERE action = 'datenbank_aktualisiert' ORDER BY id DESC LIMIT 1");
check('Update steht im Protokoll', $logged !== null && str_contains((string)$logged['details'], '2 → 4') && $logged['actor'] === '(System)', json_encode($logged));

$fail = true;
$steps4 = [
    5 => ['Gut', static function (): void {}],
    6 => ['Kaputt', static function () use (&$fail): void { if ($fail) { throw new RuntimeException('Spalte fehlt'); } }],
];
$threw = false;
$prev = ini_set('error_log', sys_get_temp_dir() . '/migrator-test.log');
try {
    Migrator::run($steps4, 6, false);
} catch (RuntimeException) {
    $threw = true;
}
ini_set('error_log', (string)$prev);
check('Fehler eines Schritts bricht ab', $threw);
same('Erfolgreiche Schritte bleiben, der fehlgeschlagene nicht', '5', Settings::get('schema_version'));
$fail = false;
same('Nach der Korrektur läuft nur der offene Schritt', 1, Migrator::run($steps4, 6, false));
same('Schema-Version steht danach auf 6', '6', Settings::get('schema_version'));
Settings::set('schema_version', (string)Migrator::VERSION);
check('schema.sql und Migrator-Version passen zusammen (auth_epoch vorhanden)', str_contains((string)file_get_contents(APP_ROOT . '/install/schema.sql'), 'auth_epoch'));

// auth_epoch
$uid = (int)Db::value("SELECT id FROM users WHERE LOWER(email) = 'admin@example.de'");
$before = (int)Db::value('SELECT auth_epoch FROM users WHERE id = ?', [$uid]);
Db::run('UPDATE users SET failed_logins = 3 WHERE id = ?', [$uid]);
Auth::setPassword($uid, 'Neues-Passwort-77');
same('Passwortänderung zählt auth_epoch hoch', $before + 1, (int)Db::value('SELECT auth_epoch FROM users WHERE id = ?', [$uid]));
same('Fehlversuche werden zurückgesetzt', 0, (int)Db::value('SELECT failed_logins FROM users WHERE id = ?', [$uid]));
check('Neues Passwort wirkt', Auth::attempt('admin@example.de', 'Neues-Passwort-77')[0] !== null);
Auth::setPassword($uid, 'Start-Passwort-1');
same('Jede Änderung zählt weiter', $before + 2, (int)Db::value('SELECT auth_epoch FROM users WHERE id = ?', [$uid]));

// Router: jede POST-Route wird zentral auf CSRF geprüft
$router = Routes::build();
$prop = new ReflectionProperty($router, 'routes');
$prop->setAccessible(true);
$routes = $prop->getValue($router);
$post = array_values(array_filter($routes, static fn(array $r): bool => $r[0] === 'POST'));
check('POST-Routen vorhanden', count($post) > 20);
check('Jede Route hat eine gültige Rolle', count(array_filter($routes, static fn(array $r): bool => !in_array($r[3], Router::ROLES, true))) === 0);
check('Jede POST-Route hat eine gültige CSRF-Art', count(array_filter($post, static fn(array $r): bool => !in_array(Router::csrfModeFor($r[3]), Router::CSRF_MODES, true))) === 0);
$byRole = [];
foreach ($routes as $r) {
    $byRole[$r[3]][] = $r[0] . ' ' . $r[4];
}
$publicAdmin = array_filter($byRole['public'] ?? [], static fn(string $p): bool => str_contains($p, ' /admin'));
sort($publicAdmin);
same('Öffentliche Seiten unter /admin: nur Anmeldung und Passwort-Seiten', [
    'GET /admin/login', 'GET /admin/passwort-neu/{token}', 'GET /admin/passwort-vergessen',
    'POST /admin/login', 'POST /admin/logout', 'POST /admin/passwort-neu/{token}', 'POST /admin/passwort-vergessen',
], array_values($publicAdmin));
check('Alle übrigen Seiten unter /admin verlangen einen Admin', count(array_filter($routes, static fn(array $r): bool => str_starts_with($r[4], '/admin') && $r[3] !== 'admin' && !in_array($r[0] . ' ' . $r[4], $publicAdmin, true))) === 0);
same('Gesamtliste verlangt nur eine Nutzer-Sitzung', ['GET /alle'], $byRole['access'] ?? []);
same('Buchungsseiten verlangen Sitzung mit Buchen-Freigabe', 5, count($byRole['book'] ?? []));
same('Buchungsrolle prüft CSRF wie die Nutzer-Sitzung', 'access', Router::csrfModeFor('book'));
check('Alle Buchungs-Routen (/buchen, /api/frei) haben die Rolle book', count(array_filter($routes, static fn(array $r): bool => (str_starts_with($r[4], '/buchen') || $r[4] === '/api/frei') && $r[3] !== 'book')) === 0);
same('Bearbeitungslink-Seiten', 5, count($byRole['token'] ?? []));
check('Seiten ohne Rolle sind Admin-Seiten (sicherer Standard)', (function (): bool {
    $r = new Router();
    $r->get('/neu', static fn() => null);
    $p = new ReflectionProperty($r, 'routes');
    $p->setAccessible(true);
    return $p->getValue($r)[0][3] === 'admin';
})());
$threw = false;
try {
    (new Router())->post('/x', static fn() => null, 'keine');
} catch (InvalidArgumentException) {
    $threw = true;
}
check('Unbekannte Rolle wird abgelehnt', $threw);
check('Controller prüfen CSRF nicht mehr einzeln', trim((string)shell_exec('grep -rl "Auth::verifyCsrf" ' . escapeshellarg(APP_ROOT . '/src/Controller') . ' 2>/dev/null')) === '');

// Einladung
$u = ['id' => $uid, 'email' => 'admin@example.de', 'display_name' => 'Admin'];
[, , $link] = AccountMail::sendInvitation($u);
check('Einladung liefert einen Link zum Festlegen des Passworts', (bool)preg_match('#passwort-neu(/|%2F)[A-Za-z0-9_-]{30,}#', $link), $link);
$exp = strtotime((string)Db::value('SELECT expires_at FROM password_resets WHERE user_id = ?', [$uid]) . ' UTC') - time();
check('Einladung gilt 7 Tage', abs($exp - 7 * 86400) < 120, (string)$exp);
[, , $link2] = AccountMail::sendResetLink($u);
$exp = strtotime((string)Db::value('SELECT expires_at FROM password_resets WHERE user_id = ?', [$uid]) . ' UTC') - time();
check('Zurücksetzen gilt 60 Minuten', abs($exp - 3600) < 120, (string)$exp);
Db::run('DELETE FROM password_resets');

// ------------------------------------------------------------------------------------------------
section('Protokoll');

Db::run('DELETE FROM audit_log');
same('diff zeigt nur Geändertes als „alt → neu“', 'Name: Alt → Neu', Audit::diff(['Name' => 'Alt', 'Ort' => 'x'], ['Name' => 'Neu', 'Ort' => 'x']));
same('diff ohne Änderung ist leer', '', Audit::diff(['a' => '1'], ['a' => '1']));
same('diff zeigt leere Werte', 'Kürzel: (leer) → KT', Audit::diff(['Kürzel' => ''], ['Kürzel' => 'KT']));
$d = Audit::diff(['SMTP-Passwort' => 'geheim-alt'], ['SMTP-Passwort' => 'geheim-neu'], ['SMTP-Passwort']);
check('diff verrät keine geheimen Werte', $d === 'SMTP-Passwort: geändert' && !str_contains($d, 'geheim-'));
check('diff kürzt lange Werte', mb_strlen(Audit::diff(['a' => ''], ['a' => str_repeat('x', 500)])) < 120);
same('diff: Zeilenumbrüche werden zu Kommas', 'h: (leer) → a, b', Audit::diff(['h' => ''], ['h' => "a\r\nb"]));

foreach (['=1+1', '+1', '-1', '@x', "\tx", "\rx"] as $cell) {
    check('CSV-Zelle gegen Formeln gesichert: ' . json_encode($cell), str_starts_with(Audit::csvCell($cell), "'"));
}
same('CSV-Zelle normal bleibt', 'Normal = ok', Audit::csvCell('Normal = ok'));
same('CSV-Zelle leer bleibt leer', '', Audit::csvCell(''));

// Fehler beim Protokollieren dürfen die Aktion nicht abbrechen
$prevLog = ini_get('error_log');
ini_set('error_log', '/dev/null');
Db::run('ALTER TABLE audit_log RENAME TO audit_log_x');
$thrown = false;
try {
    Audit::log('anmeldung', 'test');
} catch (\Throwable) {
    $thrown = true;
}
Db::run('ALTER TABLE audit_log_x RENAME TO audit_log');
ini_set('error_log', (string)$prevLog);
check('Fehler beim Protokollieren wirft keine Ausnahme', !$thrown);

// Filter
Db::run('DELETE FROM audit_log');
$ins = static fn(string $at, string $actor, string $action, string $details) => Db::run('INSERT INTO audit_log (created_at, actor, action, details) VALUES (?, ?, ?, ?)', [$at, $actor, $action, $details]);
$ins('2026-11-01 10:00:00', 'Anna', 'anmeldung', '');
$ins('2026-11-10 23:30:00', 'Bernd', 'ressource_geaendert', 'Name: A → B');
$ins('2026-11-11 10:00:00', 'Anna', 'ressource_geaendert', '100% sicher_ok');
$ins('2026-11-20 10:00:00', 'Cem (Buchende/r)', 'buchung_angelegt', 'Übung');
$count = static function (array $get): int {
    [$c, $p] = Audit::where(Audit::filterFrom($get));
    return (int)Db::value('SELECT COUNT(*) FROM audit_log WHERE ' . $c, $p);
};
same('Filter: ohne Angaben alles', 4, $count([]));
same('Filter: Aktion', 2, $count(['aktion' => 'ressource_geaendert']));
same('Filter: unbekannte Aktion wird verworfen', 4, $count(['aktion' => "x' OR 1=1 --"]));
same('Filter: Benutzer', 2, $count(['benutzer' => 'Anna']));
same('Filter: Zeitraum von (10.11. 23:30 UTC ist schon der 11.11. Ortszeit)', 3, $count(['von' => '2026-11-11']));
same('Filter: Zeitraum bis (Ortszeit, Tag eingeschlossen)', 3, $count(['bis' => '2026-11-11']));
same('Filter: ein einzelner Ortstag', 2, $count(['von' => '2026-11-11', 'bis' => '2026-11-11']));
same('Filter: ungültiges Datum wird verworfen', 4, $count(['von' => '31.02.2026', 'bis' => 'abc']));
same('Filter: Suche', 1, $count(['q' => 'Übung']));
same('Filter: % wird nicht als Platzhalter gedeutet', 1, $count(['q' => '100%']));
same('Filter: _ wörtlich gefunden', 1, $count(['q' => 'sicher_']));
same('Filter: _ als Treffer nur wörtlich', 0, $count(['q' => 'Ü_ung']));
same('Filter: Kombination', 1, $count(['aktion' => 'ressource_geaendert', 'benutzer' => 'Anna']));
check('Alle Aktionen der Anwendung haben einen Anzeigenamen', (function (): bool {
    $src = '';
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APP_ROOT . '/src')) as $f) {
        if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
            $src .= file_get_contents($f->getPathname());
        }
    }
    preg_match_all("/Audit::log\\('([a-z_]+)'/", $src, $m);
    preg_match_all("/\\? 'einladung_gesendet' : 'passwortlink_gesendet'/", $src, $m2);
    foreach (array_unique($m[1]) as $a) {
        if (!isset(Audit::LABELS[$a])) {
            echo "  fehlt: $a\n";
            return false;
        }
    }
    return count($m[1]) > 15;
})());

// Fehlanmeldung wird protokolliert
Db::run('DELETE FROM audit_log');
Db::run('DELETE FROM rate_limits');
$_SERVER['REMOTE_ADDR'] = '198.51.100.77';
Auth::attempt('admin@example.de', 'Falsches-Passwort-123');
$row = Db::one("SELECT actor, details FROM audit_log WHERE action = 'anmeldung_fehlgeschlagen'");
check('Fehlanmeldung steht im Protokoll', $row !== null && str_contains($row['details'], 'admin@example.de') && str_contains($row['details'], 'Passwort falsch'));
check('Fehlanmeldung enthält nicht das eingegebene Passwort', !str_contains((string)$row['details'], 'Falsches-Passwort'));
Auth::attempt('MeinGeheimesPasswort 123', 'x');
check('Eingabe, die keine E-Mail-Adresse ist, wird nicht übernommen', (int)Db::value("SELECT COUNT(*) FROM audit_log WHERE details LIKE '%MeinGeheimes%'") === 0);
for ($i = 0; $i < 10; $i++) {
    Auth::attempt('flut@example.de', 'x');
}
check('Fehlanmeldungen einer Adresse überfluten das Protokoll nicht', (int)Db::value("SELECT COUNT(*) FROM audit_log WHERE action = 'anmeldung_fehlgeschlagen'") <= 6);
Db::run('DELETE FROM rate_limits');
Db::run("UPDATE users SET failed_logins = 0, locked_until = NULL");

// Wartungslauf
Db::run('DELETE FROM audit_log');
Settings::set('last_cleanup', '');
Maintenance::runIfDue(time());
$w = Db::one("SELECT actor, details FROM audit_log WHERE action = 'wartung'");
check('Wartungslauf wird protokolliert', $w !== null && $w['actor'] === '(System)' && str_contains($w['details'], 'Buchungen: '));
Settings::set('last_cleanup', '');
Settings::set('audit_retention_months', '0');
Db::run('INSERT INTO audit_log (created_at, actor, action, details) VALUES (?, ?, ?, ?)', ['2000-01-01 00:00:00', 'x', 'anmeldung', 'uralt']);
Maintenance::runIfDue(time());
check('Aufbewahrung 0 = unbegrenzt: alte Einträge bleiben', (int)Db::value("SELECT COUNT(*) FROM audit_log WHERE details = 'uralt'") === 1);
Settings::set('audit_retention_months', '12');
Settings::set('last_cleanup', '');
Maintenance::runIfDue(time());
check('Aufbewahrung 12 Monate: uralte Einträge werden gelöscht', (int)Db::value("SELECT COUNT(*) FROM audit_log WHERE details = 'uralt'") === 0);

// ------------------------------------------------------------------------------------------------
section('Divera-Termine');

use App\Divera\Client;
use App\Divera\Events;
use App\Booking\Service as DiveraBookingService;

check('Host: app.divera247.com erlaubt', Client::validHost('app.divera247.com'));
check('Host: divera247.com erlaubt', Client::validHost('divera247.com'));
check('Host: fremder Host abgelehnt', !Client::validHost('divera247.com.evil.example'));
check('Host: mit Pfad abgelehnt', !Client::validHost('app.divera247.com/x'));
check('Host: mit https:// abgelehnt', !Client::validHost('https://app.divera247.com'));
check('Host: leer abgelehnt', !Client::validHost(''));
check('Host: IP-Adresse abgelehnt', !Client::validHost('127.0.0.1'));

$secretKey = 'TESTKEY-abcdefghijklmnop_1234';
$t0 = strtotime('+3 days 17:00 UTC');
$sample = static function () use ($t0): string {
    // Frei erfundene Termine im Aufbau der Divera-Antwort (inkl. Personenfelder, die nie gespeichert werden dürfen)
    $item = static fn(int $id, string $title, int $s, int $e, array $more = []): array => $more + [
        'id' => $id, 'title' => $title, 'text' => 'Treffpunkt Gerätehaus, Ansprechperson PERSON-GEHEIM', 'address' => 'Musterweg 1, Musterstadt',
        'start' => $s, 'end' => $e, 'fullday' => false, 'days' => 1, 'archive' => false, 'deleted' => false, 'hidden' => false, 'group' => [11, 12],
        'author_id' => 4711, 'ucr_addressed' => [1, 2, 3], 'ucr_read' => [1], 'participation' => ['MAIL-GEHEIM@example.de'], 'lat' => 48.1, 'lng' => 11.5,
    ];
    return json_encode(['success' => true, 'data' => ['items' => [
        '101' => $item(101, 'Übungsabend', $t0, $t0 + 7200),
        '102' => $item(102, 'Gelöschter Termin', $t0, $t0 + 3600, ['deleted' => true]),
        '103' => $item(103, 'Archivierter Termin', $t0, $t0 + 3600, ['archive' => true]),
        '104' => $item(104, 'Versteckter Termin', $t0 + 86400, $t0 + 90000, ['hidden' => true]),
        '105' => $item(105, 'Tag der offenen Tür', strtotime('+5 days 00:00 Europe/Berlin'), strtotime('+6 days 00:00 Europe/Berlin'), ['fullday' => true]),
        '106' => $item(106, '', $t0, $t0 + 3600),
        '107' => $item(107, str_repeat('Ä', 300), $t0 + 172800, $t0 + 176400),
        '108' => ['id' => 108, 'title' => 'Ohne Zeit'],
    ]]], JSON_UNESCAPED_UNICODE);
};
$ok200 = static fn(string $body): callable => static fn(string $url): array => ['status' => 200, 'body' => $body, 'error' => '', 'truncated' => false];

$res = Client::fetch('app.divera247.com', $secretKey, false, $ok200($sample()));
check('Abruf mit Beispielantwort gelingt', $res['ok'], $res['error']);
same('Gelöschte, archivierte, leere und unvollständige Termine werden übersprungen (101, 104, 105, 107 bleiben)', [101, 104, 105, 107], array_map(static fn(array $e): int => (int)$e['id'], $res['events']));
same('Statistik: gelöscht', 1, $res['stats']['deleted']);
same('Statistik: archiviert', 1, $res['stats']['archived']);
same('Statistik: unbrauchbar', 2, $res['stats']['invalid']);
same('Statistik: hidden wird gezählt', 1, $res['stats']['hidden']);
same('Statistik: ganztägig', 1, $res['stats']['fullday']);
$e101 = $res['events'][0];
same('Ohne Option kein Text', null, $e101['description']);
same('Ort wird übernommen', 'Musterweg 1, Musterstadt', $e101['address']);
same('Beginn in UTC', gmdate('Y-m-d H:i:s', $t0), $e101['starts_at']);
same('Titel wird auf 200 Zeichen gekürzt', 200, mb_strlen($res['events'][3]['title']));
same('Nur die erlaubten Felder werden übernommen', ['address', 'all_day', 'description', 'ends_at', 'id', 'starts_at', 'title'], (static function () use ($e101): array { $k = array_keys($e101); sort($k); return $k; })());
$withText = Client::fetch('app.divera247.com', $secretKey, true, $ok200($sample()));
check('Mit Option wird der Text übernommen', str_contains((string)$withText['events'][0]['description'], 'Treffpunkt'));

// Zeiten
[$fs, $fe] = Client::times(strtotime('2026-12-10 00:00 Europe/Berlin'), strtotime('2026-12-11 00:00 Europe/Berlin'), true);
same('Ganztägig, Ende um Mitternacht: ein Tag (Beginn)', '2026-12-09 23:00:00', $fs);
same('Ganztägig, Ende um Mitternacht: ein Tag (Ende)', '2026-12-10 23:00:00', $fe);
[$fs, $fe] = Client::times(strtotime('2026-12-10 00:00 Europe/Berlin'), strtotime('2026-12-12 23:59 Europe/Berlin'), true);
same('Ganztägig, Ende 23:59: letzter Tag zählt', '2026-12-12 23:00:00', $fe);
[$s, $e] = Client::times(strtotime('2026-12-10 18:00 UTC'), strtotime('2026-12-10 18:00 UTC'), false);
same('Ende gleich Beginn: 30 Minuten', '2026-12-10 18:30:00', $e);

// Fehlerfälle über Ersatz-Abruf
$fail = static function (array $r): callable { return static fn(string $url): array => $r + ['status' => 0, 'body' => '', 'error' => '', 'truncated' => false]; };
$r = Client::fetch('app.divera247.com', $secretKey, false, $ok200('das ist kein JSON'));
check('Kaputtes JSON wird gemeldet', !$r['ok'] && str_contains($r['error'], 'Format'), $r['error']);
$r = Client::fetch('app.divera247.com', $secretKey, false, $ok200('{"success":true,"data":{}}'));
check('Fehlende Terminliste wird gemeldet', !$r['ok'] && str_contains($r['error'], 'Terminliste'), $r['error']);
$r = Client::fetch('app.divera247.com', $secretKey, false, $ok200('{"success":true,"data":{"items":[]}}'));
check('Leere Liste ist kein Fehler', $r['ok'] && $r['events'] === []);
foreach ([401 => 'lehnt', 403 => 'lehnt', 404 => '404', 429 => 'begrenzt', 500 => 'Fehler', 503 => 'Fehler'] as $code => $word) {
    $r = Client::fetch('app.divera247.com', $secretKey, false, $fail(['status' => $code, 'body' => '{"x":1}']));
    check("HTTP $code wird gemeldet", !$r['ok'] && str_contains($r['error'], $word) && $r['status'] === $code, $r['error']);
}
$r = Client::fetch('app.divera247.com', $secretKey, false, $fail(['error' => 'Timeout bei https://app.divera247.com/api/v2/events?accesskey=' . $secretKey]));
check('Zeitüberschreitung wird gemeldet', !$r['ok'] && str_contains($r['error'], 'Verbindung'), $r['error']);
check('Der Schlüssel erscheint in keiner Fehlermeldung', !str_contains($r['error'], $secretKey));
$r = Client::fetch('app.divera247.com', $secretKey, false, $fail(['truncated' => true, 'status' => 200]));
check('Zu große Antwort wird abgelehnt', !$r['ok'] && str_contains($r['error'], 'größer'), $r['error']);
$r = Client::fetch('evil.example', $secretKey, false, $ok200($sample()));
check('Fremder Host wird nicht abgerufen', !$r['ok']);
$urlSeen = '';
Client::fetch('app.divera247.com', $secretKey, false, static function (string $url) use (&$urlSeen): array { $urlSeen = $url; return ['status' => 200, 'body' => '{"data":{"items":[]}}', 'error' => '', 'truncated' => false]; });
check('Abruf nur über https', str_starts_with($urlSeen, 'https://app.divera247.com/api/v2/events?accesskey='));

// Einstellungen und Zwischenspeicher
check('Ohne Einrichtung ist Divera aus', !Events::enabled());
Settings::set('divera_enabled', '1');
Settings::set('divera_key', Crypto::encrypt($secretKey, null, 'divera-key'));
check('Mit Schlüssel und Schalter ist Divera an', Events::enabled());
check('Der Schlüssel liegt nicht im Klartext in der Datenbank', !str_contains((string)Db::value("SELECT svalue FROM settings WHERE skey = 'divera_key'"), $secretKey));
same('Der Schlüssel lässt sich nur mit dem eigenen Zweck entschlüsseln', '', Crypto::decrypt(Settings::get('divera_key'), null, 'smtp-password'));
same('Entschlüsseln liefert den Schlüssel', $secretKey, Events::key());

Settings::set('divera_show_text', '0');
$nowT = time();
$r = Events::refresh($ok200($sample()), $nowT);
check('Abruf speichert Termine', $r['ok'] && $r['count'] === 4, $r['error']);
same('Vier Termine im Zwischenspeicher', 4, Events::countStored());
$dump = json_encode(Db::all('SELECT * FROM divera_events'), JSON_UNESCAPED_UNICODE);
check('Keine Personendaten im Zwischenspeicher', !str_contains($dump, 'PERSON-GEHEIM') && !str_contains($dump, 'MAIL-GEHEIM') && !str_contains($dump, '4711') && !str_contains($dump, $secretKey));
check('Ohne Option ist kein Text gespeichert', !str_contains($dump, 'Treffpunkt'));
$allSettings = json_encode(Db::all('SELECT * FROM settings'));
check('Der Schlüssel steht nirgends im Klartext in den Einstellungen', !str_contains($allSettings, $secretKey));
same('Letzter Abruf erfolgreich', '', Settings::get('divera_last_error'));
same('Anzahl gemerkt', '4', Settings::get('divera_last_count'));

// Fehler lässt die alten Daten stehen
$r = Events::refresh($fail(['status' => 500, 'body' => 'x']), $nowT + 60);
check('Fehlschlag wird gemeldet', !$r['ok'] && Settings::get('divera_last_error') !== '');
same('Bei Fehler bleiben die alten Termine', 4, Events::countStored());
check('Die Fehlermeldung enthält den Schlüssel nicht', !str_contains(Settings::get('divera_last_error'), $secretKey));
// Verschwundene Termine werden entfernt
$one = json_encode(['data' => ['items' => ['101' => ['id' => 101, 'title' => 'Übungsabend neu', 'start' => $t0, 'end' => $t0 + 7200]]]]);
Events::refresh($ok200($one), $nowT + 120);
same('Verschwundene Termine werden entfernt', 1, Events::countStored());
same('Geänderter Titel wird übernommen', 'Übungsabend neu', Events::find(101)['title'] ?? null);

// Aktualisierung nach Zeitplan
$calls = 0;
$counting = static function (string $url) use (&$calls, $sample): array { $calls++; return ['status' => 200, 'body' => $sample(), 'error' => '', 'truncated' => false]; };
Settings::set('divera_cache_minutes', '10');
Settings::set('divera_last_error', '');
Settings::set('divera_last_fetch', gmdate('Y-m-d H:i:s', $nowT));
same('Frische Daten: kein Abruf', null, Events::refreshIfDue($counting, $nowT + 300));
same('Frische Daten: kein Aufruf des Abrufs', 0, $calls);
check('Veraltete Daten: Abruf', is_array(Events::refreshIfDue($counting, $nowT + 601)));
same('Genau ein Abruf', 1, $calls);
same('Gleichzeitiger zweiter Aufruf ruft nicht noch einmal ab', null, Events::refreshIfDue($counting, $nowT + 601));
same('Weiterhin ein Abruf', 1, $calls);
// Fehler: Wiederholung nach 2 Minuten
$failing = static function (string $url) use (&$calls): array { $calls++; return ['status' => 500, 'body' => '', 'error' => '', 'truncated' => false]; };
Events::refreshIfDue($failing, $nowT + 1300);
$afterFail = $calls;
same('Nach einem Fehler nicht sofort wieder', null, Events::refreshIfDue($counting, $nowT + 1300 + 60));
same('Kein weiterer Abruf innerhalb von 2 Minuten', $afterFail, $calls);
check('Nach 2 Minuten neuer Versuch', is_array(Events::refreshIfDue($counting, $nowT + 1300 + 130)));
Settings::set('divera_enabled', '0');
same('Ausgeschaltet: nie ein Abruf', null, Events::refreshIfDue($counting, $nowT + 99999));
Settings::set('divera_enabled', '1');

// Buchung zu einem Divera-Termin, Anzeige, Aufräumen
Events::refresh($ok200($sample()), $nowT + 5000);
$nowStr = gmdate('Y-m-d H:i:s', $nowT);
$beforeStr = gmdate('Y-m-d H:i:s', $nowT + 30 * 86400);
same('Ohne Buchung erscheinen alle 4 Divera-Termine einzeln', 4, count(Events::upcomingUnbooked($nowStr, $beforeStr)));
same('Divera-Termine ohne Begrenzung und ohne Enddatum', 4, count(Events::upcomingUnbooked($nowStr, null, null)));
same('Zähler stimmt', 4, Events::countUnbooked($nowStr, $beforeStr));
$ev = Events::find(101);
$occStart = (string)$ev['starts_at'];
$occEnd = (string)$ev['ends_at'];
$rd = Service::create(
    ['token_hash' => hash('sha256', Security::token()), 'name' => 'Ersteller', 'email' => 'ersteller@example.de', 'recurrence' => null, 'user_id' => null, 'divera_event_id' => 101, 'divera_title' => (string)$ev['title']],
    (string)$ev['title'], false, [['date' => '', 'start' => $occStart, 'end' => $occEnd]], [$rMTW], 'strict'
);
check('Buchung zu Divera-Termin gelingt', $rd['ok'], (string)$rd['error']);
$row = Db::one('SELECT divera_event_id, divera_title FROM bookings WHERE id = ?', [$rd['bookingIds'][0]]);
same('Verknüpfung gespeichert', [101, 'Übungsabend'], [(int)$row['divera_event_id'], $row['divera_title']]);
$unbooked = Events::upcomingUnbooked($nowStr, $beforeStr);
same('Divera-Termin mit Buchung erscheint nicht mehr einzeln', [104, 105, 107], array_map(static fn(array $e): int => (int)$e['divera_id'], $unbooked));
same('Zähler ohne gebuchten Termin', 3, Events::countUnbooked($nowStr, $beforeStr));
$booked = \App\Booking\Repository::find((int)$rd['bookingIds'][0]);
same('Die Buchung kennt den Divera-Titel', 'Übungsabend', $booked['divera_title'] ?? null);
$merged = Events::merge(\App\Booking\Repository::upcoming($nowStr, $beforeStr, 50), $unbooked);
$starts = array_column($merged, 'starts_at');
$sorted = $starts; sort($sorted);
same('Gemischte Liste ist nach Beginn sortiert', $sorted, $starts);
check('Divera-Termine blockieren keine Ressource', Service::create($series(), 'Gleiche Zeit, andere Ressource', false, [['date' => '', 'start' => (string)Events::find(104)['starts_at'], 'end' => (string)Events::find(104)['ends_at']]], [$rMTW], 'strict')['ok']);
// Auswahl und Formularwerte
$sel = Events::selectable($nowStr, $beforeStr);
same('Auswahl im Formular enthält alle künftigen Termine (auch den gebuchten)', 4, count($sel));
$fv = Events::formValues(['title' => 'X', 'starts_at' => '2026-12-10 17:10:00', 'ends_at' => '2026-12-10 19:05:00', 'all_day' => 0]);
same('Formularwerte: Beginn abgerundet, Ende aufgerundet (Ortszeit)', ['18:00', '20:30'], [$fv['start_time'], $fv['end_time']]);
$fv = Events::formValues(['title' => 'X', 'starts_at' => '2026-12-10 23:00:00', 'ends_at' => '2026-12-11 23:00:00', 'all_day' => 1]);
same('Formularwerte ganztägig: ein Tag', ['2026-12-11', '2026-12-11', '1'], [$fv['start_date'], $fv['end_date'], $fv['all_day']]);
// Divera-Termin in Divera gelöscht: Buchungen bleiben oder werden automatisch gelöscht
$mkOnly = static function (array $ids) use ($sample): string {
    $all = json_decode($sample(), true);
    foreach (array_keys($all['data']['items']) as $k) {
        if (!in_array((int)$k, $ids, true)) { unset($all['data']['items'][$k]); }
    }
    return json_encode($all);
};
$bookLinked = static function (int $divId) use ($rMTW): array {
    $e = Events::find($divId);
    return Service::create(
        ['token_hash' => hash('sha256', Security::token()), 'name' => 'Ersteller', 'email' => 'ersteller@example.de', 'recurrence' => null, 'user_id' => null, 'divera_event_id' => $divId, 'divera_title' => (string)$e['title']],
        (string)$e['title'], false, [['date' => '', 'start' => (string)$e['starts_at'], 'end' => (string)$e['ends_at']]], [$rMTW], 'override'
    );
};
$linkedCount = static fn(int $divId): int => (int)Db::value('SELECT COUNT(*) FROM bookings WHERE divera_event_id = ?', [$divId]);
check('Standardwert: Buchungen bleiben bestehen', Settings::get('divera_on_delete') === 'keep');
Events::refresh($ok200($sample()), $nowT + 6000);                       // 101, 104, 105, 107 sind wieder da
same('Buchung zu 104 vorhanden', true, $bookLinked(104)['ok']);
$beforeAudit = (int)Db::value("SELECT COUNT(*) FROM audit_log WHERE action = 'termin_divera_geloescht'");
Events::refresh($ok200($mkOnly([105, 107])), $nowT + 6200);             // 101 und 104 sind in Divera gelöscht
same('Einstellung „bestehen lassen“: Buchung zu 101 bleibt', 1, $linkedCount(101));
same('Einstellung „bestehen lassen“: Buchung zu 104 bleibt', 1, $linkedCount(104));
Settings::set('divera_on_delete', 'delete');
Events::refresh($ok200($sample()), $nowT + 6400);                       // alle wieder da
Events::refresh($ok200($mkOnly([101, 105, 107])), $nowT + 6600);        // 104 wird gelöscht
same('Einstellung „löschen“: Buchung zu 104 wird gelöscht', 0, $linkedCount(104));
same('… die Buchung zu 101 bleibt, der Termin ist ja noch da', 1, $linkedCount(101));
same('… der Eintrag im Protokoll wurde geschrieben', $beforeAudit + 1, (int)Db::value("SELECT COUNT(*) FROM audit_log WHERE action = 'termin_divera_geloescht'"));
$entry = (string)Db::value("SELECT details FROM audit_log WHERE action = 'termin_divera_geloescht' ORDER BY id DESC LIMIT 1");
check('… mit Divera-Nummer und Hinweis zur Mail', str_contains($entry, 'Divera-Termin Nr. 104') && str_contains($entry, 'Mail'), $entry);
same('… die Serie ist mit entfernt', 0, (int)Db::value("SELECT COUNT(*) FROM booking_series s WHERE NOT EXISTS (SELECT 1 FROM bookings b WHERE b.series_id = s.id)"));
// Begonnene Buchungen bleiben
Events::refresh($ok200($sample()), $nowT + 6800);
$run = $bookLinked(105);
Db::run('UPDATE bookings SET starts_at = ? WHERE divera_event_id = 105', [gmdate('Y-m-d H:i:s', $nowT - 600)]);
Events::refresh($ok200($mkOnly([101, 107])), $nowT + 7000);
same('Bereits begonnene Buchung bleibt bestehen', 1, $linkedCount(105));
Db::run('DELETE FROM bookings WHERE divera_event_id = 105');
// Schutz: leere Antwort und sehr viele fehlende Termine löschen nichts
Events::refresh($ok200($sample()), $nowT + 7200);
$bookLinked(107);
$stop = (int)Db::value("SELECT COUNT(*) FROM audit_log WHERE action = 'divera_loeschung_gestoppt'");
Events::refresh($ok200('{"success":true,"data":{"items":[]}}'), $nowT + 7400);
same('Leere Antwort: Buchung bleibt', 1, $linkedCount(107));
same('Leere Antwort: Schutz wird protokolliert', $stop + 1, (int)Db::value("SELECT COUNT(*) FROM audit_log WHERE action = 'divera_loeschung_gestoppt'"));
// Viele Termine auf einmal (mindestens 5 und mehr als die Hälfte)
$many = ['success' => true, 'data' => ['items' => []]];
for ($i = 0; $i < 8; $i++) {
    $many['data']['items'][(string)(300 + $i)] = ['id' => 300 + $i, 'title' => 'Massentermin ' . $i, 'start' => $t0 + 86400 * 2 + $i * 3600, 'end' => $t0 + 86400 * 2 + $i * 3600 + 1800];
}
Events::refresh($ok200(json_encode($many)), $nowT + 7600);
$bookLinked(300);
$stop = (int)Db::value("SELECT COUNT(*) FROM audit_log WHERE action = 'divera_loeschung_gestoppt'");
Events::refresh($ok200($mkOnly([])), $nowT + 7800);   // enthält nur noch ... nichts: leere Antwort
Events::refresh($ok200(json_encode(['success' => true, 'data' => ['items' => ['999' => ['id' => 999, 'title' => 'Einziger', 'start' => $t0, 'end' => $t0 + 3600]]]])), $nowT + 8000);
same('Mehr als die Hälfte fehlt: Buchung bleibt', 1, $linkedCount(300));
check('Mehr als die Hälfte fehlt: Schutz protokolliert', (int)Db::value("SELECT COUNT(*) FROM audit_log WHERE action = 'divera_loeschung_gestoppt'") >= $stop + 1);
// Normale Löschung bei Divera-Fehler: nichts
Db::run('DELETE FROM bookings WHERE divera_event_id IN (107, 300)');
Settings::set('divera_on_delete', 'keep');
Events::refresh($ok200($sample()), $nowT + 8200);

// Aufräumen
Db::run("UPDATE divera_events SET ends_at = '2000-01-01 00:00:00' WHERE divera_id = 107");
same('Wartung entfernt lange vorbei beendete Termine', 1, Events::cleanup(time(), 7));
same('Übrige Termine bleiben', 3, Events::countStored());

// Migrator: Update von Version 1 (ohne Divera) auf 2, auch ein zweites Mal gefahrlos
check('Spalte divera_event_id vorhanden', Migrator::columnExists('bookings', 'divera_event_id'));
Db::run('DELETE FROM bookings WHERE divera_event_id IS NOT NULL');
Db::pdo()->exec('DROP TABLE divera_events');
Db::pdo()->exec('ALTER TABLE bookings DROP COLUMN divera_event_id');
Db::pdo()->exec('ALTER TABLE bookings DROP COLUMN divera_title');
check('Alter Stand: Spalte fehlt', !Migrator::columnExists('bookings', 'divera_event_id'));
Settings::set('schema_version', '1');
Settings::flush();
same('Update 1 → 2 führt einen Schritt aus', 1, Migrator::run());
check('Nach dem Update: Spalten und Tabelle da', Migrator::columnExists('bookings', 'divera_event_id') && Migrator::columnExists('bookings', 'divera_title') && Events::countStored() === 0);
same('Schema-Version steht auf 2', '2', Settings::get('schema_version'));
Migrator::step2();
check('Der Schritt ist wiederholbar (idempotent)', Migrator::columnExists('bookings', 'divera_title'));
Settings::set('divera_enabled', '0');
Settings::set('divera_key', '');
Settings::set('divera_last_error', '');
Settings::set('divera_last_fetch', '');

// Mehrere Divera-Termine in einer Serie (Verwaltung): eigener Zweck, Ganztag und Verknüpfung je Buchung
$dvDay = static fn(string $d, string $from, string $to, string $title, int $id, bool $all = false): array => [
    'date' => $d, 'start' => Time::localToUtc($d, $from), 'end' => Time::localToUtc($d, $to),
    'purpose' => $title, 'all_day' => $all, 'divera_id' => $id, 'divera_title' => $title,
];
$occs = [$dvDay('2027-05-04', '19:00', '21:00', 'Übung A', 7001), $dvDay('2027-05-06', '00:00', '23:59', 'Fest', 7002, true), $dvDay('2027-05-11', '19:20', '20:50', 'Übung B', 7003)];
$res = Service::create(['token_hash' => null, 'name' => null, 'email' => null, 'recurrence' => null, 'user_id' => null], '', false, $occs, [$rHalle], 'strict');
check('Divera-Mehrfachbuchung gelingt', $res['ok'] && count($res['bookingIds']) === 3, $res['error']);
$rows = Db::all('SELECT purpose, divera_event_id, divera_title, all_day, series_id, starts_at FROM bookings WHERE divera_event_id IN (7001, 7002, 7003) ORDER BY divera_event_id');
same('Je Buchung eigener Zweck', ['Übung A', 'Fest', 'Übung B'], array_column($rows, 'purpose'));
same('Je Buchung eigene Verknüpfung', ['7001', '7002', '7003'], array_map('strval', array_column($rows, 'divera_event_id')));
same('Ganztag je Buchung', ['0', '1', '0'], array_map('strval', array_column($rows, 'all_day')));
same('Alle in einer Serie', 1, count(array_unique(array_column($rows, 'series_id'))));
same('Zeiten unverändert (keine Rasterung)', $occs[2]['start'], $rows[2]['starts_at']);
$pv = Service::preview([$dvDay('2027-05-04', '19:30', '20:30', 'Doppelt', 7004)], [$rHalle]);
check('Vorschau erkennt die Überschneidung mit der neuen Buchung', $pv[0]['conflicts'] !== [] && (string)$pv[0]['conflicts'][0]['purpose'] === 'Übung A');
$own = Service::create(['token_hash' => null, 'name' => null, 'email' => null, 'recurrence' => null, 'user_id' => null], '', false, [$dvDay('2027-06-01', '19:00', '21:00', 'X1', 7010), $dvDay('2027-06-01', '20:00', '22:00', 'X2', 7011)], [$rMTW], 'skip');
same('Überschneiden sich zwei gewählte Termine, wird nur der erste gebucht', 1, count($own['bookingIds']));
Events::store([
    ['id' => 7001, 'title' => 'Übung A', 'description' => null, 'address' => 'Halle', 'starts_at' => '2099-05-04 17:00:00', 'ends_at' => '2099-05-04 19:00:00', 'all_day' => 0],
    ['id' => 7005, 'title' => 'Alt', 'description' => null, 'address' => null, 'starts_at' => '2000-01-01 17:00:00', 'ends_at' => '2000-01-01 19:00:00', 'all_day' => 0],
], '2026-11-16 10:00:00');
$ch = Events::adminChoices('2026-11-16 10:00:00');
same('Auswahl: nur laufende und künftige Divera-Termine', [7001], array_map('intval', array_column($ch, 'divera_id')));
same('Auswahl: Zahl vorhandener Buchungen', 1, (int)$ch[0]['booked']);

// ------------------------------------------------------------------------------------------------
section('Dateien');

$bad = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APP_ROOT . '/src', FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() === 'php' && !str_contains((string)file_get_contents($f->getPathname()), "defined('APP_ROOT') or exit;")) {
        $bad++;
        echo '  Ohne Schutzzeile: ' . $f->getPathname() . "\n";
    }
}
same('Jede PHP-Datei in src/ bricht bei direktem Aufruf ab', 0, $bad);
foreach (['install', 'src', 'storage', 'templates', 'tests'] as $dir) {
    check("Ordner $dir/ ist per .htaccess gesperrt", is_file(APP_ROOT . "/$dir/.htaccess"));
}
check('config.sample.php enthält keine echten Zugangsdaten', !preg_match('/\'password\'\s*=>\s*\'[^\']+\'/', (string)file_get_contents(APP_ROOT . '/install/config.sample.php')));

// ------------------------------------------------------------------------------------------------
echo "\n";
if ($failed === 0) {
    echo "Alle $total Prüfungen bestanden.\n";
    exit(0);
}
echo "$failed von $total Prüfungen fehlgeschlagen.\n";
exit(1);
