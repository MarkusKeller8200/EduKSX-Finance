# Datenschutz – EduKSX-Finance

Arbeitsgrundlage für den Datenschutz in diesem Projekt (aus der Start-Checkliste des GitHub-Blueprints). Sie hält
fest, was zu klären ist – sie ist **keine Aussage, dass das Projekt datenschutzkonform ist**. Jeder Punkt startet mit
Status **OFFEN** und wird erst nach Klärung durch Projektverantwortliche:r auf **BESCHLOSSEN** gesetzt (mit Datum und
Quelle bzw. Entscheid).

| Grundlage         | Wert                |
| ----------------- | ------------------- |
| Daten             | Personendaten       |
| Schutzbedarf      | vertraulich         |
| Anwendbares Recht | IDG (Kanton Zürich) |

Werte ändern: `[datenschutz]` in `.github/blueprint.toml`.

> **DSFA bzw. Vorabkontrolle:** Wegen der Bearbeitung durch ein öffentliches Organ ist zu klären, ob eine Datenschutz-Folgenabschätzung bzw. Vorabkontrolle nötig ist – dazu gibt es das Issue «Datenschutz: DSFA bzw. Vorabkontrolle klären» ([#3](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/3)).
> Ein Entwurf der Unterlagen liegt vor (Stand 28.12.2026, ausserhalb des Repositorys); beurteilt hat ihn noch niemand. Status: **OFFEN**.

## 1. Datenfluss

**Status: OFFEN**

Umgesetzt (zur Prüfung):

- Excel-Datei der Fachstelle → Import → Datenbank und private Ablage der Instanz → Excel-Export an die Schulverwaltung.
- Betroffene, Zwecke und Tabellen: [DATENSCHUTZ-VERZEICHNIS.md](DATENSCHUTZ-VERZEICHNIS.md). Die Original-Arbeitsmappe kann
  ein Blatt mit Lohnkosten enthalten; vor dem Import entfernen, wenn es nicht gebraucht wird.

Zu klären:

- Welche Personendaten werden erhoben, von wem, zu welchem Zweck?
- Wo werden sie gespeichert (Server, Region, Anbieter) und wohin fliessen sie (Schnittstellen, Exporte, E-Mail)?
- Skizze oder Tabelle: Quelle → Verarbeitung → Ablage → Empfänger.

## 2. Aufbewahrung und Löschung

**Status: OFFEN**

Umgesetzt (zur Prüfung):

- Fristen als Vorschlag im Verzeichnis, in eckigen Klammern. Fachdaten löscht das Modul noch nicht automatisch.

Zu klären:

- Aufbewahrungsfrist je Datenart (gesetzliche Grundlage bzw. Archivpflicht).
- Wer löscht wann und wie (automatisch, von Hand)? Wie werden Löschungen nachgewiesen?
- Umgang mit Daten ausgetretener Personen und mit Testdaten.

## 3. Zugriffskonzept

**Status: OFFEN**

Umgesetzt (zur Prüfung):

- Rollen: [ROLLEN-RECHTE.md](ROLLEN-RECHTE.md). Administration nur mit zweitem Faktor, heikle Änderungen mit frischer
  Bestätigung. Änderungen stehen in der Historie, bei Freitexten ohne Inhalt; Anmeldungen im Sicherheitsprotokoll.

Zu klären:

- Rollen und Rechte: wer sieht und ändert welche Daten?
- Anmeldung, Mehrfaktor, Protokollierung der Zugriffe.
- Administratorzugänge und Notfallzugriff.

## 4. Drittanbieter und KI-Dienste

**Status: OFFEN**

Umgesetzt (zur Prüfung):

- Das Modul sendet keine Daten an externe Dienste und nutzt keine KI-Dienste.
- Geplant: Kopie der Belege in SharePoint ([#12](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/12)). Vorher zu klären: Vertrag, Datenstandort, Rechte der App, Löschung.

Zu klären:

- Welche externen Dienste (Hosting, E-Mail, Analyse, Bibliotheken mit Netzwerkzugriff) erhalten Daten?
- KI-Dienste: Werden Personendaten an KI-Dienste übermittelt? Wenn ja, mit welcher Rechtsgrundlage und welchem Vertrag
  (Auftragsbearbeitung, Datenstandort, keine Nutzung zum Training)?
- Verträge und Auftragsbearbeitungen sind festgehalten (Ablageort).

## 5. Backups und Wiederherstellung

**Status: OFFEN**

Umgesetzt (zur Prüfung):

- Lokaler Container: vor jedem Start eine Kopie der Datenbank im selben Volume, unverschlüsselt, ohne Belege. Das ersetzt
  keine externe Sicherung.

Zu klären:

- Was wird wie oft gesichert, wo liegen die Sicherungen, wie lange werden sie aufbewahrt?
- Sind Sicherungen verschlüsselt? Wann wurde die Wiederherstellung zuletzt getestet?

## 6. Rechte der betroffenen Personen

**Status: OFFEN**

- Auskunft, Berichtigung, Löschung: Ablauf und zuständige Stelle.
- Information der betroffenen Personen (Datenschutzerklärung bzw. Hinweis in der Anwendung).

## Entscheide

| Datum | Punkt | Entscheid | Quelle |
| ----- | ----- | --------- | ------ |
|       |       |           |        |
