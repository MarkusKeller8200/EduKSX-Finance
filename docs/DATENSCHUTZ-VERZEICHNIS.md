# Verzeichnis der Bearbeitungen – EduKSX-Finance

Arbeitshilfe nach DB-Standard B9 und KONZEPT-DATENSCHUTZ-ZH, keine Rechtsberatung. Quelle im Code:
`app/Data/Purposes.php`. Fristen in eckigen Klammern bestätigt die Schule.

| Zweck | Rechtsgrundlage | Betroffene | Empfänger | Löschfrist | Tabellen |
| --- | --- | --- | --- | --- | --- |
| Budget planen und Rechnungen der Fachstelle kontrollieren | Finanzhaushalt der Schulgemeinde (Gemeindegesetz ZH, HRM2); Auftrag der Schulpflege | Lieferanten; in Freitexten Lehrpersonen und Mitarbeitende; im Budget Stellen mit Lohnanteilen | Fachstelle, Schulverwaltung (Finanzen), Schulpflege; Revision auf Anfrage | [10 Jahre] nach Abschluss des Rechnungsjahres | cost_centers, accounts, workbook_templates, budgets, budget_positions, budget_position_amounts, budget_position_values, statements, statement_codes, statement_lines, statement_inputs, budget_account_notes, ledgers, ledger_accounts, invoices, receipts, supplementary_credits, commitment_credits, commitment_supplements |
| Konten, Anmeldung, Rechte | Arbeitsverhältnis bzw. Auftrag | Mitarbeitende Fachstelle und Schulverwaltung | Verwaltung des Moduls | bis Austritt | organizations, users, user_roles, sessions |
| Informationssicherheit: Anmeldungen, zweiter Faktor, Änderungen an Konten | Informationssicherheit (§ 7 IDG) | Personen mit Konto | Verwaltung des Moduls | [1 Jahr], Änderungen an Rechten [5 Jahre] | security_events, security_holds, security_hold_entries, security_hold_requests, security_target_ends |
| Betrieb: Einstellungen | Betrieb der Anwendung | keine (Kontaktangaben der Schule) | Verwaltung des Moduls; Impressum öffentlich | bis zur nächsten Änderung | settings |
| Nachvollziehbarkeit | ISDS-Pflichten | Personen, die ändern | Verwaltung des Moduls | [10 Jahre]; personenbezogene Werte nie gespeichert | data_changes |

**Budget und Jahresrechnung (PDF)** der Schulgemeinde liegen in derselben privaten Ablage. Sie können Namen und Unterschriften von Behördenmitgliedern enthalten; das ganze Dokument enthält diese Seiten auch bei der neuen Ausgabe. Beim Löschen des Abschlusses wird die Datei entfernt.

**Belege (PDF)** liegen in der privaten Ablage der Instanz und sind nur angemeldet und nur für die eigene Organisation abrufbar; Rechnungen können Namen von Lehrpersonen enthalten.

**Klassifizierung:** vertraulich (Kanton ZH), weil das Modul Zugangsdaten speichert; die Fachdaten sind intern. Die gespeicherten Original-Arbeitsmappen können ein Blatt mit Lohnkosten
enthalten; sie liegen nur in der privaten Ablage der Instanz.
