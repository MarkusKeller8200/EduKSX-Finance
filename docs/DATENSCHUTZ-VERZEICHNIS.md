# Verzeichnis der Bearbeitungen – EduKSX-Finance

Arbeitshilfe nach DB-Standard B9 und KONZEPT-DATENSCHUTZ-ZH, keine Rechtsberatung. Quelle im Code:
`app/Data/Purposes.php`. Fristen in eckigen Klammern bestätigt die Schule.

| Zweck | Rechtsgrundlage | Betroffene | Empfänger | Löschfrist | Tabellen |
| --- | --- | --- | --- | --- | --- |
| Budget planen und Rechnungen der Fachstelle kontrollieren | Finanzhaushalt der Schulgemeinde (Gemeindegesetz ZH, HRM2); Auftrag der Schulpflege | Lieferanten; in Freitexten Lehrpersonen und Mitarbeitende; im Budget Stellen mit Lohnanteilen | Fachstelle, Schulverwaltung (Finanzen), Schulpflege; Revision auf Anfrage | [10 Jahre] nach Abschluss des Rechnungsjahres | cost_centers, accounts, workbook_templates, budgets, budget_positions, budget_position_amounts, budget_position_values, ledgers, ledger_accounts, invoices, receipts |
| Konten, Anmeldung, Rechte | Arbeitsverhältnis bzw. Auftrag | Mitarbeitende Fachstelle und Schulverwaltung | Verwaltung des Moduls | bis Austritt | organizations, users, user_roles, sessions |
| Nachvollziehbarkeit | ISDS-Pflichten | Personen, die ändern | Verwaltung des Moduls | [10 Jahre]; personenbezogene Werte nie gespeichert | data_changes |

**Belege (PDF)** liegen in der privaten Ablage der Instanz und sind nur angemeldet und nur für die eigene Organisation abrufbar; Rechnungen können Namen von Lehrpersonen enthalten.

**Klassifizierung:** intern (Kanton ZH). Die gespeicherten Original-Arbeitsmappen können ein Blatt mit Lohnkosten
enthalten; sie liegen nur in der privaten Ablage der Instanz.
