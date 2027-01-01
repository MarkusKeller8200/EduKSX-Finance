# Changelog – EduKSX-Finance

Format angelehnt an [Keep a Changelog](https://keepachangelog.com/de/), Versionen nach
[Semantic Versioning](https://semver.org/lang/de/) (MAJOR.MINOR.PATCH). Neue Einträge kommen laufend unter
**Unveröffentlicht**; `python3 .github/blueprint/release.py set X.Y.Z --commit` macht daraus eine Version.

## [Unveröffentlicht]

### Neu

- Das Startskript kann mit `--nur-bauen` nur bauen, ohne die laufende Anwendung zu ersetzen.

### Geändert

- Der Excel-Export der Kostenkontrolle repariert fehlerhafte Formeln immer; die Liste der Änderungen bleibt einsehbar.
- Grafiken mit den Bausteinen von EduKSX-UI 0.18; Beschriftungen stehen über den Balken.
- Die Schriften Inter und JetBrains Mono kommen mit der Anwendung, statt vom Gerät abzuhängen.
- Die letzte Zeile des Startskripts nennt Adresse und Stand.

### Behoben

- **Sicherheit:** PHP-Pakete mit gemeldeten Lücken aktualisiert.

## [0.2.0] – 2026-12-28

### In Kürze

- Mit Finance planen Sie das Budget und sehen, wie viel Geld noch da ist.
- Sie können Excel-Dateien und PDF einlesen, bearbeiten und wieder ausgeben.
- Dies ist die erste Version. Prüfen Sie wichtige Zahlen, bevor Sie sie weitergeben.

### Neu

- Budget mit Ablauf Entwurf, eingereicht, beschlossen; Beschluss mit Datum, Organ und Nummer. Danach sind die Budgetkredite fest.
- Begründung je Konto für Abweichungen vom Vorjahresbudget.
- Kreditkontrolle je Konto: Kredit aus Budget und Nachtragskrediten, offene Verpflichtungen, verfügbarer Betrag, Warnschwelle, Begründung einer Überschreitung.
- Verpflichtungskredite über mehrere Jahre mit Zusatzkrediten, Verlauf, Abrechnung und Abnahme.
- Auswertung nach HRM2, gegliedert nach Sachgruppen, Funktionen oder Kostenstellen, mit Vorjahr und Export nach Excel.
- Kontierungshilfe für ICT-Kosten und Hinweis bei Erreichen der Aktivierungsgrenze.
- Administration mit Konten und Rollen, Kostenstellen, Einstellungen und Systemprüfungen.
- Zweiter Faktor mit Authenticator-App und Wiederherstellungscodes, Pflicht für die Administration.
- Seiten für Hilfe, Versionen, Datenschutz, Rechtliches, Impressum, KI-Hinweise, Entwicklung, API und Sitemap.
- Budgeteingabe und Rechnungskontrolle aus Excel importieren und auf Grundlage der Originaldatei wieder exportieren.
- Rechnungen erfassen, auf Kostenstellen aufteilen und den Beleg als PDF ablegen und verlinken.
- Skript, das den gewünschten Stand auscheckt, mergt, den Container «eduksx-finance» baut und lokal startet.
- Einmalpasswort für neue und zurückgesetzte Konten; beim ersten Anmelden wird ein eigenes Passwort gesetzt.
- Datei mit dem Einmalpasswort des ersten Kontos beim Start auf dem eigenen Rechner.
- Suche über alle Seiten, Wahl der Seitenbreite und Vollbild in der Kopfzeile.
- Budget und Jahresrechnung der ganzen Schulgemeinde aus dem PDF einlesen, mit Kontrolle aller gedruckten Totale.
- Zahlen und Begründungen dieser Abschlüsse bearbeiten; Totale, Ergebnis und Finanzierung rechnen nach.
- Übersicht mit Grafiken: Verlauf der Ausgaben mit Vorjahr und Kredit, Kostenstellen, Sachgruppen, Jahresvergleich und Verpflichtungskredite; mit Wahl des Jahres und jede Grafik auch als Tabelle.
- Steuerertrag, Haushaltsgleichgewicht, Abschreibungen, Finanzkennzahlen, Geldflussrechnung und Eigenkapitalnachweis dieser Abschlüsse gerechnet, mit Angaben wie Einwohnerzahl und Steuerfuss zum Bearbeiten.
- Ausgabe von Budget und Jahresrechnung als Excel im Aufbau der Formularsätze des Gemeindeamts, mit Summenformeln.
- Ausgabe als PDF, nur die Tabellen oder das ganze Dokument mit neu gerechneten Tabellen.
- Konto in der Rechnungskontrolle anlegen; der Excel-Export ergänzt Blatt, Zeile in der Übersicht und Totale.
- Fehlerhafte Formeln beim Excel-Export auf Wunsch reparieren, mit Liste aller Änderungen.
- Grafiken zu Budget und Jahresrechnung der Schulgemeinde.
- Wahl des Stils unter «Erscheinungsbild»: Klassisch, Campus, Bühne oder Clay.
- Nachweis für das ISMS der Schule und Prüfung der API-Beschreibung in der CI.

### Geändert

- Das Startskript läuft nach einem gemergten Pull Request weiter und sichert eigene Commits in einem Branch.
- Excel-Dateien und PDF sind vom Einchecken ausgeschlossen, ausser den Testdateien.
- Bezeichnungen der Sachgruppen und Konto der Aufwertungen (4391) nach den Formularsätzen des Gemeindeamts.
- Die Hilfe ist auch im Docker-Container erreichbar.
- Protokolle maskieren Personendaten.
- Sitemap aus dem Menü aufgebaut, mit Suche und dem Weg zu Seiten ohne Menüpunkt.
- Eingeklappte Seitenleiste mit Symbol und Kurzwort je Hauptmenü.
- EduKSX-UI 0.18.0 und Blueprint 0.17.0 übernommen.
- Sicherheitsupdate der Bibliothek Carbon auf 3.17.0.
- Oberfläche mit den gemeinsamen Bausteinen von EduKSX-UI, mit hellem, dunklem und kontrastreichem Farbschema.
- Ertragskonten zählen nicht mehr zu den Ausgabentotalen.
