# Changelog – EduKSX-Finance

Format angelehnt an [Keep a Changelog](https://keepachangelog.com/de/), Versionen nach
[Semantic Versioning](https://semver.org/lang/de/) (MAJOR.MINOR.PATCH). Neue Einträge kommen laufend unter
**Unveröffentlicht**; `python3 .github/blueprint/release.py set X.Y.Z --commit` macht daraus eine Version.

## [Unveröffentlicht]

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

### Geändert

- Oberfläche mit den gemeinsamen Bausteinen von EduKSX-UI, mit hellem, dunklem und kontrastreichem Farbschema.
- Ertragskonten zählen nicht mehr zu den Ausgabentotalen.
