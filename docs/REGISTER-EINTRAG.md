# Vorschlag für das Modulregister (EduKSX-Architektur)

Status: Im Test (eingereicht am 28.12.2026 als [EduKSX-Architektur #478](https://github.com/MarkusKeller8200/EduKSX-Architektur/issues/478))

Vorschlag für `docs/REGISTER-MODULE.md` und `docs/MODULE-UEBERSICHT.md`:

| Schlüssel | Modul (intern) | Marketingname (Stand) | Repo | Betriebsart | Status |
| --- | --- | --- | --- | --- | --- |
| `finance` | Budgetierung und Kostenkontrolle nach HRM2, originalgetreuer Excel-Austausch mit der Schulverwaltung | EduKSX-Finance | EduKSX-Finance | isoliert | im Aufbau (0.2.0) |

Abgrenzung: keine Buchhaltung und keine Zahlungen (bleiben in der Finanzsoftware der Gemeinde); Stammdaten der
Schulhäuser später aus `connect`; Bestellungen aus `shop` können künftig als geplante Kosten erscheinen.
