# Konzept: EduKSX-Finance

Stand: 01.12.2026 · Verantwortlich: Markus Keller · Status: **ENTWURF** – Entscheide F1–F7 zur Abnahme

## 1. Ziel

Die Fachstelle plant das Budget und kontrolliert Rechnungen in einer Anwendung statt in zwei grossen Excel-Dateien,
ohne die Zusammenarbeit mit der Schulverwaltung zu ändern: Diese erhält weiterhin dieselben Excel-Dateien.

**Nichtziele:** keine Buchhaltung (Hauptbuch, Kreditoren, Zahlungen), keine Lohnbuchhaltung, kein Ersatz für die
Finanzsoftware der Gemeinde. Keine Belegablage (Belege bleiben z. B. in SharePoint, verlinkt).

## 2. Begriffe

| Begriff | Bedeutung | Excel |
| --- | --- | --- |
| Kostenstelle | Organisationseinheit, z. B. 1130 Schule A | Blattname «1130 …» bzw. «1130.xxxx» |
| Sachkonto | Kontoart, z. B. 3104.00 Lehrmittel | «xx30.3104.00» |
| Konto (Rechnungskontrolle) | Kostenstelle × Sachkonto | ein Blatt «1130.3104» |
| Budgetposition | Zeile mit Menge × Kosten × Faktor und Anteilen | Zeile der «Hilfstabelle» |
| Vorlage | importierte Original-Arbeitsmappe | – |

## 3. Entscheide

| Nr. | Frage | Vorschlag | Status |
| --- | --- | --- | --- |
| F1 | Wie entsteht der Excel-Export? | Original als Vorlage speichern, nur Werte ersetzen (direkt im XML, ohne Zusatzpaket); keine Neuerzeugung | ENTWURF |
| F2 | Was tun, wenn Zeilen fehlen? | Zeilen nach der letzten Position einfügen, in allen Blättern gleicher Struktur; Summen und Bezüge nachführen, Formeln ausfüllen | ENTWURF |
| F3 | Werden Formelfehler der Vorlage korrigiert? | Nein, nur gemeldet (Plausibilitätsprüfung). Korrigieren in der Vorlage, dann neu importieren. Option «Formeln reparieren» ZU PRÜFEN | ENTWURF |
| F4 | Betriebsart | isoliert (eine Instanz je Schule); `organization_id` trotzdem in jeder Tabelle (B1, E3) | ENTWURF |
| F5 | Datenklasse | Modul «intern»: Freitexte können Namen enthalten (personenbezogen, Historie nur «geändert»); Lohnkosten nur in der Vorlage | ENTWURF |
| F6 | Aufteilen von Rechnungen | je Konto eine Rechnung mit gemeinsamer `split_group_id`; Rundungsrest ans erste Konto | ENTWURF |
| F8 | Wo liegen die Belege? | PDF in der privaten Ablage des Moduls, Link im Excel-Export auf das Modul (Anmeldung nötig); bestehende SharePoint-Links bleiben. Ablage zusätzlich in SharePoint ZU PRÜFEN | ENTWURF |
| F7 | API | vorerst lesend mit Sitzung; Schreiben und Tokens mit dem Anschluss an EduKSX-Ident | ENTWURF |

## 4. Umsetzung

- Lesen und Schreiben von Excel: `app/Workbook` (Zellen, Datumsformate, geteilte Formeln, Hyperlinks, Kommentare,
  Zeichnungen, Zeilen einfügen). Grenzen gegen manipulierte Dateien (Anzahl Teile, entpackte Grösse).
- Aufbau erkennen über Beschriftungen («Datum», «Budget», «Total Ausgaben», «Budget JJJJ», «Jahreskosten», Kontonummern).
- Unveränderte Werte werden nicht geschrieben – ein Export ohne Änderungen liefert identische Blätter.
- Excel rechnet beim Öffnen neu (`fullCalcOnLoad`), die Berechnungskette wird neu aufgebaut.

## 5. Offene Punkte (Issues)

- Belege zusätzlich in SharePoint ablegen (Microsoft Graph), damit die Schulverwaltung ohne Konto im Modul öffnen kann (F8)
- Neues Sachkonto in der Rechnungskontrolle (Blatt in der Vorlage kopieren)
- Option «Formeln reparieren» beim Export (F3)
- Anschluss an EduKSX-Ident (Anmeldung, Rollen), API-Tokens, schreibende API
- Eintrag im Modulregister (EduKSX-Architektur), Blueprint anwenden

## 6. Verlauf

- 01.12.2026: Belege als PDF ablegen und verlinken (F8).
- 01.12.2026: Konzept und erste Umsetzung (0.1.0) angelegt.
