# EduKSX-Finance

Budgetierung und Kostenkontrolle nach HRM2 für Schulen und Schulgemeinden im Kanton Zürich – Budget, Rechnungskontrolle, Kreditkontrolle und originalgetreuer Excel-Austausch mit der Schulverwaltung.

![Übersicht mit Kredit, Ausgaben und Konten mit wenig Spielraum](public/hilfebilder/uebersicht.png)

> **Alpha:** noch kein Release. Vor dem Einsatz mit echten Daten die offenen Punkte im [Konzept](docs/KONZEPT.md#5-offene-punkte) klären.

## Was es kann

- **Budget:** Positionen mit Menge, Kosten und Anteil je Kostenstelle, Vergleich mit dem Vorjahr, Begründungen, Beschluss.
- **Kostenkontrolle:** Rechnungen und Bestellungen je Konto, verfügbarer Kredit, Nachtragskredite, Belege als PDF.
- **Verpflichtungskredite:** Vorhaben über mehrere Jahre mit Zusatzkrediten und Abrechnung.
- **Auswertung nach HRM2:** nach Sachgruppen, Funktionen oder Kostenstellen, mit Vorjahr.
- **Schulgemeinde:** Budget und Jahresrechnung aus dem PDF einlesen, bearbeiten und wieder als PDF ausgeben.
- **Excel:** Die Schulverwaltung erhält dieselben Dateien wie bisher; Formate, Formeln und übrige Blätter bleiben erhalten.

Die Buchhaltung führt weiterhin die Gemeinde.

## Auf dem eigenen Rechner starten

Voraussetzungen: [Git](https://git-scm.com) und [Docker Desktop](https://www.docker.com/products/docker-desktop/).

| System | Befehl |
| --- | --- |
| Windows | `docker-lokal.bat` doppelklicken |
| macOS, Linux | `docker/lokal.sh` |

Das Skript holt den neuesten Stand, führt den gewählten Branch lokal mit `main` zusammen, baut das Image und startet den
Container «eduksx-finance» auf http://localhost:8094. Ob der Merge auch nach GitHub soll, fragt es am Schluss.

**Erste Anmeldung:** Das Skript legt ein Konto mit der Rolle «Verwalten» an und schreibt Adresse, E-Mail und Einmalpasswort in
die Datei `docker/einmalpasswort.txt` auf deinem Rechner. Beim ersten Anmelden setzt du ein eigenes Passwort. Danach löscht
der nächste Lauf des Skripts die Datei. Sie kommt weder ins Repository noch ins Image.

| Thema | Angabe |
| --- | --- |
| Daten | Docker-Volume `eduksx-finance_storage`: Datenbank, Belege, Schlüssel. Bleibt bei jedem Update erhalten |
| Sicherung | vor jedem Start automatisch in `storage/app/backups` (letzte 10, nur Datenbank, im selben Volume) |
| Anderer Port | `FINANCE_PORT=8095` in `docker/.env` |
| Zugriff | nur vom eigenen Rechner |

## Entwickeln

PHP 8.5, Composer und Node 26. `composer setup`, danach `composer dev`. Prüfen: `composer ci:check`.
Einstieg: [Konzept](docs/KONZEPT.md), [Projektstand](docs/PROJEKTSTAND.md), [Datenmodell](docs/DATENMODELL.md).

## Mitmachen

Fehler, Verbesserungen und Ideen bitte über die Issue-Formulare melden. Wie Meldungen freigegeben und umgesetzt
werden, steht in [CONTRIBUTING.md](CONTRIBUTING.md) und [docs/GITHUB-ABLAUF.md](docs/GITHUB-ABLAUF.md).
Sicherheitslücken bitte nicht öffentlich melden, sondern wie in [SECURITY.md](SECURITY.md) beschrieben.

## Versionen

Änderungen stehen im [CHANGELOG.md](CHANGELOG.md). Releases entstehen nach Freigabe automatisch (`VERSION`,
Workflow `release.yml`).

## Unterstützen

[![GitHub Sponsors](docs/unterstuetzen-github-sponsors.svg)](https://github.com/sponsors/MarkusKeller8200)
[![Unterstützen auf Ko-fi](docs/unterstuetzen-ko-fi.svg)](https://ko-fi.com/markussxch)

Weitere Wege, auch ohne Geld: [docs/UNTERSTUETZEN.md](docs/UNTERSTUETZEN.md)
