# Vorschlag für das Modulregister (EduKSX-Architektur)

Für einen Pull Request in `docs/REGISTER-MODULE.md` und `docs/MODULE-UEBERSICHT.md`:

| Schlüssel | Modul (intern) | Marketingname (Stand) | Repo | Betriebsart | Status |
| --- | --- | --- | --- | --- | --- |
| `finance` | Budget und Rechnungskontrolle einer Schule, originalgetreuer Excel-Austausch mit der Schulverwaltung | EduKSX-Finance | EduKSX-Finance | isoliert | geplant (Code 0.1.0 vorhanden, Repo folgt) |

Abgrenzung: keine Buchhaltung und keine Zahlungen (bleiben in der Finanzsoftware der Gemeinde); Stammdaten der
Schulhäuser später aus `connect`; Bestellungen aus `shop` können künftig als geplante Kosten erscheinen.
