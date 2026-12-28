# EduKSX-Finance – Projektstand

> Stand 28.12.2026: Version 0.2.0 mit Budget und Kostenkontrolle nach HRM2. Die Entscheide F1–F34 im
> [Konzept](KONZEPT.md) sind abgenommen. Als Nächstes (0.3.0): Test mit den eigenen Dateien auf dem lokalen Docker.

## Umgesetzt

| Bereich | Status | Konzept |
| --- | --- | --- |
| Excel importieren und originalgetreu exportieren | Im Test | F1–F3 |
| Budget: Positionen, Anteile, Begründungen, Beschluss | Im Test | F10 |
| Rechnungen, Aufteilen, Belege als PDF | Im Test | F6, F8 |
| Kreditkontrolle, Nachtragskredite, Überschreitung | Im Test | F11, F12 |
| Verpflichtungskredite mit Zusatzkrediten und Abrechnung | Im Test | F13 |
| Auswertung nach Sachgruppen, Funktionen, Kostenstellen; Excel | Im Test | F9, F14 |
| Budget und Jahresrechnung der Schulgemeinde: PDF einlesen, bearbeiten, ausgeben | 🟢 Erledigt | F19–F23 |
| Tabellen und Excel-Ausgabe nach den Formularsätzen des Gemeindeamts | 🟢 Erledigt | F27–F30 |
| Dashboard mit Grafiken auf der Übersicht | 🟢 Erledigt | F24–F26 |
| Konto anlegen, Formeln beim Export reparieren | 🟢 Erledigt | F31, F32 |
| Grafiken zu Budget und Jahresrechnung der Schulgemeinde | Im Test | F33 |
| Kontierungshilfe ICT, Aktivierungsgrenze | Im Test | F15, F17 |
| Rollen, zweiter Faktor, Administration, Sicherheitsprotokoll | Im Test | F16 |
| Einmalpasswort für neue Konten, Datei für die erste Anmeldung | Im Test | F16 |
| Lesende API mit OpenAPI-Beschreibung | Im Test | F7 |
| Docker und Skript für den eigenen Rechner | Im Test | – |

## Offen

Siehe [Konzept, offene Punkte](KONZEPT.md#5-offene-punkte).

## Technik

- Laravel 13, PHP 8.5, Inertia und React mit `@eduksx/ui` 0.18, Grundlagen aus `eduksx/core`. SQLite oder PostgreSQL 18
  (Schema `finance`).
- `app/Workbook`: Excel lesen und schreiben. `app/Finance`: Budget, Rechnungen, Kredite, Auswertung, Kontenrahmen.
  `app/Statements`: Budget und Jahresrechnung der Schulgemeinde aus dem PDF. `app/Access`: Rollen und zweiter Faktor. `app/Data`: Datenklassen und Zwecke.
- Seiten in `resources/js/pages`, Hilfe- und Rechtstexte in `resources/content`.
- [Datenmodell](DATENMODELL.md), [Rollen und Rechte](ROLLEN-RECHTE.md), [Verzeichnis der Bearbeitungen](DATENSCHUTZ-VERZEICHNIS.md), [Nachweis ISMS](NACHWEIS-ISMS.md).
- Prüfen: `composer ci:check`. In der CI zusätzlich PostgreSQL und der Bau des Docker-Images mit Startprüfung.
