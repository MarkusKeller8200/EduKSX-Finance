EduKSX-Finance plant das Budget einer Schule und kontrolliert die laufenden Kosten nach HRM2, dem Rechnungslegungsmodell der Zürcher Gemeinden. Die Buchhaltung führt weiterhin die Gemeinde.

## So läuft ein Jahr ab

1. **Budget importieren und planen:** Die Budgeteingabe aus Excel importieren, Positionen anpassen, grössere Abweichungen zum Vorjahr begründen.
2. **Einreichen:** Die Beträge sind danach gesperrt.
3. **Beschluss erfassen:** Datum, Organ und Beschlussnummer festhalten. Die Budgetkredite stehen danach in der Kostenkontrolle.
4. **Rechnungen erfassen:** Bestellungen als geplante Kosten, Rechnungen als effektive Kosten, mit dem Beleg als PDF.
5. **Kontrollieren:** Konten mit wenig Spielraum stehen auf der Übersicht. Reicht ein Kredit nicht, braucht es einen Nachtragskredit.
6. **Auswerten:** Nach Sachgruppen, Funktionen oder Kostenstellen, mit Vorjahr und als Excel-Datei.

## Übersicht

![Übersicht mit Kredit, Ausgaben und Verlauf durch das Jahr](/hilfebilder/uebersicht.png)

**Verfügbar** ist der Kredit abzüglich der Ausgaben und der offenen Verpflichtungen. Eine offene Verpflichtung ist ein Eintrag mit geplanten, aber ohne effektive Kosten.

Die Grafiken zeigen den Stand des gewählten Jahres. **Belegt** sind die Ausgaben und die offenen Verpflichtungen zusammen.

- **Verlauf:** Ausgaben nach Rechnungsdatum, von Monat zu Monat aufsummiert, mit Vorjahr und Kredit. Rechnungen ohne Datum fehlen im Verlauf; ihr Betrag steht darüber.
- **Kostenstellen und Sachgruppen:** Belegter Betrag und Kredit.
- **Jahresvergleich:** Höchstens fünf Jahre und das Budget des kommenden Jahres.
- **Verpflichtungskredite:** Laufende Vorhaben über alle Jahre.

Mit «Als Tabelle» erscheinen die Werte jeder Grafik als Tabelle.

| Stand             | Bedeutung                                                        |
| ----------------- | ---------------------------------------------------------------- |
| Im Rahmen         | Es ist genug Kredit vorhanden.                                   |
| Bald ausgeschöpft | Die Warnschwelle ist erreicht, ohne andere Einstellung bei 90 %. |
| Überschritten     | Ausgaben und offene Verpflichtungen sind höher als der Kredit.   |
| Ohne Kredit       | Es gibt Ausgaben, aber weder Budget noch Nachtragskredit.        |
| Einnahmen         | Ertragskonto. Mehr als budgetiert ist hier keine Überschreitung. |

## Budget

![Budget nach Sachgruppen mit Vorjahresvergleich](/hilfebilder/budget.png)

Ein Budget ist zuerst ein Entwurf, dann eingereicht und zuletzt beschlossen. Nur im Entwurf lassen sich Beträge ändern. Einen Beschluss erfassen Personen mit der Rolle «Verwalten».

Budgetkredite gelten für ein Jahr und verfallen Ende Dezember.

## Kostenkontrolle und Rechnungen

![Konto mit Rechnungen und Nachtragskrediten](/hilfebilder/konto.png)

- **Rechnung aufteilen:** Beim Erfassen lässt sich eine Rechnung nach Anteilen auf mehrere Kostenstellen verteilen.
- **Beleg:** Das PDF wird in der Anwendung abgelegt und im Excel-Export verlinkt. Öffnen kann es nur, wer angemeldet ist.
- **Nachtragskredit:** Erhöht den Kredit eines Kontos. Er wird beschlossen, bevor die Ausgabe erfolgt.
- **Kreditüberschreitung:** Lässt sich der Nachtragskredit nicht abwarten, etwa bei gebundenen Ausgaben, gehört eine Begründung dazu.
- **Konto anlegen:** Fehlt ein Sachkonto, legt es eine Person mit der Rolle «Verwalten» an. Ist das Budget beschlossen, startet das Konto ohne Kredit und braucht einen Nachtragskredit.

## Verpflichtungskredite

![Verpflichtungskredit mit Verlauf nach Jahren](/hilfebilder/verpflichtungskredit.png)

Für Vorhaben über mehrere Jahre. Rechnungen aus allen Jahren lassen sich zuordnen. Der Kredit gilt brutto: Beiträge Dritter erhöhen ihn nicht. Reicht er nicht, braucht es einen Zusatzkredit. Am Schluss wird der Kredit abgerechnet und die Abrechnung abgenommen.

## Auswertung

![Auswertung nach Sachgruppen](/hilfebilder/auswertung.png)

Aufwand und Ertrag stehen getrennt und werden nicht verrechnet. Für die Gliederung nach Funktionen braucht jede Kostenstelle eine Funktion; erfasst wird sie in der Administration.

## Excel-Export

Der Export baut auf der importierten Originaldatei auf. Formate und übrige Blätter bleiben unverändert, ersetzt werden die Werte und fehlerhafte Formeln. Nachtragskredite, Verpflichtungskredite und Begründungen stehen nicht in dieser Datei, weil sie dort keinen Platz haben. Sie erscheinen in der Auswertung.

Für ein selbst angelegtes Konto ergänzt der Export ein Blatt im Aufbau der bestehenden Konten und eine Zeile in der Übersicht.

**Reparierte Formeln:** Enthält die Originaldatei feste Werte oder unvollständige Summen, korrigiert der Export sie automatisch. So zeigt die Übersicht für jedes Konto dieselben Zahlen wie die Anwendung. Welche Zellen betroffen sind, steht in der Kostenkontrolle beim Abschnitt «Excel-Vorlage» unter «Reparierte Formeln ansehen». Die gespeicherte Originaldatei ändert sich nicht.

## Budget und Jahresrechnung der Schulgemeinde

![Jahresrechnung der Schulgemeinde mit Kennzahlen und Tabelle](/hilfebilder/schulgemeinde.png)

Unter «Importieren» lassen sich Budget und Jahresrechnung der ganzen Schulgemeinde als PDF einlesen, sofern sie dem Formularsatz des Gemeindeamts Kanton Zürich entsprechen. Die Anwendung vergleicht jedes gedruckte Total mit den Einzelbeträgen und meldet Abweichungen.

- **Grafiken:** Die Ansicht «Grafiken» zeigt Aufwand und Ertrag nach Sachgruppen, den Nettoaufwand nach Aufgaben und den Vergleich der Jahre.
- **Bearbeiten:** Der Stift neben einer Zeile öffnet Beträge und Begründung. Totale, Ergebnis und Finanzierung rechnen nach.
- **Angaben:** Einwohnerzahl, Steuerfuss und ähnliche Werte stehen in keiner Einzelzeile. Der Stift in den Finanzkennzahlen und den übrigen gerechneten Tabellen ändert sie.
- **Dimensionen:** Ändert sich der Betrag einer Dimension, ändert sich die Institution um dieselbe Differenz.
- **Tabellen als PDF:** Alle Tabellen mit Inhaltsverzeichnis, ohne Bericht und Anträge.
- **Excel:** Ein Blatt je Tabelle, benannt wie im Formularsatz des Gemeindeamts. Die Übersichten enthalten Summenformeln.
- **Ganzes Dokument als PDF:** Die Tabellen sind ersetzt, alle übrigen Seiten bleiben wie im Original.

Wer ein Dokument vor dieser Erweiterung eingelesen hat, liest es einmal neu ein, damit Kennzahlen und Geldflussrechnung vollständig sind. Eigene Bearbeitungen gehen dabei verloren.

Nach einer Änderung sind die Tabellen als Entwurf bezeichnet. Bericht, Anträge, Beschlüsse und Unterschriften beziehen sich weiterhin auf die ursprünglichen Zahlen.

## Erste Anmeldung

Neue Konten erhalten ein Einmalpasswort. Bei der ersten Anmeldung wird es durch ein eigenes Passwort ersetzt, danach sind alle Seiten offen.

## Rollen

| Rolle      | Darf                                                                                                |
| ---------- | --------------------------------------------------------------------------------------------------- |
| Lesen      | alles ansehen und exportieren                                                                       |
| Bearbeiten | zusätzlich Rechnungen erfassen, Budgetentwurf und Abschlüsse der Schulgemeinde bearbeiten           |
| Verwalten  | zusätzlich Beschlüsse und Kredite erfassen, Dateien importieren, Konten und Einstellungen verwalten |

Die Administration verlangt einen zweiten Faktor. Einrichten lässt er sich unter «Mein Konto».

## Quellen

Grundlage sind das Gemeindegesetz des Kantons Zürich und das [Handbuch über den Finanzhaushalt der Zürcher Gemeinden](https://www.zh.ch/de/steuern-finanzen/gemeindefinanzen/finanzhaushalt-gemeinden/rechnungslegung.html). Massgebend bleiben Kontenplan und Finanzkompetenzen der eigenen Gemeinde.
