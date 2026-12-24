# Datenmodell EduKSX-Finance

Stand: 01.12.2026 · DB-Standard 1.x (EduKSX-Architektur `KONZEPT-DB-GUIDELINE.md`) · Modulschlüssel `finance`

Namen englisch, Beschreibungen deutsch (A8). Beträge als Ganzzahl in Rappen, Mengen in Tausendsteln, Faktoren und Anteile in Millionsteln (A4). Standardspalten (`id`, `organization_id`, `created_at`, `created_by_id`, `updated_at`, `updated_by_id`, `lock_version`) haben die festen Beschreibungen aus `eduksx/core` und sind nicht wiederholt. Alle Fachobjekte: UUID v7, optimistisches Sperren, Historie in `data_changes`.

Datenklassen (B2) im Code: `app/Data/DataModel.php`; Zweck je Tabelle (B9): `app/Data/Purposes.php`.

## `organizations`

Organisation (Schule, Schulgemeinde), Mandant aller Fachdaten · Geltungsbereich: global · Herkunft: Einrichtung (`finance:benutzer`)

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `name` | text | Name | Einrichtung | intern |
| `platform_id` | uuid | Plattform-ID | später aus EduKSX-Ident (E3) | intern |

## `users`

Konto einer Person, die im Modul arbeitet · Geltungsbereich: Organisation · Herkunft: `finance:benutzer`

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `organization_id` | uuid | Organisation | Verweis auf organizations | intern |
| `name` | text | Name | Eingabe | personenbezogen |
| `email` | text | E-Mail | Anmeldung | personenbezogen |
| `password` | text | Passwort (Hash) | Anmeldung | geheim |
| `remember_token` | text | Angemeldet bleiben | Anmeldung | geheim |
| `last_login_at` | timestamptz | Letzte Anmeldung | Anmeldung | personenbezogen |

## `user_roles`

Rolle eines Kontos (Verknüpfung) · Geltungsbereich: Organisation · Herkunft: `finance:benutzer`

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `user_id` | uuid | Konto | Verweis auf users | intern |
| `role` | text | Rolle: `reader` «Lesen», `editor` «Bearbeiten», `admin` «Verwalten» | Rechte (KONZEPT-ROLLEN) | intern |

## `sessions`

Sitzung der Website (Laravel) · Geltungsbereich: Hilfstabelle · Herkunft: Anmeldung

## `cost_centers`

Kostenstelle, z. B. 1130 «ICT Fachstelle Mettmi» · Geltungsbereich: Organisation · Herkunft: Import (Übersicht bzw. Blattnamen)

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `code` | text | Kostenstelle | Blattnamen «KKKK …» | intern |
| `name` | text | Bezeichnung | Budget (Blattname) | intern |
| `short_name` | text | Kürzel | Übersicht der Abrechnung | intern |
| `location` | text | Standort | Abschnitt der Übersicht | intern |
| `sort_order` | integer | Reihenfolge | Import | intern |

## `accounts`

Sachkonto ohne Kostenstelle, z. B. 3104.00 · Geltungsbereich: Organisation · Herkunft: Import

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `code` | text | Konto | Kontonummer ohne Kostenstelle | intern |
| `name` | text | Bezeichnung | Budget bzw. Übersicht | intern |

## `workbook_templates`

Original-Arbeitsmappe aus dem Import, Vorlage für den Export · Geltungsbereich: Organisation · Herkunft: Import

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `template_type` | text | Art: `budget` «Budget», `ledger` «Rechnungskontrolle» | Import (erkannt) | intern |
| `original_name` | text | Dateiname | Upload | intern |
| `storage_path` | text | Ablage | private Ablage | intern |
| `sha256` | text | Prüfsumme | Import | intern |
| `size_bytes` | integer | Grösse | Import | intern |
| `findings` | json | Prüfung | Plausibilitätsprüfung beim Import (Abbild) | intern |

## `budgets`

Budget eines Jahres · Geltungsbereich: Organisation · Herkunft: Import

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `year` | integer | Jahr | Zeile 1 «Budget JJJJ» | intern |
| `title` | text | Titel | Import | intern |
| `workbook_template_id` | uuid | Vorlage | Verweis auf workbook_templates | intern |

## `budget_positions`

Budgetposition eines Sachkontos (Zeile der Hilfstabelle) · Geltungsbereich: Organisation · Herkunft: Import, Bearbeitung «Budget»

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `budget_id` | uuid | Budget | Verweis auf budgets | intern |
| `account_id` | uuid | Konto | Verweis auf accounts | intern |
| `position` | integer | Position | Reihenfolge im Konto | intern |
| `label` | text | Bezeichnung | Hilfstabelle Spalte B | personenbezogen |
| `remark` | text | Bemerkung | Hilfstabelle | personenbezogen |
| `detail` | text | Zusatz | Hilfstabelle (Spalte nach Bemerkung) | personenbezogen |
| `quantity_milli` | integer | Menge (Tausendstel) | Hilfstabelle «Menge» | intern |
| `unit_cost_cents` | bigint | Kosten (Rappen) | Hilfstabelle «Kosten» | intern |
| `factor_ppm` | integer | Faktor (Millionstel) | Hilfstabelle «Faktor» | intern |
| `calculated_fields` | json | Berechnete Felder | Felder mit Formel in der Vorlage (gesperrt) | intern |

## `budget_position_amounts`

Betrag einer Position für eine Kostenstelle · Geltungsbereich: Organisation · Herkunft: Import, Bearbeitung «Budget»

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `budget_position_id` | uuid | Position | Verweis auf budget_positions | intern |
| `cost_center_id` | uuid | Kostenstelle | Verweis auf cost_centers | intern |
| `amount_cents` | bigint | Budget (Rappen) | Kostenstellenblatt, Spalte «JJJJ Budget» | intern |
| `share_ppm` | integer | Anteil (Millionstel) | Hilfstabelle (Anteil je Kostenstelle) | intern |
| `calculated_fields` | json | Berechnete Felder | Formel in der Vorlage | intern |

## `budget_position_values`

Vergleichswert früherer Jahre (Budget oder Rechnung) · Geltungsbereich: Organisation · Herkunft: Import

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `budget_position_amount_id` | uuid | Betrag | Verweis auf budget_position_amounts | intern |
| `year` | integer | Jahr | Zeile 1 der Spalte | intern |
| `value_type` | text | Art: `budget` «Budget», `actual` «Rechnung» | Zeile 2 der Spalte | intern |
| `amount_cents` | bigint | Betrag (Rappen) | Import | intern |

## `ledgers`

Rechnungskontrolle eines Kalenderjahres · Geltungsbereich: Organisation · Herkunft: Import, «Neues Jahr»

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `year` | integer | Jahr | Übersicht (Jahresanfang) bzw. «KJ JJJJ» | intern |
| `title` | text | Titel | Import | intern |
| `workbook_template_id` | uuid | Vorlage | Verweis auf workbook_templates | intern |

## `ledger_accounts`

Konto der Rechnungskontrolle (Kostenstelle × Sachkonto, ein Blatt) · Geltungsbereich: Organisation · Herkunft: Import, «Neues Jahr»

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `ledger_id` | uuid | Rechnungskontrolle | Verweis auf ledgers | intern |
| `cost_center_id` | uuid | Kostenstelle | Verweis | intern |
| `account_id` | uuid | Konto | Verweis | intern |
| `title` | text | Titel | Blatt, Zelle A4 | intern |
| `overview_label` | text | Name in der Übersicht | Übersicht Spalte «Name» | intern |
| `budget_cents` | bigint | Budget (Rappen) | Blatt «Budget» bzw. Budget übernehmen | intern |

## `invoices`

Rechnung (Beleg) auf einem Konto · Geltungsbereich: Organisation · Herkunft: Import, Erfassung «Rechnungskontrolle»

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `ledger_account_id` | uuid | Konto | Verweis auf ledger_accounts | intern |
| `invoiced_on` | date | Datum | Spalte «Datum» | intern |
| `supplier` | text | Lieferant | Spalte «Lieferant» | intern |
| `invoice_number` | text | Rechnungsnummer | Spalte «Rechnungsnummer» | intern |
| `product` | text | Produkt | Spalte «Produkt» (kann Namen enthalten) | personenbezogen |
| `amount_cents` | bigint | effektive Kosten (Rappen) | Spalte «effektive Kosten» | intern |
| `planned_cents` | bigint | geplante Kosten (Rappen) | Spalte «geplante Kosten» | intern |
| `is_credit_card` | boolean | Kreditkarte | Spalte «Kreditkarte» (X) | intern |
| `initials` | text | Kürzel | Spalte «Kürzel» | personenbezogen |
| `decision` | text | Beschluss oder Antrag | Spalte | intern |
| `note` | text | Bemerkung | Spalte «Bemerkung» | personenbezogen |
| `inventory_ref` | text | Inventar | Spalte «PICTS» | intern |
| `receipt_name` | text | Beleg | Spalte «Link zum Beleg» (Text) | personenbezogen |
| `receipt_url` | text | Link zum Beleg | Hyperlink der Zelle | personenbezogen |
| `split_group_id` | uuid | Aufgeteilte Rechnung | gleiche Kennung für alle Teile | intern |
| `sort_order` | integer | Reihenfolge | Zeile im Blatt | intern |
| `receipt_id` | uuid | Beleg (PDF) | Verweis auf receipts, beim Löschen des Belegs leer | intern |

## `receipts`

Beleg als PDF in der privaten Ablage (`finance/belege/<Organisation>/<Jahr>/`); eine oder mehrere Rechnungen verweisen darauf (aufgeteilte Rechnung) · Geltungsbereich: Organisation · Herkunft: Upload «Rechnung erfassen/bearbeiten». Unveränderlich; ohne Rechnung wird der Beleg samt Datei gelöscht.

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `file_name` | text | Dateiname | «JJJJ-MM-TT_Lieferant_Produkt.pdf», für Anzeige und Download | personenbezogen |
| `original_name` | text | Name beim Hochladen | Upload | personenbezogen |
| `storage_path` | text | Ablage | private Ablage, nie öffentlich | intern |
| `mime_type` | text | Dateiart | nur `application/pdf` (Prüfung der Signatur «%PDF-») | intern |
| `size_bytes` | integer | Grösse | Upload | intern |
| `sha256` | text | Prüfsumme | gleiche Datei wird nur einmal abgelegt | intern |

## `data_changes`

Historie jeder Änderung (eduksx/core) · Geltungsbereich: Organisation · Herkunft: alle Schreibzugriffe (A7)

## Ausnahmen (A2 Regel 7)

| Wo | Was doppelt | Grund | Wie aktuell gehalten |
| --- | --- | --- | --- |
| `workbook_templates.findings` | Ergebnis der Prüfung als Abbild | Nachvollziehbarkeit des Imports | unveränderlich je Import |
| `workbook_templates` (Datei) | Werte der Arbeitsmappe zum Zeitpunkt des Imports | Vorlage für den originalgetreuen Export (Formate, Formeln, übrige Blätter) | Export ersetzt nur Werte aus der Datenbank; neuer Import ersetzt die Vorlage |
| `invoices.note` bei aufgeteilten Rechnungen | Totalbetrag als Text | wie bisher in der Excel-Datei lesbar | beim Aufteilen gesetzt |

## Lohnkosten und weitere Blätter

Blätter, die das Modul nicht als Daten führt (z. B. «Lohnkosten», Total-Blätter, Notizen), bleiben nur in der gespeicherten Vorlage. Sie können Personendaten enthalten (Löhne einzelner Stellen) und gelten darum als **personenbezogen**; die Vorlage liegt in der privaten Ablage und wird mit der Rechnungskontrolle bzw. dem Budget gelöscht.
