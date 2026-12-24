# Datenmodell EduKSX-Finance

Stand: 24.12.2026 · DB-Standard 1.x (EduKSX-Architektur `KONZEPT-DB-GUIDELINE.md`) · Modulschlüssel `finance`

Namen englisch, Beschreibungen deutsch (A8). Beträge als Ganzzahl in Rappen, Mengen in Tausendsteln, Faktoren und Anteile in Millionsteln (A4). Standardspalten (`id`, `organization_id`, `created_at`, `created_by_id`, `updated_at`, `updated_by_id`, `lock_version`) haben die festen Beschreibungen aus `eduksx/core` und sind nicht wiederholt. Alle Fachobjekte: UUID v7, optimistisches Sperren, Historie in `data_changes`.

Datenklassen (B2) im Code: `app/Data/DataModel.php`; Tabellenart (A3a) und Beschreibungen (A8): `app/Data/TableTexts.php`; Zweck je Tabelle (B9): `app/Data/Purposes.php`.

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
| `two_factor_secret` | text | Zweiter Faktor: Schlüssel | verschlüsselt, «Mein Konto» | geheim |
| `two_factor_recovery_codes` | text | Wiederherstellungscodes | verschlüsselt, nur Hashwerte | geheim |
| `two_factor_confirmed_at` | timestamptz | Zweiter Faktor eingerichtet am | «Mein Konto» | intern |
| `two_factor_last_step` | bigint | Letzter benutzter Zeitschritt | verhindert doppelte Verwendung eines Codes | intern |
| `disabled_at` | timestamptz | Gesperrt am | Administration | intern |
| `one_time_password_at` | timestamptz | Einmalpasswort ausgestellt am; leer, sobald ein eigenes gesetzt ist | Administration, `finance:benutzer` | intern |

## `user_roles`

Rolle eines Kontos (Verknüpfung) · Geltungsbereich: Organisation · Herkunft: `finance:benutzer`

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `user_id` | uuid | Konto | Verweis auf users | intern |
| `role` | text | Rolle: `reader` «Lesen», `editor` «Bearbeiten», `admin` «Verwalten» | Rechte (KONZEPT-ROLLEN) | intern |

## `sessions`

Sitzung der Website (Laravel) · Geltungsbereich: Hilfstabelle · Herkunft: Anmeldung

## `cost_centers`

Kostenstelle, z. B. 1130 «ICT Fachstelle A» · Geltungsbereich: Organisation · Herkunft: Import (Übersicht bzw. Blattnamen)

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `code` | text | Kostenstelle | Blattnamen «KKKK …» | intern |
| `name` | text | Bezeichnung | Budget (Blattname) | intern |
| `short_name` | text | Kürzel | Übersicht der Abrechnung | intern |
| `location` | text | Standort | Abschnitt der Übersicht | intern |
| `sort_order` | integer | Reihenfolge | Import | intern |
| `function_code` | text | Funktion nach HRM2, vierstellig | Administration «Kostenstellen», z. B. 2120 Primarstufe | intern |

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
| `status` | text | Stand: `draft` «Entwurf», `submitted` «Eingereicht», `approved` «Beschlossen» | Budget | intern |
| `decided_on` | date | Beschluss vom | Beschluss erfassen | intern |
| `decided_by` | text | Organ, z. B. Gemeindeversammlung | Beschluss erfassen | intern |
| `decision_ref` | text | Beschlussnummer | Beschluss erfassen | intern |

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
| `overrun_reason` | text | Begründung der Kreditüberschreitung | Konto | personenbezogen |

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
| `commitment_credit_id` | uuid | Verpflichtungskredit | Verweis auf commitment_credits (Vorhaben über mehrere Jahre) | intern |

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

## `budget_account_notes`

Begründung einer Abweichung vom Vorjahresbudget, je Budget und Sachkonto · Geltungsbereich: Organisation · Herkunft: Budget

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `budget_id` | uuid | Budget | Verweis auf budgets | intern |
| `account_id` | uuid | Konto | Verweis auf accounts | intern |
| `reason` | text | Begründung | Eingabe | personenbezogen |

## `supplementary_credits`

Nachtragskredit zu einem Konto (Gemeindegesetz § 115) · Geltungsbereich: Organisation · Herkunft: Konto

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `ledger_account_id` | uuid | Konto | Verweis auf ledger_accounts | intern |
| `amount_cents` | bigint | Betrag (Rappen), grösser als 0 | Eingabe | intern |
| `decided_on` | date | Beschluss vom | Eingabe | intern |
| `decided_by` | text | Organ | Eingabe | intern |
| `decision_ref` | text | Beschlussnummer | Eingabe | intern |
| `reason` | text | Begründung | Eingabe | personenbezogen |

## `commitment_credits`

Verpflichtungskredit für ein Vorhaben über mehrere Jahre (Gemeindegesetz §§ 106–112) · Geltungsbereich: Organisation · Herkunft: Verpflichtungskredite

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `number` | text | Nummer, je Organisation eindeutig | Eingabe | intern |
| `name` | text | Bezeichnung | Eingabe | intern |
| `credit_type` | text | Art: `object` «Objektkredit», `framework` «Rahmenkredit» | Eingabe | intern |
| `expense_kind` | text | Ausgabe: `new` «Neue Ausgabe», `tied` «Gebundene Ausgabe» | Eingabe | intern |
| `gross_cents` | bigint | Kredit brutto (Rappen) | Beschluss | intern |
| `contributions_cents` | bigint | Zugesicherte Beiträge Dritter (Rappen) | Beschluss | intern |
| `prior_expense_cents` | bigint | Ausgaben vor der Erfassung im Modul (Rappen) | Eingabe | intern |
| `prior_income_cents` | bigint | Einnahmen vor der Erfassung im Modul (Rappen) | Eingabe | intern |
| `decided_on` | date | Beschluss vom | Eingabe | intern |
| `decided_by` | text | Organ | Eingabe | intern |
| `decision_ref` | text | Beschlussnummer | Eingabe | intern |
| `note` | text | Bemerkung | Eingabe | personenbezogen |
| `status` | text | Stand: `open` «Offen», `settled` «Abgerechnet» | Abrechnung | intern |
| `settled_on` | date | Abgerechnet am | Abrechnung | intern |
| `accepted_on` | date | Abgenommen am | Abrechnung | intern |
| `accepted_by` | text | Abgenommen durch (Organ) | Abrechnung | intern |
| `settlement_reason` | text | Begründung der Abweichung | Abrechnung | personenbezogen |

## `commitment_supplements`

Zusatzkredit zu einem Verpflichtungskredit (Gemeindegesetz §§ 108–109) · Geltungsbereich: Organisation · Herkunft: Verpflichtungskredite

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `commitment_credit_id` | uuid | Verpflichtungskredit | Verweis auf commitment_credits | intern |
| `amount_cents` | bigint | Betrag (Rappen), grösser als 0 | Eingabe | intern |
| `decided_on` | date | Beschluss vom | Eingabe | intern |
| `decided_by` | text | Organ | Eingabe | intern |
| `decision_ref` | text | Beschlussnummer | Eingabe | intern |
| `reason` | text | Begründung | Eingabe | personenbezogen |

## `statements`

Budget oder Jahresrechnung der ganzen Schulgemeinde, je Art und Jahr eines · Geltungsbereich: Organisation · Herkunft: Import aus PDF

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `kind` | text | Art: `budget` «Budget», `accounts` «Jahresrechnung» | Import | intern |
| `year` | integer | Jahr | Import | intern |
| `entity` | text | Name der Gemeinde | Import | intern |
| `original_name` | text | Dateiname | Import | intern |
| `storage_path` | text | Ablage des Originals | Import | intern |
| `sha256` | text | Prüfsumme | Import | intern |
| `size_bytes` | bigint | Grösse | Import | intern |
| `page_map` | json | Ansicht und gedruckte Seitenzahl je Seite des Originals | Import, für die Ausgabe des ganzen Dokuments | intern |
| `findings` | json | Ergebnis der Prüfung | Import | intern |
| `checks_passed` | integer | Anzahl übereinstimmender Totale | Import | intern |
| `closing_institution` | text | Institution der Abschlusskonten | Import | intern |
| `closing_function` | text | Funktion der Abschlusskonten | Import | intern |
| `edited_at` | timestamptz | Letzte Abweichung vom Original | Bearbeitung | intern |

## `statement_codes`

Bezeichnungen der Gliederungen eines Abschlusses · Geltungsbereich: Organisation · Herkunft: Import, neue Zeilen

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `statement_id` | uuid | Abschluss | Verweis auf statements | intern |
| `scheme` | text | Gliederung: `institution`, `function`, `dimension`, `account`, `project`, `balance` | Import | intern |
| `code` | text | Nummer; Dimension als «Institution/Nummer» | Import | intern |
| `name` | text | Bezeichnung | Import | intern |

## `statement_lines`

Einzelbeträge eines Abschlusses; Totale werden immer gerechnet · Geltungsbereich: Organisation · Herkunft: Import, Bearbeitung

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `statement_id` | uuid | Abschluss | Verweis auf statements | intern |
| `section` | text | Teil: `er` Erfolgsrechnung, `ir_vv` und `ir_fv` Investitionen Verwaltungs- und Finanzvermögen, `balance` Bilanz, `er_dim` und `ir_vv_dim` je Dimension | Import | intern |
| `institution_code` | text | Institution | Import | intern |
| `function_code` | text | Funktion | aus den Beträgen abgeleitet | intern |
| `dimension_code` | text | Dimension | Import | intern |
| `account_code` | text | Sachkonto bzw. Bilanzkonto | Import | intern |
| `project_code` | text | Vorhaben | Import | intern |
| `current_cents` | bigint | Betrag des Jahres (Rappen); Bilanz: Ende des Jahres | Import, Bearbeitung | intern |
| `compare_cents` | bigint | Vergleich: Vorjahresbudget bzw. Budget (Rappen); Bilanz: Anfang des Jahres | Import, Bearbeitung | intern |
| `prior_cents` | bigint | Frühere Rechnung (Rappen) | Import, Bearbeitung | intern |
| `note` | text | Begründung der Abweichung | Import, Bearbeitung | personenbezogen |

## `statement_inputs`

Angaben zu einem Abschluss, die in keiner Einzelzeile stehen · Geltungsbereich: Organisation · Herkunft: Import, Bearbeitung

| Spalte | Typ | Deutsch | Herkunft/Verwendung | Datenklasse |
| --- | --- | --- | --- | --- |
| `statement_id` | uuid | Abschluss | Verweis auf statements | intern |
| `key` | text | Angabe, z. B. `population` Einwohnerzahl, `tax_rate` Steuerfuss, `cash_…` Zeile der Geldflussrechnung | Import | intern |
| `current_value` | bigint | Wert des Jahres in Hundertsteln | Import, Bearbeitung | intern |
| `compare_value` | bigint | Vergleichswert in Hundertsteln | Import, Bearbeitung | intern |
| `prior_value` | bigint | Vorjahr in Hundertsteln | Import, Bearbeitung | intern |

## Tabellen aus eduksx/core

`settings` (Einstellungen), `security_events` und die zugehörigen Tabellen `security_*` (Sicherheitsprotokoll mit Prüfkette, Halten). Beschreibung und Datenklassen liefert `eduksx/core`.

## `data_changes`

Historie jeder Änderung (eduksx/core) · Geltungsbereich: Organisation · Herkunft: alle Schreibzugriffe (A7)

## Ausnahmen (A2 Regel 7)

| Wo | Was doppelt | Grund | Wie aktuell gehalten |
| --- | --- | --- | --- |
| `workbook_templates.findings` | Ergebnis der Prüfung als Abbild | Nachvollziehbarkeit des Imports | unveränderlich je Import |
| `workbook_templates` (Datei) | Werte der Arbeitsmappe zum Zeitpunkt des Imports | Vorlage für den originalgetreuen Export (Formate, Formeln, übrige Blätter) | Export ersetzt nur Werte aus der Datenbank; neuer Import ersetzt die Vorlage |
| `statement_lines` mit Dimension | Beträge der Institution, aufgeteilt nach Dimensionen | Das Formular führt beide; in der Jahresrechnung ist die Aufteilung nur je vierstelligem Konto bekannt | Änderung einer Dimension zieht die Institution nach; Unterschiede werden angezeigt |
| `user_roles` | keine Doppelung, sondern Abweichung von A3a: Verknüpfung ohne zweiten Fremdschlüssel | Rollen sind feste Werte im Code (KONZEPT-ROLLEN), keine Tabelle | UNIQUE über Konto und Rolle, CHECK auf die drei Rollen |
| `invoices.note` bei aufgeteilten Rechnungen | Totalbetrag als Text | wie bisher in der Excel-Datei lesbar | beim Aufteilen gesetzt |

## Lohnkosten und weitere Blätter

Blätter, die das Modul nicht als Daten führt (z. B. «Lohnkosten», Total-Blätter, Notizen), bleiben nur in der gespeicherten Vorlage. Sie können Personendaten enthalten (Löhne einzelner Stellen) und gelten darum als **personenbezogen**; die Vorlage liegt in der privaten Ablage und wird mit der Rechnungskontrolle bzw. dem Budget gelöscht.
