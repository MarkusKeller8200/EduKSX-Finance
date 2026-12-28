# Konzept: EduKSX-Finance

Stand: 28.12.2026 · Status: **BESCHLOSSEN** – Entscheide F1–F34 am 28.12.2026 durch Projektverantwortliche:r abgenommen;
F9–F18 mit dem Vorbehalt, dass die Finanzverwaltung Gliederung und Begriffe vor dem Echtbetrieb prüft

## 1. Ziel

Die Fachstelle plant das Budget und kontrolliert die laufenden Kosten nach HRM2 in einer Anwendung statt in zwei
grossen Excel-Dateien, ohne die Zusammenarbeit mit der Schulverwaltung zu ändern: Diese erhält weiterhin dieselben
Excel-Dateien.

Dazu liest das Modul Budget und Jahresrechnung der ganzen Schulgemeinde aus dem PDF ein, lässt die Zahlen bearbeiten
und gibt das Dokument wieder als PDF aus.

**Nichtziele:** keine Buchhaltung (Hauptbuch, Kreditoren, Zahlungen), keine Lohnbuchhaltung, kein Ersatz für die
Finanzsoftware der Gemeinde. Das Archiv der Buchungsbelege führt die Gemeinde; das Modul behält eine Kopie als PDF (F8).

## 2. Begriffe

| Begriff | Bedeutung | Excel |
| --- | --- | --- |
| Kostenstelle | Organisationseinheit, z. B. 1130 Schule A | Blattname «1130 …» bzw. «1130.xxxx» |
| Sachkonto | Kontoart, z. B. 3104.00 Lehrmittel | «xx30.3104.00» |
| Konto (Rechnungskontrolle) | Kostenstelle × Sachkonto | ein Blatt «1130.3104» |
| Budgetposition | Zeile mit Menge × Kosten × Faktor und Anteilen | Zeile der «Hilfstabelle» |
| Funktion | Aufgabenbereich nach HRM2, vierstellig, z. B. 2120 Primarstufe | – |
| Sachgruppe | erste zwei Stellen des Sachkontos, z. B. 31 Sach- und übriger Betriebsaufwand | – |
| Kredit | Budgetkredit und Nachtragskredite eines Kontos | «Budget» |
| Offene Verpflichtung | bestellt oder zugesagt, noch keine Rechnung | «geplante Kosten» ohne «effektive Kosten» |
| Verpflichtungskredit | Kredit für ein Vorhaben über mehrere Jahre | – |
| Vorlage | importierte Original-Arbeitsmappe | – |
| Abschluss | Budget oder Jahresrechnung der ganzen Schulgemeinde, eingelesen aus dem PDF | – |
| Institution | Gliederung der Schulgemeinde nach Organisation, vierstellig | – |
| Dimension | Unterteilung einer Institution, z. B. Hausdienst je Schulhaus | – |

## 3. Entscheide

| Nr. | Frage | Entscheid | Status |
| --- | --- | --- | --- |
| F1 | Wie entsteht der Excel-Export? | Original als Vorlage speichern, nur Werte ersetzen (direkt im XML, ohne Zusatzpaket); keine Neuerzeugung | BESCHLOSSEN 28.12.2026 |
| F2 | Was tun, wenn Zeilen fehlen? | Zeilen nach der letzten Position einfügen, in allen Blättern gleicher Struktur; Summen und Bezüge nachführen, Formeln ausfüllen | BESCHLOSSEN 28.12.2026 |
| F3 | Werden Formelfehler der Vorlage korrigiert? | Heute nur gemeldet (Plausibilitätsprüfung): korrigieren in der Vorlage, dann neu importieren. Das Modul rechnet mit den erfassten Rechnungen; seine Zahlen können darum von der Excel-Übersicht abweichen. Der Export soll die Formeln künftig immer reparieren ([#37](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/37), noch nicht umgesetzt); bis dahin auf Wunsch (F32) | BESCHLOSSEN 28.12.2026 |
| F4 | Betriebsart | isoliert (eine Instanz je Schule); `organization_id` trotzdem in jeder Tabelle (B1, E3) | BESCHLOSSEN 28.12.2026 |
| F5 | Datenklasse | Modul «vertraulich», weil es Zugangsdaten speichert (höchste Stufe der Felder); Fachdaten «intern»: Freitexte können Namen enthalten (personenbezogen, Historie nur «geändert»); Lohnkosten nur in der Vorlage | BESCHLOSSEN 28.12.2026 |
| F6 | Aufteilen von Rechnungen | je Konto eine Rechnung mit gemeinsamer `split_group_id`; Rundungsrest ans erste Konto | BESCHLOSSEN 28.12.2026 |
| F8 | Wo liegen die Belege? | PDF in der privaten Ablage des Moduls, Link im Excel-Export auf das Modul (Anmeldung nötig); bestehende SharePoint-Links bleiben. Künftig zusätzlich in SharePoint ([#12](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/12)), erst nach Datenschutzprüfung und Freigabe der App. ZU PRÜFEN: massgebende Fassung und Löschung der Kopie | BESCHLOSSEN 28.12.2026 |
| F7 | API | vorerst lesend mit Sitzung; Schreiben und Tokens mit dem Anschluss an EduKSX-Ident | BESCHLOSSEN 28.12.2026 |

### HRM2 (Gemeindegesetz Kanton Zürich)

| Nr. | Frage | Entscheid | Grundlage | Status |
| --- | --- | --- | --- | --- |
| F9 | Wie wird gegliedert? | Funktion (je Kostenstelle, 4 Stellen) und Sachkonto (4 Stellen und Detail); Auswertung nach Sachgruppen, Funktionen oder Kostenstellen | Kontenrahmen HRM2, Handbuch Kap. 03 | BESCHLOSSEN 28.12.2026, mit Vorbehalt |
| F10 | Wann gilt ein Budget? | Entwurf, eingereicht, beschlossen (Datum, Organ, Nummer). Danach sind die Budgetkredite gesperrt | §§ 97–102, 113 | BESCHLOSSEN 28.12.2026, mit Vorbehalt |
| F11 | Was tun, wenn ein Budgetkredit nicht reicht? | Nachtragskredit mit Beschluss; eine Überschreitung wird angezeigt und begründet, aber nicht technisch verhindert | §§ 115, 116 | BESCHLOSSEN 28.12.2026, mit Vorbehalt |
| F12 | Was ist «verfügbar»? | Budget und Nachträge abzüglich Rechnungen und offener Verpflichtungen; Warnung ab 90 % (einstellbar) | Kreditkontrolle, § 112 | BESCHLOSSEN 28.12.2026, mit Vorbehalt |
| F13 | Vorhaben über mehrere Jahre | Verpflichtungskredit (Objekt- oder Rahmenkredit, neu oder gebunden) mit Zusatzkrediten, Verlauf und Abrechnung; netto nur mit zugesicherten Beiträgen | §§ 103–112 | BESCHLOSSEN 28.12.2026, mit Vorbehalt |
| F14 | Ertrag | brutto, nie mit Aufwand verrechnet; Ertragskonten zählen nicht zu den Ausgaben | Bruttoprinzip | BESCHLOSSEN 28.12.2026, mit Vorbehalt |
| F15 | Investition oder Aufwand? | Hinweis ab der Aktivierungsgrenze der Gemeinde (einstellbar, ab Werk aus); entscheiden muss die Gemeinde | Handbuch Kap. 05 und 07 | BESCHLOSSEN 28.12.2026, mit Vorbehalt |
| F16 | Wer darf was? | Lesen; Bearbeiten (Rechnungen, Entwurf); Verwalten (Beschlüsse, Import, Administration, nur mit zweitem Faktor) | KONZEPT-ROLLEN | BESCHLOSSEN 28.12.2026, mit Vorbehalt |
| F17 | Kontierung ICT | Hilfeseite nach dem Merkblatt des Kantons, ohne automatische Kontierung | Merkblatt ICT-Kosten vom 1.9.2026 | BESCHLOSSEN 28.12.2026, mit Vorbehalt |
| F18 | Dürfen die Daten weiterverwendet werden? | Nein: Finanzdaten der Schule, keine Datenlizenz; Hinweis in Fusszeile und «Rechtliches» | KONZEPT-MODULVORLAGE W10 | BESCHLOSSEN 28.12.2026, mit Vorbehalt |

### Budget und Jahresrechnung der Schulgemeinde

| Nr. | Frage | Entscheid | Status |
| --- | --- | --- | --- |
| F19 | Woher kommen die Zahlen? | Aus dem PDF nach dem Formularsatz «Schulgemeinde» des Gemeindeamts Kanton Zürich. Erkannt wird über Überschriften und Spalten, nicht über Seitenzahlen. Jedes gedruckte Total wird mit der Summe der Einzelbeträge verglichen, Abweichungen werden gemeldet | BESCHLOSSEN 28.12.2026 |
| F20 | Verhältnis zum Budget der Fachstelle | Eigener Bereich «Schulgemeinde», ohne Verbindung zu Budget und Kostenkontrolle der Fachstelle | BESCHLOSSEN 28.12.2026 |
| F21 | Was wird gespeichert? | Nur Einzelbeträge mit Institution, Funktion, Dimension, Konto und Vorhaben. Totale, Ergebnis, Abschlusskonten, gestufter Erfolgsausweis und Finanzierung sind immer gerechnet. Die Funktion je Institution ist aus den Beträgen abgeleitet | BESCHLOSSEN 28.12.2026 |
| F22 | Wie wird bearbeitet? | Je Zeile drei Beträge und die Begründung; Zeilen hinzufügen und löschen. Eine geänderte Dimension zieht ihre Institution nach. Bilanz und Erfolgsrechnung werden nicht automatisch abgeglichen, ein Unterschied wird angezeigt | BESCHLOSSEN 28.12.2026 |
| F23 | Was enthält das neue PDF? | Entweder nur die Tabellen oder das ganze Dokument, in dem die Tabellen ersetzt sind und Bericht, Anträge und die übrigen Seiten des Anhangs unverändert bleiben. Nach einer Änderung steht «Entwurf» auf den Tabellen, und ein Hinweisblatt nennt die unveränderten Seiten: Beschlüsse und Unterschriften gelten nur für die ursprünglichen Zahlen | BESCHLOSSEN 28.12.2026 |
| F27 | Welche Tabellen kommen aus dem Formularsatz dazu? | Steuerertrag, Haushaltsgleichgewicht, Abschreibungen und Finanzkennzahlen; in der Jahresrechnung Geldflussrechnung und Eigenkapitalnachweis. Gerechnet nach den Formeln der Vorlagen und beim Einlesen mit den gedruckten Werten verglichen. Der übrige Anhang, die Kennzahlen aus dem Finanzplan über zehn Jahre und die Finanzierung nach Eigenwirtschaftsbetrieben bleiben Seiten des Originals | BESCHLOSSEN 28.12.2026 |
| F28 | Woher kommen Werte, die in keiner Einzelzeile stehen? | Einwohnerzahl, Steuerfuss, Steuerkraft, Finanzvermögen, Fremdkapital und das Vorjahr der Geldflussrechnung sind «Angaben»: aus dem PDF gelesen, von Hand änderbar | BESCHLOSSEN 28.12.2026 |
| F29 | Konto der Aufwertungen im Verwaltungsvermögen | 4391 nach der Vorlage; 4490 zählt weiterhin mit, weil ältere Dokumente es verwenden | BESCHLOSSEN 28.12.2026 |
| F30 | Wie entsteht die Excel-Datei der Schulgemeinde? | Neu erzeugt, mit Blattnamen, Reihenfolge und Zeilen der Vorlagen und mit Summenformeln in den Übersichten. Die Vorlage des Kantons liegt nicht im Repository und wird nicht ausgefüllt; ihre Formatierung, Titel- und Antragsblätter und der übrige Anhang fehlen. Die institutionelle Gliederung kennt die Vorlage nicht, sie steht in zusätzlichen Blättern | BESCHLOSSEN 28.12.2026 |

### Dashboard

| Nr. | Frage | Entscheid | Status |
| --- | --- | --- | --- |
| F24 | Wo stehen die Grafiken? | Auf der Übersicht, also der Startseite, statt auf einer eigenen Seite. Gezeigt werden Verlauf durch das Jahr, Kostenstellen, Sachgruppen, Jahresvergleich und laufende Verpflichtungskredite der Fachstelle; das Jahr ist wählbar. Grafiken zur Schulgemeinde stehen bei ihrem Abschluss (F33) | BESCHLOSSEN 28.12.2026 |
| F25 | Welche Zahlen zeigen sie? | Dieselben wie die Kostenkontrolle: Kredit mit Nachträgen; «belegt» sind Ausgaben und offene Verpflichtungen; Ertrag zählt nicht mit (F14). Der Verlauf folgt dem Rechnungsdatum. Daten ausserhalb des Jahres zählen zum ersten bzw. letzten Monat, Beträge ohne Datum werden daneben genannt | BESCHLOSSEN 28.12.2026 |
| F26 | Womit werden sie gezeichnet? | Mit den Bausteinen von EduKSX-UI, ohne zusätzliches Paket; jede Grafik auch als Tabelle. Ein Balken mit Kredit und Belegung bleibt aus dem Baustein für Balken zusammengesetzt | BESCHLOSSEN 28.12.2026 |
| F31 | Wie entsteht ein neues Sachkonto in der Rechnungskontrolle? | «Konto anlegen» mit Kostenstelle, Sachkonto und Bezeichnung, Rolle «Verwalten». Ist das Budget beschlossen, bleibt der Kredit null; Geld kommt dann über einen Nachtragskredit (F10, F11). Der Export kopiert ein bestehendes Blatt der Vorlage, leert es und ergänzt eine Zeile in der Übersicht samt Totalen. Zeichnungen und Kommentare des kopierten Blatts kommen nicht mit. Löschen geht nur ohne Rechnungen und Nachtragskredite und nur für selbst angelegte Konten | BESCHLOSSEN 28.12.2026 |
| F32 | Was macht «Formeln reparieren»? | Heute nur auf Wahl, künftig bei jedem Export ([#37](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/37)), immer mit Liste jeder Zelle vorher und nachher. Ersetzt feste Werte und falsche Bereiche in den Kontoblättern und Bezüge der Übersicht; sonst bleibt der Export originalgetreu, die Vorlage ist immer unverändert. Zeilen der Übersicht ohne Kontoblatt, etwa Abschreibungen, bleiben stehen, darum kann das Gesamttotal dort von der Anwendung abweichen | BESCHLOSSEN 28.12.2026 |
| F33 | Welche Grafiken gibt es zur Schulgemeinde? | Beim Abschluss als Ansicht «Grafiken»: Aufwand und Ertrag nach Sachgruppen, Nettoaufwand nach Aufgaben ohne Finanzen und Steuern, Aufwand, Ertrag und Nettoinvestitionen der drei Spalten. Interne Verrechnungen (39, 49) fehlen in den Sachgruppen. Die Startseite bleibt bei der Fachstelle, weil die Zahlen eine andere Grösse und einen anderen Zweck haben | BESCHLOSSEN 28.12.2026 |
| F34 | Nach welcher Version des DB-Standards arbeitet das Modul? | 1.4, weil die Prüfungen von EduKSX-Core für Pflichtspalten und deutsche Beschreibungen bestehen. Version 1.5 folgt separat ([#38](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/38)) | BESCHLOSSEN 28.12.2026 |

Quellen: Gemeindegesetz Kanton Zürich, Handbuch über den Finanzhaushalt der Zürcher Gemeinden (Stand 2026), Merkblätter
«ICT-Kosten» (1.9.2026) und «Bildung» (23.1.2025) auf zh.ch. Vor dem Echtbetrieb prüft die Finanzverwaltung der Gemeinde
Gliederung und Begriffe.

## 4. Umsetzung

- Lesen und Schreiben von Excel: `app/Workbook` (Zellen, Datumsformate, geteilte Formeln, Hyperlinks, Kommentare,
  Zeichnungen, Zeilen einfügen). Grenzen gegen manipulierte Dateien (Anzahl Teile, entpackte Grösse).
- Aufbau erkennen über Beschriftungen («Datum», «Budget», «Total Ausgaben», «Budget JJJJ», «Jahreskosten», Kontonummern).
- Unveränderte Werte werden nicht geschrieben – ein Export ohne Änderungen liefert identische Blätter.
- Excel rechnet beim Öffnen neu (`fullCalcOnLoad`), die Berechnungskette wird neu aufgebaut.
- Budget und Jahresrechnung der Schulgemeinde: `app/Statements`. `StatementPdfReader` liest die Tabellen (Text und Position
  über `pdftotext`), `StatementAssembler` ordnet Funktionen und Vorhaben zu, `StatementReport` rechnet alle Ansichten für
  Oberfläche, PDF und Kontrolle, `StatementPdf` schreibt das PDF und setzt es mit `qpdf` ins Original ein.
- Die eigene Ausgabe lässt sich wieder einlesen und ergibt dieselben Zahlen (`StatementTest`).

## 5. Offene Punkte

| Punkt | Issue | Status |
| --- | --- | --- |
| Entscheide F1–F34 abnehmen | [#10](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/10) | Im Test |
| Import, Export und Belege mit den eigenen Dateien prüfen | [#11](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/11) | Offen |
| Gliederung und Begriffe mit der Finanzverwaltung der Gemeinde prüfen; Prüfliste liegt vor | [#17](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/17) | In Arbeit |
| Belege zusätzlich in SharePoint ablegen, damit die Schulverwaltung sie ohne Konto öffnen kann (F8) | [#12](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/12) | Offen |
| Neues Sachkonto in der Rechnungskontrolle anlegen (F31) | [#13](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/13) | 🟢 Erledigt |
| Option «Formeln reparieren» beim Export (F32) | [#14](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/14) | 🟢 Erledigt |
| Anschluss an EduKSX-Ident, API-Tokens, schreibende API (F7) | [#15](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/15) | Offen |
| Eintrag im Modulregister ([Vorschlag](REGISTER-EINTRAG.md)), eingereicht als [EduKSX-Architektur #478](https://github.com/MarkusKeller8200/EduKSX-Architektur/issues/478) | [#18](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/18) | Im Test |
| Betrieb auf einem Server (fertiges Image, HTTPS, externe Sicherung); heute nur lokal | [#16](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/16) | Offen |
| Excel-Dateien und Belege vom Einchecken ausschliessen | [#19](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/19) | 🟢 Erledigt |
| Budget und Jahresrechnung der Schulgemeinde aus dem PDF (F19–F23) | [#23](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/23) | 🟢 Erledigt |
| Dashboard mit Grafiken auf der Übersicht (F24–F26) | [#27](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/27) | 🟢 Erledigt |
| Tabellen und Excel-Ausgabe nach den Formularsätzen des Gemeindeamts (F27–F30) | [#24](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/24) | 🟢 Erledigt |
| Startskript bricht nach einem Squash-Merge ab | [#26](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/26) | 🟢 Erledigt |
| DSFA bzw. Vorabkontrolle klären; Entwurf der Unterlagen liegt vor | [#3](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/3) | In Arbeit |
| ISMS-Nachweis, OpenAPI-Prüfung und Core-Prüfungen aus der Modulvorlage | [#21](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/21) | Im Test |
| Sitemap aus EduKSX-UI und Signet in der Seitenleiste | [#21](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/21) | Im Test |
| `docker/lokal.sh` an den Vertrag des Blueprints anpassen | [#31](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/31) | Im Test |
| Eigene Diagramm-Umgehungen mit EduKSX-UI 0.18 zurückbauen | [#32](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/32) | Im Test |
| Schrift Inter mit der Anwendung ausliefern | [#33](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/33) | Im Test |
| Formeln beim Excel-Export immer reparieren (F3, F32) | [#37](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/37) | Offen |
| DB-Standard 1.5 übernehmen (F34) | [#38](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/38) | Offen |

## 6. Verlauf

- 28.12.2026: Entscheide F1–F34 abgenommen. Geändert: Formeln immer reparieren (F3, F32), Belege zusätzlich in SharePoint (F8).
- 28.12.2026: Version 0.2.0. Offene Punkte auf 0.3.0 verschoben.
- 28.12.2026: Blueprint 0.17.0 und EduKSX-UI 0.18.0 übernommen.
- 24.12.2026: Konto anlegen, Formeln reparieren, Grafiken zur Schulgemeinde, DB-Standard 1.4 (F31–F34).
- 24.12.2026: Tabellen und Excel-Ausgabe nach den Formularsätzen des Gemeindeamts (F27–F30).
- 24.12.2026: Dashboard mit Grafiken auf der Übersicht (F24–F26).
- 24.12.2026: Budget und Jahresrechnung der Schulgemeinde einlesen, bearbeiten und ausgeben (F19–F23).
- 24.12.2026: Datenlizenz (F18), Einstufung «vertraulich» (F5), Einmalpasswort bei der ersten Anmeldung.
- 24.12.2026: Offene Punkte als Issues erfasst, Abweichung zur Excel-Übersicht bei F3 festgehalten.
- 24.12.2026: Budgetierung und Kostenkontrolle nach HRM2 (F9–F17), Blueprint angewendet, Docker.
- 01.12.2026: Belege als PDF ablegen und verlinken (F8).
- 01.12.2026: Konzept und erste Umsetzung (0.1.0) angelegt.
