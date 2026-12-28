# Übergabe an einen neuen Chat – EduKSX-Finance

Stand: **28.12.2026** – Budget und Kostenkontrolle nach HRM2 umgesetzt. Erste Version: 0.2.0.
Aktueller Stand: [PROJEKTSTAND.md](PROJEKTSTAND.md), Fachkonzept: [KONZEPT.md](KONZEPT.md). Bei jeder Übergabe nachführen.

## Start nächster Chat (Übergabe 28.12.2026)

**Zuerst lesen:** CLAUDE.md → AGENTS.md → dieser Abschnitt → PROJEKTSTAND.md → KONZEPT.md.

**Stand Code und CI**

- `main` enthält das Modul (Pull Request 5 am 24.12.2026 gemergt). Der Test auf dem lokalen Docker steht aus.
- Version: 0.2.0 (erstes Release). Tag und Release legt `release.yml` nach dem Merge an. Nächster Meilenstein: 0.3.0.
- Prüfen: `composer ci:check`. Lokal starten: `docker-lokal.bat` bzw. `docker/lokal.sh`.

**Offen**

| Punkt | Status |
| --- | --- |
| Pull Request 5 prüfen und mergen | Erledigt |
| Modul auf dem lokalen Docker testen ([#11](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/11)) | Offen |
| Budget und Jahresrechnung aus dem PDF testen ([#23](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/23)) | 🟢 Erledigt |
| Dashboard mit Grafiken testen ([#27](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/27)) | 🟢 Erledigt |
| Tabellen und Excel-Ausgabe nach den Formularsätzen testen ([#24](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/24)) | 🟢 Erledigt |
| Startskript nach einem Squash-Merge testen ([#26](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/26)) | 🟢 Erledigt |
| Konto anlegen testen ([#13](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/13)) | 🟢 Erledigt |
| Formeln beim Export reparieren testen ([#14](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/14)) | 🟢 Erledigt |
| Excel-Dateien und Belege vom Einchecken ausgeschlossen ([#19](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/19)) | 🟢 Erledigt |
| Sitemap aus EduKSX-UI und Signet ([#21](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/21)) | Im Test |
| `docker/lokal.sh` an den Vertrag des Blueprints anpassen ([#31](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/31)) | Im Test |
| Eigene Diagramm-Umgehungen mit EduKSX-UI 0.18 zurückbauen ([#32](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/32)) | Im Test |
| Schrift Inter mit der Anwendung ausliefern ([#33](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/33)) | Im Test |
| Entscheide F1–F34 im Konzept abnehmen ([#10](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/10)) | Im Test |
| Repository-Einstellungen von Hand (Startseite, Releases, Pushes, Issues, Code review limits, Sponsorships) | Erledigt |
| Secret `BLUEPRINT_ADMIN_TOKEN` setzen, dann Workflow «Einstellungen anwenden» starten (Rulesets, Pages, Umgebungen) | Erledigt |
| DSFA bzw. Vorabkontrolle: Entwurf der Unterlagen der zuständigen Stelle vorlegen ([#3](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/3)) | In Arbeit |
| Prüfliste an die Finanzverwaltung geben ([#17](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/17)) | In Arbeit |
| Formeln beim Excel-Export immer reparieren ([#37](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/37)) | Im Test |
| DB-Standard 1.5 übernehmen ([#38](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/38)), Freigabe fehlt | Offen |
| Weitere Punkte mit Issue: [Konzept, Abschnitt 5](KONZEPT.md#5-offene-punkte) | Offen |

**Hinweise für die Arbeit**

- Das Repository ist öffentlich: nie echte Budgets, Rechnungen, Namen oder Beträge einchecken. Tests verwenden nur die
  erfundenen Dateien in `tests/Fixtures` (erzeugt aus dem Code).
- Beispieldaten: `php artisan migrate:fresh --seed` (demo@example.org, demo-passwort-123), nie auf echten Daten.
- PostgreSQL braucht das Schema `finance`: `create schema finance`.
- PDF von Budget und Jahresrechnung brauchen `poppler-utils` und `qpdf` (im Image enthalten). Echte PDF nur lokal prüfen;
  `tests/Fixtures/jahresrechnung-beispiel.pdf` ist erfunden und stammt aus der eigenen Ausgabe.
- Ein Export ohne Änderungen muss identische Blätter liefern (`BudgetImportExportTest`).

**Arbeitsregeln** (siehe AGENTS.md)

- Jedes Thema aus dem Chat → Issue mit Testliste; Status `_1 bereit` → `_2 in Arbeit` → `_3 Beta-Test`.
- Verbesserungen aus dem Test nur als Issue anlegen; umsetzen erst nach Freigabe.
- Releases nur nach ausdrücklicher Freigabe; `VERSION`, Tags und Releases nicht anfassen.
- Löschen nur nach Rückfrage.

## Sitzungen

### Sitzung 28.12.2026 – Entscheide abgenommen

- F1–F34 abgenommen, F9–F18 mit Vorbehalt der Finanzverwaltung. Reihenfolge: zuerst Test mit den eigenen Dateien ([#11](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/11))
  und Befunde beheben; Server ([#16](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/16)) und EduKSX-Ident ([#15](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/15)) warten.
- Der Excel-Export repariert Formeln jetzt immer ([#37](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/37)); der Parameter `reparieren` entfällt.
- SharePoint für Belege ([#12](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/12)) erst nach Datenschutzprüfung und Freigabe der App. Offen: massgebende Fassung, Löschung.
- Startskript nach dem Vertrag des Blueprints, Diagramme aus EduKSX-UI, Schriften mitgeliefert (#31–#33).
- Modulregister: eingereicht als [EduKSX-Architektur #478](https://github.com/MarkusKeller8200/EduKSX-Architektur/issues/478).

### Sitzung 28.12.2026 – Version 0.2.0

- Issues #13, #14, #19, #23, #24, #26 und #27 im Auftrag von Projektverantwortliche:r abgehakt und geschlossen (0.2.0).
- Alle übrigen Issues und die Pull Requests von Dependabot (#7, #8) liegen auf «0.3.0 – Abnahme, Betrieb und Anbindung».
- Das Admin-Issue #2 bleibt dauerhaft offen oder wird mit Meilenstein geschlossen; offen hält es das Release 0.3.0 auf.

### Sitzung 28.12.2026 – Blueprint 0.17.0 und EduKSX-UI 0.18.0

- Blueprint mit `apply.py --aktualisieren --nur-dateien` übernommen, ohne Konflikte.
- Sitemap und Pflichtlinks der Fusszeile kommen jetzt aus EduKSX-UI. Neue Hauptmenüs brauchen ein Kurzwort `short`.
- Stile Klassisch, Campus, Bühne und Clay sind wählbar. Der Text in `color-scheme.blade.php` ist eine Kopie von
  `colorSchemeInitScript()` und bei jedem Update von EduKSX-UI zu vergleichen.
- EduKSX-UI hat noch kein eigenes Symbol für `finance`; bis dahin erscheint das allgemeine EduKSX-Symbol.

### Sitzung 24.12.2026 – Offene Punkte aus dem Konzept

- Konto anlegen (`app/Finance/Excel/LedgerSheetBuilder.php`), Formeln reparieren (`LedgerRepair.php`), Grafiken zur
  Schulgemeinde (`StatementReport::charts()`), F31–F33. Mit einer echten Abrechnung lokal geprüft und in LibreOffice neu gerechnet.
- DB-Standard 1.4 übernommen (F34): Tabellenart und Beschreibungen in `app/Data/TableTexts.php`. Neue Tabellen dort und in
  `docs/DATENMODELL.md` eintragen und in ihrer Migration `StrictSchema::comment()` aufrufen.
- Die OpenAPI-Beschreibung hatte 30 Lücken gegen den API-Standard; behoben, die CI prüft sie jetzt.
- `docker/lokal.sh` benennt einen Branch mit eigenen Commits in `docker-lokal-JJJJ-MM-TT` um, statt abzubrechen.

### Sitzung 24.12.2026 – Tabellen und Excel nach den Formularsätzen

- Neue Tabellen in `app/Statements/StatementAnnex.php`, Angaben in `statement_inputs`, Excel-Ausgabe in
  `app/Statements/StatementWorkbook.php` (F27–F30). Mit zwei echten Dokumenten lokal geprüft, erneutes Einlesen ergibt dieselben Zahlen.
- Abschlüsse, die vorher eingelesen wurden, haben noch keine Angaben: einmal neu einlesen oder die Angaben von Hand erfassen.
  Neu einlesen überschreibt Bearbeitungen.

### Sitzung 24.12.2026 – Dashboard mit Grafiken

- Übersicht mit Verlauf, Kostenstellen, Sachgruppen, Jahresvergleich und Verpflichtungskrediten (F24–F26). Zahlen aus
  `app/Finance/DashboardService.php`, Bausteine in `resources/js/components/charts.tsx`.
- Die Beispieldaten enthalten neu ein Vorjahr 2025, damit Verlauf und Jahresvergleich etwas zeigen.
- `LineChart` und `BarChart` aus EduKSX-UI 0.13 passen nicht für grosse Beträge und lange Namen; Umgehung in `charts.tsx`,
  nach einer Verbesserung in EduKSX-UI zurückbauen.

### Sitzung 24.12.2026 – Budget und Jahresrechnung der Schulgemeinde

- Bereich «Schulgemeinde» mit Einlesen, Bearbeiten und Ausgabe als PDF (F19–F23). Mit zwei echten Dokumenten lokal geprüft: alle
  gedruckten Totale stimmen, erneutes Einlesen der Ausgabe ergibt dieselben Zahlen.

### Sitzung 24.12.2026 – Aufbau nach HRM2

- Blueprint angewendet, Stand 0.1.0 übernommen, auf EduKSX-Core 0.11 und EduKSX-UI 0.13 gehoben.
- HRM2 umgesetzt (F9–F17), Administration mit zweitem Faktor, Hilfe- und Rechtsseiten, Docker und CI.

### Sitzung 24.12.2026 – Repository-Einstellungen

- Token `BLUEPRINT_ADMIN_TOKEN` für dieses Repository freigegeben, Einstellungen von Hand gesetzt und in
  `.github/blueprint.toml` als erledigt eingetragen.
- Workflow «Einstellungen anwenden» ausgeführt: 15 erledigt, 0 fehlgeschlagen.
- Achtung: Wird die Repository-Liste des Tokens gleichzeitig an zwei Orten bearbeitet, überschreibt die zweite
  Speicherung die erste. Fehler 403 im Workflow heisst zuerst: Liste des Tokens prüfen.

### Sitzung 24.12.2026 – Excel-Export und PDF-Rechnung

- Alle offenen Punkte als Issues erfasst ([#10](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/10) bis [#19](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/19), `triage`, Meilenstein 0.2.0) und im Konzept verlinkt.
- Nichts am Code geändert. Umsetzung erst nach Freigabe.

### Sitzung 24.12.2026 – Prüfung von Oberfläche, Core und erster Anmeldung

- Oberfläche an die Richtlinie von EduKSX-UI angeglichen: Suche, Seitenbreite, Vollbild, Sitemap aus den Menüdaten, Datenlizenz.
- Einmalpasswort: `docker/lokal.sh` legt das erste Konto an und schreibt `docker/einmalpasswort.txt` (nie einchecken).
- Core: Konformitätsprüfungen für Rollen, Klassifizierung und Protokoll ergänzt. Das Protokoll maskiert jetzt Personendaten,
  das Modul ist als «vertraulich» eingestuft.
- Erster Start unter Windows: Port 8094 statt 8092 (dort läuft «eduksx-ai»); das Skript erkennt sein Repository jetzt auch
  in Git Bash. `MSYS_NO_PATHCONV` dort nicht global setzen, sonst findet Git den Ordner nicht.
- Der Baustein `Sitemap` fehlt in EduKSX-UI 0.13; mit der nächsten Version übernehmen.

## Entscheide

- Entscheid 24.12.2026: Branch `main` mit dem Grundstock des Blueprints angelegt.
