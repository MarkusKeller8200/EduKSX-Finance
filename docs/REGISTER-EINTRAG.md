# Vorschlag für das Modulregister (EduKSX-Architektur)

Status: Offen

Für einen Pull Request in `docs/REGISTER-MODULE.md` und `docs/MODULE-UEBERSICHT.md`:

| Schlüssel | Modul (intern) | Marketingname (Stand) | Repo | Betriebsart | Status |
| --- | --- | --- | --- | --- | --- |
| `finance` | Budgetierung und Kostenkontrolle nach HRM2, originalgetreuer Excel-Austausch mit der Schulverwaltung | EduKSX-Finance | EduKSX-Finance | isoliert | im Aufbau (0.1.0, noch kein Release) |

Abgrenzung: keine Buchhaltung und keine Zahlungen (bleiben in der Finanzsoftware der Gemeinde); Stammdaten der
Schulhäuser später aus `connect`; Bestellungen aus `shop` können künftig als geplante Kosten erscheinen.
