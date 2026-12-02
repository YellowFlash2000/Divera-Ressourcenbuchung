# Veröffentlichung auf GitHub (Release 1.0)

Diese Anleitung beschreibt, wie das Projekt öffentlich auf GitHub bereitgestellt und
abgesichert wird. Lizenz: AGPL-3.0-or-later (siehe `LICENSE`).

## 1. Vor dem Hochladen

1. **`LICENSE` ersetzen.** Die mitgelieferte Datei ist nur ein Platzhalter. Laden Sie den
   offiziellen Text von <https://www.gnu.org/licenses/agpl-3.0.txt> herunter und ersetzen
   Sie den Inhalt der Datei `LICENSE` vollständig. Erst dann erkennt GitHub die Lizenz
   automatisch.
2. **Keine Zugangsdaten hochladen.** Die `.gitignore` schließt `storage/config.php`,
   Protokolle, Sitzungen, den Einrichtungscode und SQLite-Dateien aus. Prüfen Sie trotzdem
   vor dem ersten Upload, dass diese Dateien nicht im Ordner liegen (Divera-Schlüssel,
   Datenbank- und Mailpasswörter stehen in `storage/config.php` bzw. in der Datenbank).
3. Die Bilder in `docs/bilder/` zeigen ausschließlich erfundene Beispieldaten
   („Feuerwehr Beispielstadt“).

## 2. Repository anlegen

1. Auf GitHub oben rechts **+ → New repository**.
2. Name z. B. `ressourcenbuchung`, Sichtbarkeit **Public**.
3. Kein README, keine `.gitignore`, keine Lizenz von GitHub anlegen lassen (liegen schon im Projekt).
4. **Create repository**.
5. Dateien hochladen:
   - ohne Git: auf der Repository-Seite **uploading an existing file** wählen und den
     Inhalt des Projektordners hineinziehen (den Ordner `.github` nicht vergessen; versteckte
     Ordner werden vom Datei-Manager manchmal nicht mitgezogen).
   - mit Git:
     ```
     git init
     git add .
     git commit -m "Ressourcenbuchung 1.0"
     git branch -M main
     git remote add origin https://github.com/<konto>/ressourcenbuchung.git
     git push -u origin main
     ```

## 3. Sicherheitsfunktionen einschalten

Alle Punkte unter **Settings → Advanced Security** (je nach Oberfläche auch „Code security“).
Diese Schalter kann nur der Repository-Inhaber setzen; sie lassen sich nicht per Datei im
Projekt aktivieren.

| Funktion | Einstellung | Wofür |
|---|---|---|
| **Private vulnerability reporting** | Enable | Schwachstellen werden vertraulich über den Reiter *Security → Report a vulnerability* gemeldet (siehe `SECURITY.md`). |
| **Secret scanning** | Enable | Erkennt versehentlich hochgeladene Schlüssel und Passwörter. |
| **Push protection** (unter Secret scanning) | Enable | Blockiert einen Push, der ein erkanntes Geheimnis enthält. |
| **Dependabot alerts / security updates** | Enable (optional) | Das Projekt hat keine Fremdbibliotheken; relevant nur für die GitHub Actions. |
| **Dependabot version updates** | schon konfiguriert | `.github/dependabot.yml` hält die GitHub Actions aktuell (wöchentlich, nur Action-Versionen). |

## 4. Semgrep-Prüfung (PHP und JavaScript)

Die Datei `.github/workflows/semgrep.yml` führt bei jedem Push auf `main`, bei jedem Pull
Request und einmal pro Woche eine statische Analyse mit Semgrep aus (Regelpakete
`p/php`, `p/javascript`, `p/security-audit`, `p/owasp-top-ten`; der Ordner `tests/` wird
ausgenommen). Die Ergebnisse erscheinen unter **Security → Code scanning**.

Hinweise:

- Der Workflow konnte bei der Entwicklung **nicht ausgeführt werden** (keine
  Netzwerkverbindung). Prüfen Sie nach dem ersten Push unter **Actions**, ob er
  erfolgreich durchläuft. Bei einem Fehler genügt die Fehlermeldung aus dem Protokoll, um
  die Datei anzupassen.
- Treffer sind Hinweise, keine Urteile. Prüfen Sie jeden einzeln; bekannte Fehlalarme
  können Sie unter *Code scanning* als „False positive“ schließen.
- Das Hochladen der Ergebnisse (SARIF) in *Code scanning* ist bei öffentlichen
  Repositories kostenlos.

### CodeQL

CodeQL ist **bewusst nicht eingerichtet**: Es unterstützt PHP nicht. Für JavaScript
würde es nur die eine kleine Datei `assets/app.js` prüfen, die Semgrep ebenfalls abdeckt.

## 5. Release veröffentlichen

1. Auf der Repository-Seite rechts **Releases → Create a new release**.
2. **Choose a tag**: `v1.0.0` eingeben und *Create new tag* wählen.
3. Titel: `Ressourcenbuchung 1.0`.
4. Beschreibung: kurze Zusammenfassung der Funktionen (siehe README) und der Hinweis auf
   die AGPL-Lizenz.
5. Optional die ZIP-Datei des Projekts als Anhang hochladen (**Attach binaries**).
6. **Publish release**.

## 6. Repository-Seite

- Unter **About** (Zahnrad) Kurzbeschreibung und Themen eintragen, z. B. `php`, `mysql`,
  `divera247`, `feuerwehr`, `raumbuchung`.
- Das Repository-Bild (Social preview) kann unter *Settings → General* gesetzt werden,
  z. B. mit einem der Bilder aus `docs/bilder/`.

## 7. Pflege

- Pull Requests von Dependabot (GitHub Actions) prüfen und übernehmen.
- Gemeldete Schwachstellen vertraulich bearbeiten (*Security → Advisories*) und erst nach
  dem Fix offenlegen.
- Neue Versionen: Dateien aktualisieren, Versionsnummer in der ersten Zeile der `README.md`
  anpassen, neuen Release mit Tag anlegen. Datenbankänderungen gehören als neuer Schritt in
  `src/Migrator.php` (und in `install/schema.sql`).
