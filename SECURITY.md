# Sicherheitshinweise

## Sicherheitslücken melden

Bitte melden Sie Sicherheitslücken **nicht** als öffentliches Issue und nicht per E-Mail, sondern **privat über GitHub**:

1. Im Repository den Reiter **Security** öffnen.
2. **Report a vulnerability** (Sicherheitslücke melden) wählen.
3. Beschreiben Sie, was Sie gefunden haben, wie man es nachvollziehen kann und welche Version betroffen ist.

Bitte keine echten Zugangsdaten, Schlüssel oder personenbezogene Daten in die Meldung schreiben. Meldungen werden vertraulich behandelt
und nach Möglichkeit mit einer Korrektur veröffentlicht, bevor Einzelheiten bekannt werden.

## Unterstützte Versionen

| Version | Unterstützt |
|---|---|
| 1.x (jeweils die neueste) | ja |
| 0.x (Testversionen) | nein, bitte auf 1.x aktualisieren |

## Hinweise für Betreiber

- **Aktuell bleiben:** Neue Versionen einspielen (alles außer `storage/` überschreiben, vorher die Datenbank sichern, siehe README).
- **HTTPS verwenden** und in `storage/config.php` die Basis-Adresse mit `https://` eintragen.
- **Nach der Einrichtung prüfen**, dass `…/storage/config.php`, `…/src/`, `…/install/schema.sql` und `…/README.md` nicht abrufbar sind
  (Fehler 403 oder 404, kein Text). Auf Servern ohne Apache-`.htaccess` (reines nginx) die Ordner `src/`, `templates/`, `install/`,
  `storage/` und `tests/` im Server sperren (siehe README, Abschnitt Webserver).
- **`storage/config.php` nie weitergeben.** Sie enthält die Datenbank-Zugangsdaten und den geheimen Schlüssel `app_key`.
  Wer ihn ändert, macht alle Zugangslinks ungültig und das gespeicherte SMTP-Passwort sowie den Divera-Schlüssel unlesbar.
- **Starke, einmalige Passwörter** für die Admin-Konten; nicht mehr benötigte Konten löschen.
- Die **iframe-Adresse** der Terminliste enthält einen geheimen Schlüssel. Bei Verdacht auf Weitergabe auf der Seite *Links* erneuern.
- Die Ordner `tests/`, `docs/` und `.github/` werden im Betrieb nicht gebraucht und können auf dem Webspace weggelassen werden.
- Den Divera-Zugangsschlüssel nur mit den nötigen Rechten (Monitor-Benutzer, nur Termine) verwenden.
