# Übergabe an einen neuen Chat – EduKSX-Finance

Stand: **24.12.2026** – Budget und Kostenkontrolle nach HRM2 umgesetzt, als Pull Request im Entwurf. Noch kein Release.
Aktueller Stand: [PROJEKTSTAND.md](PROJEKTSTAND.md), Fachkonzept: [KONZEPT.md](KONZEPT.md). Bei jeder Übergabe nachführen.

## Start nächster Chat (Übergabe 24.12.2026)

**Zuerst lesen:** CLAUDE.md → AGENTS.md → dieser Abschnitt → PROJEKTSTAND.md → KONZEPT.md.

**Stand Code und CI**

- `main` enthält nur den Grundstock des Blueprints; das Modul liegt im ersten Pull Request.
- Release: keines. `VERSION` bleibt 0.1.0 bis zur ausdrücklichen Freigabe.
- Prüfen: `composer ci:check`. Lokal starten: `docker-lokal.bat` bzw. `docker/lokal.sh`.

**Offen**

| Punkt | Status |
| --- | --- |
| Pull Request prüfen und mergen | Offen |
| Entscheide F1–F17 im Konzept abnehmen | Offen |
| Repository-Einstellungen: Secret `BLUEPRINT_ADMIN_TOKEN` setzen, dann Workflow «Einstellungen anwenden» starten | Offen |
| DSFA bzw. Vorabkontrolle klären (Issue «Datenschutz: DSFA bzw. Vorabkontrolle klären») | Offen |
| Weitere Punkte: [Konzept, Abschnitt 5](KONZEPT.md#5-offene-punkte) | Offen |

**Hinweise für die Arbeit**

- Das Repository ist öffentlich: nie echte Budgets, Rechnungen, Namen oder Beträge einchecken. Tests verwenden nur die
  erfundenen Dateien in `tests/Fixtures` (erzeugt aus dem Code).
- Beispieldaten: `php artisan migrate:fresh --seed` (demo@example.org, demo-passwort-123), nie auf echten Daten.
- PostgreSQL braucht das Schema `finance`: `create schema finance`.
- Ein Export ohne Änderungen muss identische Blätter liefern (`BudgetImportExportTest`).

**Arbeitsregeln** (siehe AGENTS.md)

- Jedes Thema aus dem Chat → Issue mit Testliste; Status `_1 bereit` → `_2 in Arbeit` → `_3 Beta-Test`.
- Verbesserungen aus dem Test nur als Issue anlegen; umsetzen erst nach Freigabe.
- Releases nur nach ausdrücklicher Freigabe; `VERSION`, Tags und Releases nicht anfassen.
- Löschen nur nach Rückfrage.

## Sitzungen

### Sitzung 24.12.2026 – Aufbau nach HRM2

- Blueprint angewendet, Stand 0.1.0 übernommen, auf EduKSX-Core 0.11 und EduKSX-UI 0.13 gehoben.
- HRM2 umgesetzt (F9–F17), Administration mit zweitem Faktor, Hilfe- und Rechtsseiten, Docker und CI.

## Entscheide

- Entscheid 24.12.2026: Branch `main` mit dem Grundstock des Blueprints angelegt.
