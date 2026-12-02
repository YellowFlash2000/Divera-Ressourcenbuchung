# Ressourcenbuchung (Räume und Fahrzeuge) · Version 1.0

Schlanke Webanwendung zum Reservieren von Räumen und Fahrzeugen, gedacht als Ergänzung zu Divera 24/7.
PHP 8.1 oder neuer, MySQL/MariaDB, kein Framework, keine Fremdbibliotheken, keine Cronjobs.

**So funktioniert es:** In Divera (Dashboard oder Monitor) wird die Terminliste als iframe eingebunden. Über „Ressource buchen“
in der Liste gelangen Mitglieder ohne Benutzerkonto zum Buchungsformular. Der Zugang erfolgt über einen zeitlich begrenzten,
signierten Link, den jede Ladung der Liste neu erzeugt. Nach der Buchung erhält die buchende Person eine E-Mail mit einem
persönlichen Link, über den sie ihre Buchungen ändern oder löschen kann. Admins verwalten alles unter `/admin`.

<p align="center"><img src="docs/bilder/liste-hell-breit.png" alt="Terminliste im iframe, helle Ansicht: Buchungen mit Symbolen der Ressourcen, Divera-Termine mit Kennzeichnung" width="720"></p>

*Alle Bilder zeigen die erfundene Beispieleinheit „Feuerwehr Beispielstadt“ mit ausgedachten Namen, Terminen und Adressen.*


## Funktionen

- **Terminliste für das iframe** (`/liste`): laufende und kommende Termine mit Symbolen der Ressourcen, hell/dunkel, ohne Cookies und
  ohne JavaScript. Zwei Ansichten: die kompakte **Liste** (Standard, an die Divera-Terminliste angelehnt, wenige Zeilen, in die Breite;
  auf dem Smartphone mit kleinerer Schrift) und **Kacheln**. Anzeigedauer und Höchstzahl der Einträge sind einstellbar oder unbegrenzt.
- **Buchen** für Räume und Fahrzeuge, auch mehrere Ressourcen gleichzeitig (alles oder nichts), 30-Minuten-Raster,
  mehrtägig oder ganztägig, **Wiederholungen** (wöchentlich, alle 2–4 Wochen, monatlich „erster Montag“, „letzter Freitag“ usw.)
  mit Vorschau der freien und belegten Zeiten.
- **Ändern und Löschen** über den persönlichen Link aus der Bestätigungsmail, einzeln, „dieser und alle folgenden“ oder alle.
- **Gesamtliste** „Alle Einträge“ (`/alle`) mit Filter nach Ressource, im selben Zeilenaufbau wie die Listenansicht, ohne Enddatum.
- **Divera-Termine als Grundlage (optional):**
  - Die Termine aus Divera 24/7 werden in die Ressourcenbuchung eingebunden. Dafür wird in Divera ein **Monitor-Benutzer** benötigt;
    sein **Autologin-Token** wird im Adminbereich eingetragen (siehe Abschnitt „Termine aus Divera in die Ressourcenbuchung einbinden“).
  - **Zu diesen Divera-Terminen können Ressourcen gebucht werden.** Zusätzlich können Ressourcen auch zu **Terminen ohne Divera-Bezug**
    gebucht werden (eigener Zweck, eigene Zeit, auch Wiederholungen).
  - Die gebuchten Ressourcen lassen sich als Kalender (Terminliste im iframe bzw. Gesamtliste) **entweder zusammen mit den weiteren
    Divera-Terminen anzeigen oder ohne diese**. Das wird je Link (Seite „Links“) bzw. in der Gesamtliste umgeschaltet.
  - Als privat eingestellte Divera-Termine werden nie übertragen: Divera liefert sie unter keinen Umständen aus.
- **Verwaltungsbereich:** Buchungen ansehen/anlegen/ändern/löschen, **Überschreiben** bestehender Buchungen mit Pflicht-Begründung
  (Ersteller werden per E-Mail informiert), Ressourcen, Benutzer, Einstellungen, **CSV-Import**, Seite „Links“ mit iframe-Adresse,
  Systemprüfung, **Protokoll** (Filter, Seiten, CSV-Export).
- **Aufräumen ohne Cronjob:** Buchungen werden 7 Tage nach Ende samt Name und E-Mail-Adresse gelöscht (einstellbar).

## Installation

> **Bitte zeitnah einrichten.** Solange `storage/config.php` fehlt, zeigt die Anwendung den Einrichtungsdialog. Er ist durch einen
> Einrichtungscode geschützt (Schritt 4), trotzdem sollten Sie direkt nach dem Hochladen einrichten.

1. **Dateien hochladen**: den gesamten Ordner in das gewünschte Verzeichnis des Webspace
   (empfohlen: eine eigene Subdomain mit https, z. B. `buchung.beispiel.de`; ein Unterverzeichnis funktioniert ebenfalls).
2. **Ordner `storage/` beschreibbar machen** (Schreibrechte für den Webserver, meist 755 oder 775).
3. **Die Adresse im Browser aufrufen.** Solange keine `storage/config.php` existiert, erscheint der Einrichtungsdialog.
4. **Einrichtungscode eingeben.** Er steht in der Datei `storage/setup-code.php` (per FTP/Dateimanager öffnen, zweite Zeile).
   Dadurch kann nur einrichten, wer Zugriff auf den Webspace hat.
5. **Dialog ausfüllen:**
   - *Name der Einheit* und *Adresse der Anwendung* (wird vorgeschlagen), schöne Adressen ja/nein
   - *Datenbank*: Name, Benutzer und Kennwort der **beim Hoster bereits angelegten Datenbank** (im Kundenmenü des Webspace-Pakets),
     dazu Server/Port und ein optionales **Tabellenpräfix** (Vorschlag `rb_`)
   - *Erster Administrator*: Name, E-Mail-Adresse und Passwort
   - *E-Mail-Versand*: Absenderadresse (Pflicht) und möglichst die SMTP-Daten eines Postfachs Ihrer Domain
6. **„Einrichten“.** Die Anwendung legt die Tabellen an, erzeugt den geheimen Schlüssel, schreibt `storage/config.php` und
   sendet eine **Test-Mail an den ersten Administrator**. Danach ist der Dialog gesperrt und die Code-Datei gelöscht.
7. Mit E-Mail-Adresse und Passwort anmelden, unter *Ressourcen* Räume und Fahrzeuge anlegen, unter *Links* die Adresse für
   Divera kopieren (siehe unten) und auf der Seite *System* die erkannten Werte prüfen (Datenbankversion, Besucheradresse, Mail).

Besonderheiten:

- **Tabellenpräfix:** Es erlaubt, mehrere Installationen oder andere Anwendungen in derselben Datenbank zu betreiben.
  Bestehende Tabellen werden nie überschrieben: Gibt es unter dem Präfix schon eine vollständige Installation, bietet der Dialog an,
  sie zu **übernehmen** (nur die Konfigurationsdatei wird neu geschrieben, z. B. nach Verlust von `config.php`); einzelne
  vorhandene Tabellen führen zu einer Fehlermeldung.
- **Konfigurationsordner nicht beschreibbar:** Der Dialog zeigt am Ende den Inhalt der `config.php` an; die Datei dann von Hand anlegen.
- **Von Hand statt Dialog:** `install/config.sample.php` nach `storage/config.php` kopieren und ausfüllen; die Tabellen
  stehen in `install/schema.sql` (mit dem gewünschten Präfix vor den Tabellennamen). Den ersten Admin legt dann nur der Dialog an.
- **Neustart der Einrichtung:** `storage/config.php` löschen (die Datenbank bleibt bestehen; „Vorhandene Installation übernehmen“ wählen).
- **Aufräumen nach der Testphase:** Falls Sie zuvor die Testdateien `divera-test.php` und `divera-test-log.php` auf den
  Webspace gelegt haben, löschen Sie diese.

## Benutzer und Anmeldung

Admins haben **keinen Benutzernamen**: Sie melden sich mit **E-Mail-Adresse und Passwort** an. Alle Admins sind gleichberechtigt.

- Beim Anlegen eines Benutzers (Seite *Benutzer*) wird **kein Passwort vergeben**. Die neue Person erhält eine **Einladung per E-Mail**
  mit einem Link, über den sie ihr Passwort selbst festlegt. Der Link ist **7 Tage gültig und nur einmal verwendbar**; in der
  Datenbank steht nur sein Hash. Lässt sich die E-Mail nicht versenden, **zeigt die Anwendung dem Admin den Link an**, damit er ihn selbst weitergeben kann.
- Ist die Einladung abgelaufen oder verloren, sendet der Admin unter *Benutzer* mit „Link zum Passwort senden“ eine neue Einladung
  (solange noch kein Passwort vergeben ist) bzw. einen Link zum Zurücksetzen.
- „Passwort vergessen?“ sendet einen Link, der **60 Minuten** gültig und nur einmal verwendbar ist. Die Antwort ist immer dieselbe,
  egal ob die Adresse bekannt ist.
- Passwörter: 10 bis 200 Zeichen; das Passwort darf nicht der E-Mail-Adresse des Kontos gleichen. Konten werden nach 5 Fehlversuchen für 15 Minuten gesperrt; je Besucheradresse sind höchstens
  10 Fehlversuche in 15 Minuten möglich.
- Die Sitzung endet nach **60 Minuten ohne Aktivität**. **Wird ein Passwort geändert oder zurückgesetzt, sind alle anderen
  Sitzungen dieses Kontos sofort ungültig** (Zähler `auth_epoch`); die Sitzung, in der man das eigene Passwort ändert, bleibt bestehen.

### Rollen und Rechte

| Wer | Zugang | Darf |
|---|---|---|
| **Admin** (alle gleichberechtigt) | Konto mit E-Mail und Passwort | alles unter `/admin`: Buchungen, Ressourcen, Benutzer, Einstellungen, Links, Import, Protokoll, System |
| **Buchende Person** (ohne Konto) | signierter Link aus der Terminliste (mit `buchen=1`) | Ressourcen buchen, alle Einträge ansehen; über den persönlichen Link nur die **eigenen** Buchungen ändern oder löschen |
| **Besucher der Terminliste** | geheimer Schlüssel in der iframe-Adresse | nur die Terminliste ansehen (ohne Namen und E-Mail-Adressen) |

Die **Mindestrolle jeder Route steht zentral in der Routentabelle** (`src/Routes.php`: `public`, `access`, `book` (wie `access`, aber der Link muss das Buchen erlauben), `token` oder `admin`;
ohne Angabe gilt `admin`). Der Router (`src/Router.php`) prüft zuerst die Rolle und bei allen POST-Anfragen danach das
CSRF-Token der jeweiligen Art – nicht die einzelnen Seiten. Eine neue Route ohne Rollenangabe ist also automatisch nur für Admins erreichbar.

## Einbindung in Divera

1. Als Admin unter **Links** die Adresse der Terminliste kopieren (Schaltfläche „URL kopieren“). Sie enthält einen geheimen
   Schlüssel. Es gibt Varianten mit `theme=dark` und `theme=light` für dunkle bzw. helle Panels; ohne Angabe gilt die Einstellung
   „Farbschema der Terminliste“ (automatisch: folgt dem Gerät).
   **Optionen:** Über jeder Adresse stehen Optionen. Sie wirken auf die Adresse im Textfeld und auf „URL kopieren“; kopieren Sie die
   Adresse also erst nach der Wahl.
   - **Ansicht** (`view=list` oder `view=tile`): *Liste* (Standard) zeigt kompakte Zeilen im Stil der Divera-Terminliste, *Kacheln* zeigt jeden Eintrag
     als Kachel. Fehlt `view` oder ist der Wert ungültig, wird die Liste angezeigt.
   - **Buchen möglich** (`buchen=1`, Standard in der Adresse): Unter der Liste erscheint der Button „Ressource buchen“; bei **Divera-Terminen,
     zu denen noch keine Ressource gebucht ist**, führt ein Klick auf den Titel direkt zum Buchungsformular für diesen Termin. Auch die Seite
     „Alle Einträge“, die der Link unter der Liste öffnet, erlaubt dann das Buchen. Ohne die Option (`buchen=0`) – und auch bei einer Adresse
     **ohne** `buchen=1` – lassen sich die Einträge nur ansehen: kein Button, keine Links zum Buchen, und die Buchungsseiten sind gesperrt.
     Das ist sinnvoll für reine Anzeige-Monitore im Feuerwehrhaus. Es trennt Adressen für „nur Info“ und „mit Buchen“; es ist **kein Schutz** gegen
     Personen, die die Adresse kennen und den Zusatz selbst ändern. (Bestehende Adressen ohne `buchen=1` müssen daher einmal neu kopiert werden.)
   - **Anzeigedauer und Höchstzahl:** Unter *Einstellungen* → *Terminliste (iframe)* begrenzt die **Anzeigedauer** (1 bis 100 Wochen) den Zeitraum und die
     **Höchstzahl der Einträge** (1 bis 1000) die Länge der Liste. **Leere Felder bedeuten „unbegrenzt“** (Standard bei neuen Installationen): Die Liste zeigt dann alle
     künftigen Termine. Fehlen Einträge in der Liste, steht darunter „Alle Einträge anzeigen (n weitere)“.
   **Divera-Termine:** Ist die Divera-Anbindung eingerichtet, gibt es zusätzlich die Option **„Divera-Termine ohne Ressourcenbuchung anzeigen“**
   (Adresszusatz `&divera=1`, siehe Abschnitt „Termine aus Divera in die Ressourcenbuchung einbinden“).
2. In Divera die Seite als **eingebettete Seite (iframe)** im Dashboard bzw. im Monitor eintragen und diese Adresse verwenden.
3. **Monitor-Typ beachten:** In der Divera-App funktioniert die Einbindung auf Monitorseiten vom Typ **„Übersicht“, „Namen“ oder
   „Zahlen“ nicht**. Wählen Sie stattdessen z. B. den Typ **„Alarm“** und blenden Sie **alle Elemente außer dem iframe aus**;
   der Monitor wird dann über **„Webview“** angezeigt. Flexibler ist die Ansicht über die **Dashboards**.
4. **Wichtig – automatisches Neuladen:** Die Liste aktualisiert sich nicht selbst. **Der Divera-Monitor bzw. das Dashboard muss
   regelmäßig automatisch neu laden** (in den Divera-Einstellungen von Monitor/Dashboard einstellbar). Mit jedem Laden entsteht
   auch ein neuer, zeitlich begrenzter Buchungslink; ein lange offener Monitor zeigt sonst „Ressource buchen“-Links, die inzwischen abgelaufen sind
   (Gültigkeit einstellbar, Standard 30 Minuten). In den Tests lud Divera das iframe etwa jede Minute neu.
5. Auch die tägliche Bereinigung läuft über diese regelmäßigen Aufrufe (beim ersten Aufruf eines Tages).

Die Terminliste gibt es hell und dunkel, als Liste (Standard) oder als Kacheln, und sie passt sich dem Smartphone an:

<table>
<tr>
<td align="center" valign="top"><img src="docs/bilder/liste-dunkel-breit.png" alt="Terminliste, dunkle Ansicht" width="460"><br><sub>Liste, dunkel</sub></td>
<td align="center" valign="top"><img src="docs/bilder/liste-dunkel-handy.png" alt="Terminliste, dunkle Ansicht auf dem Smartphone" width="200"><br><sub>Smartphone, dunkel</sub></td>
<td align="center" valign="top"><img src="docs/bilder/liste-hell-handy.png" alt="Terminliste, helle Ansicht auf dem Smartphone" width="200"><br><sub>Smartphone, hell</sub></td>
</tr>
</table>

<p align="center"><img src="docs/bilder/liste-kacheln-breit.png" alt="Terminliste als Kacheln, mit Divera-Terminen ohne Buchung (gestrichelt)" width="620"><br><sub>Ansicht „Kacheln“; Divera-Termine ohne Buchung sind gestrichelt, ein Klick auf den Titel führt zum Buchen</sub></p>

Auf der Seite **Links** im Adminbereich stellen Sie Ansicht und Optionen ein und kopieren die Adresse für Divera:

<p align="center"><img src="docs/bilder/admin-links.png" alt="Adminbereich, Seite Links mit Optionen und kopierbaren Adressen" width="720"></p>

**Schlüssel erneuern:** Auf der Seite *Links* erzeugt „Neuen Schlüssel erzeugen“ eine neue Adresse; die alte ist sofort ungültig und
die neue muss in Divera eingetragen werden. Sinnvoll, wenn die Adresse an Unbefugte geraten ist.

**Embed-Prüfung:** Ist sie eingeschaltet (Einstellungen), liefert `/liste` nur aus, wenn der Browser meldet, dass die Seite in
einem iframe geladen wird (`Sec-Fetch-Dest: iframe`, falls vorhanden) **und** der Absender (Referer) in der Liste der erlaubten
Hosts steht (Standard `app.divera247.com`, Platzhalter wie `*.beispiel.de` möglich). Zusätzlich darf nur dieser Host die Liste
einbetten (`frame-ancestors`). Das ist eine Hürde, kein vollwertiger Schutz.

### Fehlersuche: Liste erscheint in Divera nicht

| Anzeige im iframe | Ursache und Abhilfe |
|---|---|
| „Diese Adresse ist ungültig“ | Schlüssel falsch oder erneuert. Adresse unter *Links* neu kopieren. |
| „Der Browser hat keinen Absender (Referer) übermittelt“ | Der Browser sendet keinen Referer (Datenschutz-Einstellung, manche Android-Browser). Embed-Prüfung ausschalten oder die Seite *Links* → „Zuletzt abgelehnte Aufrufe“ ansehen. |
| „Der Absender … ist nicht in der Liste“ | Divera lädt von einem anderen Host. Den genannten Host unter *Einstellungen* → *Erlaubte Absender* eintragen. |
| „… lässt sich nur eingebettet anzeigen“ | Die Adresse wurde direkt im Browser geöffnet. Zum Testen die Embed-Prüfung kurz ausschalten. |
| „Zu viele ungültige Aufrufe“ | 10 Fehlversuche pro 15 Minuten und Besucheradresse; kurz warten. |
| Leere Fläche, keine Meldung | Divera blockiert die Einbettung oder die Adresse ist kein `https`. Prüfen, ob die Adresse im Browser (Embed-Prüfung aus) angezeigt wird. |

Abgelehnte Aufrufe stehen 30 Tage lang (höchstens einer pro Minute) unter *Links* mit Grund, Absender und Browser.
**Getestet** wurde das Verhalten in Divera mit Desktop-Firefox und der iPhone-App; Android und Chrome/Edge/Safari am Desktop
waren nicht testbar. Dort kann die Embed-Prüfung anders reagieren – dafür gibt es den Schalter und das Protokoll.

## Termine aus Divera in die Ressourcenbuchung einbinden

Optional, standardmäßig **aus**. Unter *Einstellungen* → *Divera-Termine*:

<p align="center"><img src="docs/bilder/admin-einstellungen-divera.png" alt="Einstellungen, Abschnitt Divera-Termine; der Zugangsschlüssel wird nie angezeigt" width="640"></p>


| Einstellung | Wirkung |
|---|---|
| Divera-Termine abrufen | Hauptschalter |
| Divera-Server | nur Adressen von `divera247.com` (Standard `app.divera247.com`) |
| Zugangsschlüssel | Autologin-Token des Divera-Monitor-Benutzers. Wird mit `app_key` verschlüsselt gespeichert und **nie** angezeigt oder protokolliert; leeres Feld = unverändert, Haken = entfernen |
| In der Gesamtliste anzeigen | Voreinstellung für die Gesamtliste (dort per Haken umschaltbar) |
| Beschreibungstext anzeigen | Standard **aus**. Solange aus, wird der Text weder gespeichert noch angezeigt |
| Wird ein Divera-Termin gelöscht … | **Buchungen bleiben bestehen** (Standard; in der Buchungsliste der Verwaltung steht ein Hinweis) oder **werden automatisch gelöscht**, und die Ersteller bekommen eine Mail |
| Zwischenspeicher (Minuten) | 1 bis 60, Standard 10 |
| Verbindung testen (am Ende des Kastens) | ruft Divera mit den gespeicherten Einstellungen ab und zeigt Dauer, Zahl der Termine und was übersprungen wurde |

**Voraussetzung in Divera:** Die Termine werden über einen **Monitor-Benutzer** abgerufen, nicht über einen normalen Benutzer.
Für diesen Monitor-Benutzer muss in Divera ein **Autologin-Token** erzeugt werden. Dieses Token tragen Sie hier im Adminbereich unter
*Einstellungen → Divera-Termine* im Feld „Zugangsschlüssel (Autologin-Token des Monitor-Benutzers)“ ein.

**Empfehlung:** Richten Sie dafür einen **eigenen Monitor-Benutzer nur für diese Terminübertragung** ein, der ausschließlich die Berechtigung
zum **Einsehen der Termine** hat (keine weiteren Rechte, keine anderen Monitor-Ansichten). Verwenden Sie nicht das Token eines Monitors, der im Feuerwehrhaus
läuft, und nie das eines Admin-Benutzers: Das Token steht verschlüsselt in der Datenbank, aber ein Token mit mehr Rechten würde im Missbrauchsfall mehr preisgeben.
**Welche Termine geliefert werden, bestimmt dieser Monitor-Benutzer** (Gruppen, Sichtbarkeit); die Anwendung filtert nicht zusätzlich.
Ein Token, das in falsche Hände geraten ist, wird in Divera erneuert und hier neu eingetragen.

**Private Termine werden nicht übertragen.** Termine mit der Sichtbarkeit „privat“ werden von Divera nicht ausgegeben (siehe auch in der
Divera-Administration); sie erreichen die Ressourcenbuchung deshalb nicht und lassen sich hier weder anzeigen noch buchen. Die Anwendung selbst prüft das nicht
zusätzlich, sie verlässt sich auf Divera.

**So funktioniert es**
- Abgerufen werden `GET https://<Server>/api/v2/events?accesskey=…` (nur HTTPS, keine Weiterleitungen, 8 Sekunden Zeitlimit, höchstens 2 MB).
  Der Schlüssel steht dabei in der Adresse (so verlangt es Divera). Die Anwendung schreibt diese Adresse nirgends hin und maskiert den
  Schlüssel in Fehlermeldungen. PHP muss die Erweiterung **cURL** haben (Seite *System* zeigt es).
- Übernommen werden nur: Nummer, Titel (200 Zeichen), Ort/Adresse (200 Zeichen), Beginn, Ende, ganztägig und – nur mit der Option – der
  Beschreibungstext (1000 Zeichen). **Keine Personendaten** (Autor, Empfänger, Rückmeldungen, Anhänge, Koordinaten, Gruppen). Termine, die
  in Divera als *gelöscht* oder *archiviert* markiert sind, werden übersprungen. Das Kennzeichen `hidden` wird **nicht** ausgewertet.
- Die Termine liegen in der Tabelle `divera_events` (Zwischenspeicher) und werden ohne Cronjob erneuert: Ist der Zwischenspeicher älter als
  eingestellt, ruft eine Anfrage **nach dem Senden ihrer Antwort** neu ab (die Seite wird dadurch nicht langsamer, nur ein Aufruf zugleich).
  Bei einem Fehler bleiben die letzten Daten stehen, der nächste Versuch folgt nach 2 Minuten. Die Seite *System* zeigt Alter, Anzahl und letzten Fehler.
  Voraussetzung ist wie bei der Bereinigung, dass die Anwendung regelmäßig aufgerufen wird (das iframe in Divera lädt regelmäßig neu).
- Vergangene Divera-Termine werden zusammen mit den Buchungen aufgeräumt (7 Tage nach Ende, einstellbar).

**Anzeige**
- **Terminliste im iframe:** Mit dem Adresszusatz `divera=1` zeigt die Liste zusätzlich Divera-Termine, zu denen **noch keine Ressource gebucht ist**
  (gestrichelt umrandet, Kennzeichnung „Divera“). Ohne den Zusatz zeigt sie nur Termine mit Ressourcenbuchung. Auf der Seite *Links* gibt es dafür je
  Adresse die Option **„Divera-Termine ohne Ressourcenbuchung anzeigen“** (nur sichtbar, wenn Divera eingerichtet ist); sie lässt sich mit den Optionen
  „Ansicht“ und „Buchen möglich“ kombinieren. Mit `buchen=1` ist der **Titel** dieser Divera-Termine ein Link zum Buchen (mit „+“ gekennzeichnet);
  bei Buchungen und bei Divera-Terminen, zu denen schon Ressourcen gebucht sind, gibt es ihn nicht.
- **Gesamtliste:** zeigt Divera-Termine ohne Buchung, wenn die Einstellung „In der Gesamtliste anzeigen“ an ist; ein Haken in der Ansicht schaltet sie aus.
  Bei einem Ressourcenfilter entfallen sie. Ihr Titel ist (bei erlaubtem Buchen) der Link zum Buchen für diesen Divera-Termin.
- **Divera-Termine mit Buchung** erscheinen nie doppelt: Es erscheint die Buchung, bei den Ressourcen steht der kleine Kasten „Divera“ (mit dem Titel des Divera-Termins als Tooltip).
- In der **Verwaltung** erscheinen Divera-Termine nicht als eigene Einträge. In der Liste unter *Buchungen* tragen Buchungen zu Divera-Terminen den roten Kasten „Divera“;
  ein Filter **Divera: alle Termine / nur zu Divera-Terminen / nur ohne Divera-Termin** lässt sich mit der Suche kombinieren. Fehlt der Divera-Termin im Zwischenspeicher, steht bei der Buchung der Hinweis „Divera-Termin nicht mehr vorhanden (oder vergangen)“.

**Wenn ein Divera-Termin in Divera gelöscht wird:** Bei der Einstellung *automatisch löschen* löscht die Anwendung beim nächsten Abruf die Buchungen zu diesem Termin
und schickt dem Ersteller eine E-Mail („Ihre Buchung wurde automatisch gelöscht … Der zugehörige Divera-Termin wurde in Divera gelöscht“, ohne Begründungsfeld). Das Protokoll
zeigt den Akteur „(System)“. Die Regeln im Einzelnen:
- Erkannt wird nur, dass ein **noch nicht beendeter** Termin beim Abruf **verschwindet**. Das passiert auch, wenn er in Divera archiviert wird oder für den Monitor-Benutzer nicht mehr sichtbar ist (z. B. auf „privat“ gestellt).
- Gelöscht werden nur Buchungen, die **noch nicht begonnen** haben. Bereits laufende Buchungen und alles, was zu vergangenen Divera-Terminen gehört, bleibt bestehen. Das gilt auch für Buchungen, die schon vor dem Einschalten der Option „verwaist“ waren: Sie werden nicht nachträglich gelöscht.
- **Schutz:** War die Antwort von Divera leer, oder fehlen auf einmal mindestens 5 Termine und mehr als die Hälfte der kommenden (z. B. weil sich die Rechte des Monitor-Benutzers geändert haben), wird nichts gelöscht und ein Protokolleintrag „Automatische Löschung gestoppt“ geschrieben.
- Bei Fehlern beim Abruf wird nichts gelöscht. Ist die Mail nicht zustellbar, wird die Buchung trotzdem gelöscht; das Protokoll vermerkt es.

**Zu einem Divera-Termin buchen:** Im Buchungsformular wählt man optional einen kommenden Divera-Termin. Zweck und Zeit werden vorbelegt (Beginn auf das
30-Minuten-Raster abgerundet, Ende aufgerundet) und lassen sich ändern. Es ist immer eine **Einzelbuchung**, keine Wiederholung. Gespeichert werden
Nummer und Titel als Kopie; ändert oder löscht jemand den Termin in Divera, bleibt die Buchung unverändert. Divera-Termine **blockieren keine
Ressourcen** – nur Buchungen tun das.

**Ganztägige Termine:** Die Anwendung rechnet Divera-Ganztagstermine nach einer Annahme um (Ende genau um Mitternacht = „bis einschließlich Vortag“).
Das wurde mit echten Divera-Daten noch nicht geprüft; bitte einen ganztägigen Termin ansehen und melden, falls ein Tag zu viel oder zu wenig erscheint.

## Buchen und Ändern (Hinweise für die Mitglieder)

<table>
<tr>
<td align="center" valign="top"><img src="docs/bilder/buchen-formular-breit.png" alt="Buchungsformular: Zweck, Name, Zeitraum und Ressourcen; belegte Ressourcen sind markiert" width="480"><br><sub>Formular am Computer; belegte Ressourcen werden als „belegt“ markiert</sub></td>
<td align="center" valign="top"><img src="docs/bilder/buchen-formular-handy.png" alt="Buchungsformular auf dem Smartphone" width="200"><br><sub>auf dem Smartphone</sub></td>
</tr>
</table>


- Zweck, Name und E-Mail-Adresse sind Pflicht. Der Zweck ist in der Liste für alle sichtbar, Name und E-Mail sehen nur Admins.
- Eine Buchung mit mehreren Ressourcen wird nur gespeichert, wenn **alle** frei sind. Bei Wiederholungen zeigt eine Vorschau, welche
  Zeiten frei sind; danach kann man „alle“ oder „nur die freien“ buchen.
- Nutzergrenzen (einstellbar, für Admins aufgehoben): längste Dauer, größter Vorlauf, kein Beginn in der Vergangenheit.
- **Persönlicher Link:** Er steht in der Bestätigungsmail und auf der Bestätigungsseite. Wer ihn kennt, kann die Buchungen ändern oder
  löschen. Er wird nur als Hash gespeichert, ist 256 Bit lang und wird nicht indexiert. Beendete Buchungen sind nicht mehr änderbar,
  laufende nur noch im Ende, Zweck und Ressourcen.
- **Missbrauchsschutz:** Es gibt zwei Stundenlimits und weitere Schutzmaßnahmen:
  - **Je E-Mail-Adresse und Stunde** (Standard 20, einstellbar von 1 bis 500): Begrenzt, wie viele Buchungen eine Adresse pro Stunde
    anlegen darf. 20 reicht auch, um z. B. einen Jahresdienstplan aus Divera zügig zu buchen.
  - **Je Anschluss (IP-Adresse) und Stunde** (Standard 20, einstellbar von 1 bis 1000): Dieses Limit ist der Schutz gegen **Spam über
    viele verschiedene E-Mail-Adressen**. Das E-Mail-Limit allein ließe sich umgehen, indem jemand für jede Buchung eine neue Adresse
    eintippt; alle diese Anfragen kommen aber vom selben Internetanschluss und werden hier gezählt. Hinter einem gemeinsamen Anschluss
    (z. B. im Feuerwehrhaus) teilen sich alle Nutzer dasselbe Anschluss-Limit – bei Bedarf einfach erhöhen.
  - Eine Serie zählt als **eine** Buchung, abgelehnte Versuche zählen nicht.
  - Außerdem: 10 ungültige Link-Aufrufe pro 15 Minuten und ein verstecktes Lockfeld gegen Bots.
  - Beide Limits stellen Sie unter *Einstellungen* → *Buchungsregeln für Nutzer* ein. Admins unterliegen den Limits beim Anlegen unter
    *Buchungen* nicht.

## Buchungen für Admins

<p align="center"><img src="docs/bilder/admin-buchungen.png" alt="Adminbereich, Liste der Buchungen mit Ressourcen, Zeit, Zweck und Ersteller" width="720"></p>

<p align="center"><img src="docs/bilder/admin-divera-auswahl.png" alt="Buchung anlegen aus Divera-Terminen: Terminliste mit Häkchen, Suchfeld und Ressourcenauswahl" width="720"><br><sub>„Buchung anlegen“ → „Aus Divera-Terminen“: mehrere Divera-Termine auf einmal buchen</sub></p>


- Unter **Buchungen** lassen sich alle Buchungen suchen (Zweck, Name, E-Mail), auch beendete einblenden, anlegen, ändern und löschen. Die Liste zeigt nur Buchungen; Divera-Termine ohne Buchung stehen nicht darin.
  Admins dürfen auch in der Vergangenheit und ohne Dauer-/Vorlaufgrenzen buchen; Name und E-Mail sind optional.
- **Mehrere Divera-Termine auf einmal buchen:** Unter *Buchungen* → *Buchung anlegen* gibt es (nur bei eingerichteter Divera-Anbindung) den Umschalter
  **„Eigene Buchung | Aus Divera-Terminen“**. „Aus Divera-Terminen“ zeigt die laufenden und kommenden Divera-Termine als Liste mit Häkchen, mit Suchfeld
  (Titel, Ort, Datum) und „alle sichtbaren auswählen“. Danach wählen Sie die Ressourcen; sie gelten für alle gewählten Termine. **Zweck, Datum und Uhrzeit
  werden unverändert aus Divera übernommen** (keine Rasterung auf 30 Minuten, ganztägige Termine bleiben ganztägig). Jede Buchung ist mit ihrem Divera-Termin
  verknüpft (Kasten „Divera“). Es gibt keine Höchstzahl je Absenden und keine Bestätigungsmail; Name und E-Mail-Adresse sind optional und nur für Admins sichtbar.
  - Divera-Termine, zu denen es schon eine Buchung gibt, sind standardmäßig ausgeblendet; das Häkchen „auch Termine mit Buchung zeigen“ blendet sie mit
    der Markierung „schon gebucht“ ein.
  - Überschneidungen werden wie beim normalen Anlegen gezeigt: Sie können alles überschreiben (mit Begründung; betroffene Ersteller mit E-Mail-Adresse werden
    wie gewohnt informiert), nur die freien Termine buchen oder zurückgehen. Überschneiden sich zwei gewählte Divera-Termine untereinander mit derselben
    Ressource, wird nur der frühere gebucht.
  - Alle gewählten Termine entstehen als **eine Serie** ohne Bearbeitungslink. Im Protokoll steht ein Eintrag „Aus Divera-Terminen: …“ mit den ersten Titeln und der Anzahl.
  - Ohne JavaScript funktioniert die Auswahl, nur Suche und „alle auswählen“ fehlen; dann sind auch Termine mit Buchung sichtbar (mit Markierung).
- **Überschreiben:** Bei einer Überschneidung zeigt die Seite alle betroffenen Buchungen samt Name und E-Mail. Mit einer
  **Begründung** (Pflicht) kann der Admin überschreiben: Die belegte Ressource wird bei der bestehenden Buchung entfernt; bleibt keine
  übrig, wird die Buchung gelöscht. Der Ersteller erhält, soweit eine Adresse vorliegt, eine E-Mail mit der Begründung.
  Alles steht im **Protokoll**.
- Beim Löschen einer Buchung mit hinterlegter E-Mail-Adresse ist ebenfalls eine Begründung nötig; der Ersteller wird informiert.

## CSV-Import

Unter *Buchungen* → *CSV-Import* lassen sich bestehende Buchungen übernehmen (nur für Admins, mit Vorschau vor dem Speichern).
Importierte Buchungen haben keinen Namen, keine E-Mail-Adresse und keinen Bearbeitungslink; es werden **keine Mails** versendet und
nichts überschrieben. Grenzen: 1 MB, 500 Zeilen.

Format: Textdatei, UTF-8 (Excel „CSV UTF-8“; Windows-1252 wird erkannt), Trennzeichen `;` oder `,` (wird erkannt), erste Zeile mit den
Spaltenüberschriften:

```
Datum;Beginn;Ende;Zweck;Ressourcen;Enddatum
18.11.2026;19:00;21:30;Übungsdienst;Schulungsraum+LF 20;
19.11.2026;ganztägig;;TÜV;MTW;
20.11.2026;18:00;10:00;Zeltlager-Aufbau;Fahrzeughalle;21.11.2026
```

| Spalte | Pflicht | Inhalt |
|---|---|---|
| Datum | ja | `TT.MM.JJJJ` oder `JJJJ-MM-TT` |
| Beginn | ja | `HH:MM` im 30-Minuten-Raster, oder `ganztägig` |
| Ende | ja (bei ganztägig leer) | `HH:MM` im 30-Minuten-Raster |
| Zweck | ja | höchstens 150 Zeichen |
| Ressourcen | ja | eine oder mehrere, getrennt durch `+` (z. B. `SR+LF20` oder `Schulungsraum+LF 20`); zuerst wird über das Kürzel, dann über den Namen gesucht (Groß-/Kleinschreibung egal) |
| Enddatum | nein | nur bei mehrtägigen Buchungen |

Jede Zeile ist ein Einzeltermin. Zeilen mit unbekannter oder deaktivierter Ressource, falschem Raster oder in der Vergangenheit werden
übersprungen; bei Konflikten (mit bestehenden Buchungen oder innerhalb der Datei) wählen Sie „überspringen“ oder „alles abbrechen“.
Eine Vorlage lässt sich auf der Importseite herunterladen. Dieselbe Datei kann nicht doppelt importiert werden, weil die zweite
Vorschau alles als Konflikt zeigt.

## Webserver

- **Apache** (Normalfall): Die mitgelieferte `.htaccess` sorgt für die schönen Adressen (`/admin/login`) und sperrt die
  internen Ordner. `mod_rewrite` muss aktiv sein.
- **Läuft Apache hinter nginx** (wie bei vielen Hostern), gilt die `.htaccess` in der Regel ebenfalls.
- **Funktionieren die schönen Adressen nicht** (Fehlerseite 404 bei `/admin/login`): in `storage/config.php`
  `'pretty_urls' => false` setzen. Die Adressen lauten dann `index.php?r=/admin/login` und brauchen keine Umleitung. Die in
  Divera eingetragene Adresse ändert sich dann ebenfalls (unter *Links* neu kopieren).
- **Reines nginx ohne Apache**: `pretty_urls` auf `false` setzen **und** den Zugriff auf die internen Ordner sperren
  (Beispiel, Pfad anpassen):

  ```
  location ~ ^/(src|templates|install|storage|tests)/ { deny all; }
  ```

  Alle PHP-Dateien in `src/` und `templates/` brechen bei direktem Aufruf ohne Ausgabe ab, die Sperre ist
  eine zusätzliche Absicherung (besonders für `storage/sessions/`).
- **HTTPS:** Beginnt `base_url` in `storage/config.php` mit `https://`, leitet die Anwendung unverschlüsselte Aufrufe selbst auf https
  weiter (GET mit 301, andere Anfragen mit 308; das Ziel wird aus `base_url` gebaut, nie aus der Anfrage). Hinter einem Proxy, der
  die Verschlüsselung übernimmt, erkennt sie das an den üblichen Kopfzeilen (`X-Forwarded-Proto`, `X-Forwarded-Ssl`, `CF-Visitor` u. a.).
  Als Schutz vor Endlosschleifen leitet ein kurzlebiges Cookie (2 Minuten) nicht ein zweites Mal weiter. Die Seite *System* zeigt, ob die
  Anfrage als verschlüsselt erkannt wurde. Bei einer Schleife `'force_https' => false` in `storage/config.php` setzen. Bei einer
  `http://`-Basisadresse findet nie eine Weiterleitung statt. Zusätzlich sendet die Anwendung bei https den HSTS-Kopf.
- **Subdomain:** Eine eigene Subdomain (z. B. `buchung.beispiel.de`) ist empfohlen, aber nicht erforderlich.
- **Zeitzone:** Buchungen werden in UTC gespeichert und in Europe/Berlin angezeigt; die Uhrzeit bleibt über die Zeitumstellung
  hinweg gleich (eine Buchung um 19:00 bleibt um 19:00).

## E-Mail

Die Mailoptionen stehen unter **Einstellungen → E-Mail-Versand** (SMTP-Server, Port, Verschlüsselung, Benutzername, Passwort,
Absenderadresse, Absendername) und entsprechen dem Einrichtungsdialog. Empfohlen ist **SMTP mit einem Postfach der eigenen
Domain**; die Absenderadresse sollte zu dieser Domain gehören. Ohne SMTP-Server wird die einfache PHP-Funktion `mail()`
verwendet, die auf vielen Webspaces im Spam-Ordner landet. Beim Hoster sollten SPF und möglichst DKIM für die Domain eingerichtet sein.

- Die SMTP-Zugangsdaten liegen **in der Datenbank**, das Passwort **verschlüsselt** (AES-256-GCM). Der Schlüssel dazu wird aus
  `app_key` in `storage/config.php` abgeleitet. **Sichern Sie daher Datenbank und `config.php` gemeinsam** und ändern Sie
  `app_key` nicht, sonst muss das SMTP-Passwort neu eingegeben werden.
- Im Kasten *E-Mail-Versand* der Einstellungen sendet **„Testnachricht senden“** eine Nachricht mit den gespeicherten Einstellungen an Ihre eigene Adresse.
- Unterstützt: STARTTLS (Port 587), SSL (Port 465) und unverschlüsselt (nur im internen Netz), Anmeldung per PLAIN oder LOGIN.
- Mails werden versendet bei: Buchungsbestätigung, Änderungen durch Admins (Überschreiben/Löschen), Einladung neuer Benutzer, Passwort-Link.
  Schlägt der Versand fehl, bleibt die Buchung bestehen; der persönliche Link steht dann auf der Bestätigungsseite.

## Sicherheit und Datenschutz (Überblick für Betreiber)

<p align="center"><img src="docs/bilder/admin-einstellungen-regeln.png" alt="Einstellungen: Buchungsregeln, Zugang und Sitzung, Aufbewahrung" width="640"></p>


- Passwörter werden nur als Hash gespeichert. Der Zugang der Nutzer erfolgt über signierte Links (HMAC-SHA256, nichts wird
  gespeichert, standardmäßig 30 Minuten gültig) und eine Sitzung mit gleitendem Ablauf.
- Persönliche Links und Passwort-Links werden nur als SHA-256-Hash gespeichert.
- Anmeldeschutz: Sperre eines Kontos nach 5 Fehlversuchen (15 Minuten) und Begrenzung pro Besucheradresse. Besucheradressen
  werden nur als gesalzener Hash und nur für die Dauer des Zählfensters gespeichert.
- **Bedienung:** Alle Seiten sind per Tastatur bedienbar (Sprunglink „Zum Inhalt springen“, sichtbarer Fokus); auf schmalen Fenstern ist das
  Verwaltungsmenü einklappbar (ohne JavaScript bleibt es offen). Text- und Rahmenfarben erreichen die Kontraste nach WCAG AA
  (Text mindestens 4,5:1, Ränder von Bedienelementen mindestens 3:1, hell und dunkel). Das ist eine Prüfung der Farbwerte und ein Browser-Test,
  kein vollständiges Barrierefreiheits-Gutachten und keine Prüfung mit Screenreadern.
- **Zugang ohne Konto:** Die Buchenden haben kein Konto, daher gibt es nichts, was sich einzeln sperren ließe. Ein Zugangslink aus Divera gilt
  nur für die eingestellte Zeit (Standard 30 Minuten), die Sitzung danach nur bei Aktivität. Ein einmal ausgegebener Zugangslink lässt sich
  nicht vorzeitig widerrufen; Missbrauch begrenzen die Zähler je Besucheradresse und je E-Mail-Adresse. Alles, was Buchende tun, steht mit
  ihrem angegebenen Namen im Protokoll. Der Name ist eine Angabe der Person und nicht geprüft.
- Alle Formulare sind gegen fremde Seiten (CSRF) geschützt, alle Datenbankzugriffe verwenden Prepared Statements,
  alle Ausgaben werden maskiert. Die Seiten kommen ohne Inline-Skripte und Inline-Stile aus und senden eine strenge
  Content-Security-Policy. Doppelbuchungen werden in einer Transaktion mit Zeilensperre auf den Ressourcen verhindert.
- Name und E-Mail-Adresse der Buchenden werden zusammen mit der Buchung gespeichert und 7 Tage nach deren Ende gelöscht (einstellbar).
  **Der Name der Buchenden steht zusätzlich im Protokoll** (Buchung angelegt, geändert, gelöscht) und bleibt dort, bis die Aufbewahrung des
  Protokolls abläuft (Standard 12 Monate, einstellbar; `0` = unbegrenzt). Die E-Mail-Adresse der Buchenden steht nicht im Protokoll.
  Wer den Namen früher loswerden will, verkürzt die Aufbewahrung des Protokolls unter *Einstellungen*.
- **Gespeicherte Daten:** Name und E-Mail-Adresse der Buchenden (siehe oben), Anzeigename, E-Mail-Adresse und Passwort-Hash der
  Admins, ein Protokoll (Admin-Aktionen, Aktionen der Buchenden mit deren Namen, Fehlanmeldungen mit der eingegebenen E-Mail-Adresse und einer Kurzkennung der Besucheradresse), gehashte Besucheradressen für die Zähler (kurz), abgelehnte Aufrufe der iframe-Liste (30 Tage).
  **Dienste Dritter:** Standardmäßig keine. Die Anwendung lädt nichts von fremden Servern; die Seiten kommen ohne externe Schriften, Skripte oder
  Karten aus. Mails gehen über den SMTP-Server, den Sie eintragen. **Nur wenn Sie die Divera-Termine einschalten,** ruft der Server Divera ab
  (Titel, Ort, Zeiten, auf Wunsch der Beschreibungstext; keine Personendaten, siehe Abschnitt „Termine aus Divera in die Ressourcenbuchung einbinden“). Divera-Titel, -Orte und -Zeiten sind dann überall sichtbar,
  wo die Terminliste oder Gesamtliste sichtbar ist, also auch für alle, die die iframe-Adresse kennen. Ob Ihre Divera-Termine dafür geeignet sind, entscheiden Sie
  (Sichtbarkeit über den Monitor-Benutzer, Beschreibungstext aus; private Divera-Termine werden von Divera nie ausgeliefert). Ein Auftragsverarbeitungsvertrag mit Divera besteht vermutlich ohnehin; das klären Sie.
- Dieser Überblick ist eine Information für Betreiber. Eine Datenschutzerklärung und ein Impressum gehören nicht zur Anwendung; wo sie nötig sind, gehören sie zur Seite des Betreibers.
  Mit dem Webspace-Anbieter ist ein Auftragsverarbeitungsvertrag zu klären (über Wehrleitung bzw. Gemeinde).
- Hinter einem Proxy zeigt die Systemprüfung die erkannte Besucheradresse. Stimmt sie nicht, kann in `config.php`
  `client_ip_header` (z. B. `X-Forwarded-For`) gesetzt werden.
- **Datensicherung:** Datenbank und `storage/config.php` regelmäßig sichern (siehe E-Mail).

## Protokoll

Unter *Protokoll* stehen die Aktionen der Admins, der Buchenden (anlegen, ändern, löschen; mit dem angegebenen Namen) und der
Anwendung selbst (täglicher Wartungslauf mit der Zahl gelöschter Einträge, Datenbank-Update, fehlgeschlagene Anmeldungen).
Änderungen stehen als **„vorher → nachher“** (Einstellungen, Ressourcen, Buchungen). Passwörter, Links und Tokens werden nie aufgezeichnet;
das SMTP-Passwort erscheint nur als „geändert“. Eine Eingabe im E-Mail-Feld der Anmeldung, die keine E-Mail-Adresse ist, wird nicht
übernommen (sie könnte ein falsch eingetipptes Passwort sein). Je Besucheradresse werden höchstens 5 Fehlanmeldungen je Zeitfenster
einzeln eingetragen, danach ein Sammelhinweis, damit das Protokoll nicht überläuft.

- **Filter:** Zeitraum (Ortszeit), Aktion, Benutzer, Suchtext in den Einzelheiten; 50 Einträge je Seite.
- **CSV-Export** („Als CSV-Datei laden“): die gefilterten Einträge, Semikolon-getrennt, UTF-8 mit Kennzeichen für Excel, höchstens
  20 000 Zeilen (ein Hinweis in der Datei nennt eine Kürzung). Zellen, die ein Tabellenprogramm als Formel deuten würde, werden mit
  einem Hochkomma entschärft. Der Export steht selbst im Protokoll.
- **Aufbewahrung:** in den Einstellungen in Monaten; `0` heißt unbegrenzt.
- Kann ein Eintrag nicht gespeichert werden, läuft die Aktion trotzdem weiter; der Fehler steht im Server-Protokoll.

## Update und Datensicherung

- **Update:** Alles **außer dem Ordner `storage/`** durch die neue Version überschreiben. In `storage/` liegen die Konfiguration
  (`config.php`), Sitzungen und Logdateien. Die Versionsnummer steht in der ersten Zeile dieser Datei.
- **Datenbank-Updates laufen automatisch:** Beim ersten Aufruf nach einem Update führt die Anwendung fehlende Änderungen am
  Datenbankschema aus (Einstellung `schema_version`, Programmdatei `src/Migrator.php`). Jeder Schritt prüft selbst, ob er schon
  angewendet ist. Schlägt ein Schritt fehl, zeigt die Anwendung eine Meldung, schreibt Details in `storage/php-errors.log.php`
  und bleibt gesperrt, bis das behoben ist. Ein erfolgreiches Update steht im Protokoll („Datenbank aktualisiert“).
  **Das erste Datenbank-Update** (Version 0.3, Schema-Version 1 → 2: Tabelle `divera_events`, Spalten `divera_event_id` und `divera_title` in `bookings`)
  lief auf der Installation des Entwicklers (MySQL) fehlerfrei; automatisierte Tests laufen mit SQLite. **Sichern Sie vor jedem Update die Datenbank.**
- **Sicherung:** Datenbank (Export, bei gemeinsam genutzter Datenbank nur die Tabellen mit Ihrem Präfix) **und** den Ordner
  `storage/` (vor allem `config.php`) sichern. Das SMTP-Passwort in der Datenbank ist mit `app_key` aus `config.php` verschlüsselt,
  beides gehört zusammen.
- **Sichern Sie vor jedem Update** die Datenbank.

## Wenn etwas nicht klappt

- **Der Einrichtungsdialog meldet, `storage/` sei nicht beschreibbar:** Schreibrechte für den Webserver setzen (755 oder 775).
- **Schöne Adressen funktionieren nicht** (404 bei `/admin/login`): `mod_rewrite` aktivieren lassen oder `'pretty_urls' => false` in `storage/config.php` (siehe Abschnitt Webserver).
- **Einrichtung neu starten:** `storage/config.php` löschen (die Datenbank bleibt bestehen; „Vorhandene Installation übernehmen“ wählen).
- **E-Mails kommen nicht an:** *Einstellungen → Kasten E-Mail-Versand → Testnachricht senden*, SMTP-Daten prüfen, Spam-Ordner, SPF/DKIM beim Hoster.
- **Die Liste erscheint in Divera nicht:** Seite *Links*, „Zuletzt abgelehnte Aufrufe“ und der Abschnitt „Fehlersuche“ oben.
- **Endlosschleife oder „zu viele Weiterleitungen“ nach der Einrichtung mit https:** `'force_https' => false` in `storage/config.php` (siehe Abschnitt Webserver, HTTPS).
- **Fehlerseite „Es ist ein Fehler aufgetreten“:** Details stehen in `storage/php-errors.log.php` und `storage/error.log.php`.

## Technik

- PHP 8.1 oder neuer (getestet mit 8.3), PDO MySQL, mbstring, OpenSSL (für das verschlüsselte SMTP-Passwort); MySQL/MariaDB mit InnoDB und utf8mb4.
- Kein Framework, **keine mitgelieferten Fremdbibliotheken** (daher keine Versionen und Lizenzen Dritter aufzuführen).
- **Eigener Mail-Versand statt PHPMailer:** Die Anwendung versendet reine Textmails über einen kleinen eigenen SMTP-Client
  (`src/Mailer.php`; STARTTLS, SSL, PLAIN/LOGIN, ersatzweise `mail()`). Begründung: Der Webspace erlaubt weder Composer noch SSH, und für
  Textmails an wenige Empfänger genügt dieser kleine, prüfbare Umfang; so entfällt eine mitzuliefernde und zu pflegende Fremdbibliothek.
  Grenzen: keine Anhänge, kein HTML. Er wird gegen einen lokalen Test-Server getestet, nicht gegen echte Mailserver.
- **Lizenz:** GNU Affero General Public License, Version 3 oder später (siehe Abschnitt „Lizenz“).

## Tests

```
php tests/run.php
```

Prüft Prüfregeln, Zeitumrechnung (inkl. Zeitumstellung), Wiederholungen, Buchungsprüfung (Konflikte, Serien, Überschreiben),
signierte Links, Embed-Prüfung, Aufräumen, Anmeldeschutz, Migrator, Sitzungsgültigkeit (`auth_epoch`), zentrale CSRF-Prüfung, Einladung, Protokoll (Filter, „alt → neu“, CSV-Schutz), HTTPS-Weiterleitung, Divera-Abruf (mit Ersatz-Antworten: Aufbau, Fehlerfälle, Zeiten, Zwischenspeicher, Migrationsschritt), Tabellenpräfix, den Einrichtungsdialog, das Datenbankschema (SQLite als Ersatz)
und den E-Mail-Versand gegen einen kleinen lokalen Test-Server. Es werden keine echten Daten berührt. Der Ordner `tests/` kann
auf dem Webspace weggelassen werden.

**Grenzen der Tests:** Die automatischen Tests laufen mit SQLite und frei erfundenen Divera-Antworten; das MySQL-Schema und die Zeilensperre (`SELECT … FOR UPDATE`) sowie der Abruf der echten Divera-Schnittstelle sind dort nicht abgedeckt. Beim Entwickler laufen Einrichtung, Update, Mailversand, Divera-Abruf und die Liste im Divera-iframe (Browser) auf Apache hinter nginx mit PHP 8.3 und MySQL. **Nicht geprüft** sind: andere Hoster und Datenbankversionen, reines nginx ohne Apache, das Verhalten der Divera-App auf Android/iOS, sehr lange Divera-Terminlisten und Ganztagstermine mit ungewöhnlichen Angaben. Das Zusammenspiel mit Ihrem Hoster prüfen Sie nach der Einrichtung auf der Seite *System*, mit der Testnachricht und auf der Seite *Links*.

Die Ordner `tests/`, `docs/` und `.github/` werden zum Betrieb nicht gebraucht und können auf dem Webspace weggelassen werden.

## Lizenz

Copyright © 2026 Henning Peters und Mitwirkende. Diese Anwendung steht unter der **GNU Affero General Public License, Version 3 oder
später (AGPL-3.0-or-later)**; der Lizenztext steht in der Datei `LICENSE`. Sie dürfen die Anwendung frei nutzen, ändern und weitergeben.

**Wichtig für Betreiber, die den Code ändern:** Die AGPL verlangt, dass Sie Nutzern, die Ihre geänderte Version über das Netz benutzen, auch
den **Quelltext Ihrer Änderungen** zur Verfügung stellen (AGPL § 13). Wer die Anwendung unverändert betreibt, hat diese Pflicht nicht.
Jede Quelldatei trägt einen Urheberhinweis und die Kennung `SPDX-License-Identifier: AGPL-3.0-or-later`.

**Sicherheitslücken melden:** bitte nicht öffentlich, sondern über die private Meldefunktion von GitHub (siehe `SECURITY.md`).
Hinweise zur Einrichtung des Repositorys auf GitHub (Sicherheitsprüfungen, Releases) stehen in `docs/GITHUB.md`.

## Ordnerstruktur

```
index.php          Einstieg (alle Anfragen)
assets/            Stylesheets (style.css, embed.css), kleines Skript, Favicon
install/           Datenbankschema (schema.sql), Vorlage der Konfiguration (config.sample.php)
src/               Programmcode (src/Booking: Buchungslogik, src/Divera: Abruf der Divera-Termine, src/Setup: Einrichtungsdialog)
templates/         Seiten
storage/           config.php (Ihre Werte, nie weitergeben), Sitzungen und Logdateien (beschreibbar)
tests/             automatische Tests
docs/              Bilder für diese README (docs/bilder) und Hinweise zu GitHub (GITHUB.md)
.github/           Sicherheitsprüfungen auf GitHub (Semgrep, Dependabot)
LICENSE            Lizenztext (AGPL-3.0-or-later)
SECURITY.md        Meldeweg für Sicherheitslücken, Hinweise für Betreiber
```
