# Projektstart – EduKSX-Finance

Stand: 2026-12-24 · Status: **OFFEN** – Grundgerüst erst nach Bestätigung durch Projektverantwortliche:r

Steckbrief aus der Start-Checkliste (`start.py --ziel …` im GitHub-Blueprint). Er ist die Grundlage für das Grundgerüst
und für die Konfiguration in `.github/blueprint.toml`. Änderungen hier festhalten und `start.py` erneut ausführen.

## Ziel

Budgetierung und Kostenkontrolle nach HRM2 für Schulen und Schulgemeinden im Kanton Zürich – Budget, Rechnungskontrolle, Kreditkontrolle und originalgetreuer Excel-Austausch mit der Schulverwaltung.

**Nichtziele:**

- keine Buchhaltung (Hauptbuch, Kreditoren, Zahlungen)
- keine Lohnbuchhaltung
- kein Ersatz für die Finanzsoftware der Gemeinde

## Datenschutz

- Zielgruppe: öffentliche Organe
- Anwendbares Recht: IDG (Kanton Zürich)
- Daten: Personendaten · Schutzbedarf: **intern**

Die Zuordnung ist eine Arbeitshilfe, keine Rechtsberatung; bei öffentlichen Organen die zuständige
Datenschutzstelle einbeziehen (z. B. Vorabkontrolle bzw. Datenschutz-Folgenabschätzung).

## Antworten

| Frage                                                                     | Antwort                                                                                                                                                                                                |
| ------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Wie heisst das Projekt (voller Name)?                                     | EduKSX-Finance                                                                                                                                                                                         |
| Was soll das Projekt leisten, und für wen? (ein bis zwei Sätze)           | Budgetierung und Kostenkontrolle nach HRM2 für Schulen und Schulgemeinden im Kanton Zürich – Budget, Rechnungskontrolle, Kreditkontrolle und originalgetreuer Excel-Austausch mit der Schulverwaltung. |
| Was gehört ausdrücklich nicht dazu (Nichtziele)?                          | keine Buchhaltung (Hauptbuch, Kreditoren, Zahlungen), keine Lohnbuchhaltung, kein Ersatz für die Finanzsoftware der Gemeinde                                                                           |
| Welcher Kurzname soll in den Release-Titeln stehen?                       | Finance                                                                                                                                                                                                |
| Ist es eine Web-Anwendung, eine Desktop-Anwendung oder beides?            | web                                                                                                                                                                                                    |
| Wer nutzt die Anwendung?                                                  | öffentliche Organe                                                                                                                                                                                     |
| Welche öffentlichen Organe?                                               | Kanton Zürich                                                                                                                                                                                          |
| Ist das Repository neu oder gibt es es schon?                             | neu                                                                                                                                                                                                    |
| Wer gibt Issues und Releases frei (Rolle genügt)?                         | Projektverantwortliche:r                                                                                                                                                                               |
| Arbeitest du allein oder im Team?                                         | allein                                                                                                                                                                                                 |
| Ist das Repository öffentlich oder privat?                                | öffentlich                                                                                                                                                                                             |
| Unter welcher Lizenz steht der Code?                                      | AGPL-3.0-or-later                                                                                                                                                                                      |
| Auf wen lautet die Lizenz?                                                | Markus Keller                                                                                                                                                                                          |
| Über welches Konto kann man das Projekt mit GitHub Sponsors unterstützen? | MarkusKeller8200                                                                                                                                                                                       |
| Und über welchen Namen bei Ko-fi?                                         | markussxch                                                                                                                                                                                             |
| In welchen Programmiersprachen wird entwickelt?                           | PHP, JavaScript / TypeScript                                                                                                                                                                           |
| Welcher Grundsatz gilt für Abhängigkeiten?                                | geprüfte Pakete                                                                                                                                                                                        |
| Wo läuft die Web-Anwendung?                                               | eigener Server / VPS (Docker)                                                                                                                                                                          |
| Wie kommt die Anwendung zu den Nutzer:innen?                              | Server, GitHub Pages                                                                                                                                                                                   |
| Welches Framework bzw. welche Grundlage?                                  | Laravel 13 + Inertia 3 + React 19 (TypeScript, @eduksx/ui, Tailwind 4), eduksx/core, SQLite oder PostgreSQL                                                                                            |
| Braucht es getrennte Umgebungen für Entwicklung, Test und Produktion?     | entwicklung, test, produktion                                                                                                                                                                          |
| Welche Daten verarbeitet die Anwendung?                                   | Personendaten                                                                                                                                                                                          |
| Welcher Schutzbedarf gilt für die Daten (Klassifizierung)?                | intern                                                                                                                                                                                                 |
| Welche Anmeldungen und Zugänge braucht es?                                | eigene Benutzerkonten                                                                                                                                                                                  |
| Welche Topics (Schlagwörter) kommen zu «About»? Mindestens drei.          | finance, budget, hrm2, education, schule, laravel, eduksx                                                                                                                                              |
| Welche Website steht bei «About»?                                         | automatisch                                                                                                                                                                                            |
| In welchen Sprachen wird die Oberfläche ausgeliefert?                     | de-CH                                                                                                                                                                                                  |
| Gibt es Plugins oder Module mit eigener Version?                          | nein                                                                                                                                                                                                   |
| Mit welchem Befehl laufen alle Prüfungen?                                 | composer ci:check                                                                                                                                                                                      |
| In welcher Datei steht die Versionsnummer?                                | VERSION                                                                                                                                                                                                |
| Mit welcher Version startet das Projekt?                                  | 0.1.0                                                                                                                                                                                                  |
| Mit welchen KI-Agenten wird gearbeitet?                                   | Claude                                                                                                                                                                                                 |
| Wie heisst der erste Meilenstein?                                         | 0.2.0                                                                                                                                                                                                  |
| Übergabe und Projektstand auch als Kopie im Claude-Projekt führen?        | nein                                                                                                                                                                                                   |
| Welche ersten Funktionen gehören in diesen Meilenstein?                   | –                                                                                                                                                                                                      |

## Grundgerüst

Vorschlag für Aufbau, Ordner und erste Dateien – wird vor dem Anlegen mit Projektverantwortliche:r
abgestimmt (Status je Punkt: BESCHLOSSEN, EMPFOHLEN, OFFEN, ZU PRÜFEN):

| Punkt        | Vorschlag                                                                                                                                  | Status |
| ------------ | ------------------------------------------------------------------------------------------------------------------------------------------ | ------ |
| Technik      | PHP, JavaScript / TypeScript · Laravel 13 + Inertia 3 + React 19 (TypeScript, @eduksx/ui, Tailwind 4), eduksx/core, SQLite oder PostgreSQL | OFFEN  |
| Ordner       | Quellcode, `tests/`, `docs/`                                                                                                               | OFFEN  |
| Prüfungen    | `composer ci:check` (Workflow «pruefungen»)                                                                                                | OFFEN  |
| Version      | `VERSION` mit 0.1.0                                                                                                                        | OFFEN  |
| Auslieferung | Server, GitHub Pages                                                                                                                       | OFFEN  |

## Erster Meilenstein: 0.2.0

- (noch keine)

Diese Punkte werden nach Bestätigung als Issues mit Testliste angelegt (vom Blueprint aus:
`python3 .github/blueprint/apply.py --ziel ../projekt --funktionen-anlegen`; bereits vorhandene Titel werden übersprungen).
