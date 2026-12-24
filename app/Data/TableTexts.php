<?php

namespace App\Data;

use App\Enums\BudgetStatus;
use App\Enums\Role;
use App\Enums\StatementKind;
use App\Enums\TemplateType;
use App\Enums\ValueType;
use EduKSX\Core\Database\TableKind;

/**
 * Tabellenart (DB-Standard A3a) und deutsche Beschreibung je Tabelle und Spalte (A8). Ausführliche Fassung mit Typen und
 * Datenklassen: docs/DATENMODELL.md. Standardspalten und die Tabellen von eduksx/core beschreibt Core.
 */
final class TableTexts
{
    /** Hilfstabellen von Laravel ohne Fachdaten */
    public const FRAMEWORK = ['cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];

    /** @return array<string, TableKind|array{kind: TableKind, immutable: bool}> */
    public static function kinds(): array
    {
        $kinds = array_map(fn () => TableKind::Organization, self::descriptions());

        return [
            'organizations' => TableKind::Main,
            'user_roles' => TableKind::Link,
            'sessions' => TableKind::Helper,
            // Vorlage und Beleg werden nie geändert, nur ersetzt
            'workbook_templates' => ['kind' => TableKind::Organization, 'immutable' => true],
            'receipts' => ['kind' => TableKind::Organization, 'immutable' => true],
        ] + $kinds;
    }

    /** @return array<string, array{table: array{0: string, 1: string, 2: string}, columns: array<string, string|array<int, mixed>>}> */
    public static function descriptions(): array
    {
        return [
            'organizations' => [
                'table' => ['Organisation (Schule, Schulgemeinde), Mandant aller Fachdaten', 'global', 'Einrichtung (finance:benutzer)'],
                'columns' => [
                    'name' => ['Name', 'Einrichtung'],
                    'platform_id' => ['Plattform-ID', 'später aus EduKSX-Ident (E3)'],
                ],
            ],
            'users' => [
                'table' => ['Konto einer Person, die im Modul arbeitet', 'Organisation', 'finance:benutzer'],
                'columns' => [
                    'organization_id' => ['Organisation', 'Verweis auf organizations'],
                    'name' => ['Name', 'Eingabe'],
                    'email' => ['E-Mail', 'Anmeldung'],
                    'password' => ['Passwort (Hash)', 'Anmeldung'],
                    'remember_token' => ['Angemeldet bleiben', 'Anmeldung'],
                    'last_login_at' => ['Letzte Anmeldung', 'Anmeldung'],
                    'two_factor_secret' => ['Zweiter Faktor: Schlüssel', 'verschlüsselt, «Mein Konto»'],
                    'two_factor_recovery_codes' => ['Wiederherstellungscodes', 'verschlüsselt, nur Hashwerte'],
                    'two_factor_confirmed_at' => ['Zweiter Faktor eingerichtet am', '«Mein Konto»'],
                    'two_factor_last_step' => ['Letzter benutzter Zeitschritt', 'verhindert doppelte Verwendung eines Codes'],
                    'disabled_at' => ['Gesperrt am', 'Administration'],
                    'one_time_password_at' => ['Einmalpasswort ausgestellt am; leer, sobald ein eigenes gesetzt ist', 'Administration, finance:benutzer'],
                ],
            ],
            'user_roles' => [
                'table' => ['Rolle eines Kontos (Verknüpfung)', 'Organisation', 'finance:benutzer'],
                'columns' => [
                    'user_id' => ['Konto', 'Verweis auf users'],
                    'role' => ['Rolle', 'Rechte (KONZEPT-ROLLEN)', Role::class],
                ],
            ],
            'sessions' => [
                'table' => ['Sitzung der Website (Laravel)', 'Hilfstabelle', 'Anmeldung'],
                'columns' => [
                    'user_id' => 'Konto',
                    'ip_address' => 'IP-Adresse',
                    'user_agent' => 'Browser',
                    'payload' => 'Inhalt der Sitzung',
                    'last_activity' => 'Letzte Aktivität',
                ],
            ],
            'cost_centers' => [
                'table' => ['Kostenstelle, z. B. 1130 «ICT Fachstelle A»', 'Organisation', 'Import (Übersicht bzw. Blattnamen)'],
                'columns' => [
                    'code' => ['Kostenstelle', 'Blattnamen «KKKK …»'],
                    'name' => ['Bezeichnung', 'Budget (Blattname)'],
                    'short_name' => ['Kürzel', 'Übersicht der Abrechnung'],
                    'location' => ['Standort', 'Abschnitt der Übersicht'],
                    'sort_order' => ['Reihenfolge', 'Import'],
                    'function_code' => ['Funktion nach HRM2, vierstellig', 'Administration «Kostenstellen», z. B. 2120 Primarstufe'],
                ],
            ],
            'accounts' => [
                'table' => ['Sachkonto ohne Kostenstelle, z. B. 3104.00', 'Organisation', 'Import'],
                'columns' => [
                    'code' => ['Konto', 'Kontonummer ohne Kostenstelle'],
                    'name' => ['Bezeichnung', 'Budget bzw. Übersicht'],
                ],
            ],
            'workbook_templates' => [
                'table' => ['Original-Arbeitsmappe aus dem Import, Vorlage für den Export', 'Organisation', 'Import'],
                'columns' => [
                    'template_type' => ['Art', 'Import (erkannt)', TemplateType::class],
                    'original_name' => ['Dateiname', 'Upload'],
                    'storage_path' => ['Ablage', 'private Ablage'],
                    'sha256' => ['Prüfsumme', 'Import'],
                    'size_bytes' => ['Grösse', 'Import'],
                    'findings' => ['Prüfung', 'Plausibilitätsprüfung beim Import (Abbild)'],
                ],
            ],
            'budgets' => [
                'table' => ['Budget eines Jahres', 'Organisation', 'Import'],
                'columns' => [
                    'year' => ['Jahr', 'Zeile 1 «Budget JJJJ»'],
                    'title' => ['Titel', 'Import'],
                    'workbook_template_id' => ['Vorlage', 'Verweis auf workbook_templates'],
                    'status' => ['Stand', 'Budget', BudgetStatus::class],
                    'decided_on' => ['Beschluss vom', 'Beschluss erfassen'],
                    'decided_by' => ['Organ, z. B. Gemeindeversammlung', 'Beschluss erfassen'],
                    'decision_ref' => ['Beschlussnummer', 'Beschluss erfassen'],
                ],
            ],
            'budget_positions' => [
                'table' => ['Budgetposition eines Sachkontos (Zeile der Hilfstabelle)', 'Organisation', 'Import, Bearbeitung «Budget»'],
                'columns' => [
                    'budget_id' => ['Budget', 'Verweis auf budgets'],
                    'account_id' => ['Konto', 'Verweis auf accounts'],
                    'position' => ['Position', 'Reihenfolge im Konto'],
                    'label' => ['Bezeichnung', 'Hilfstabelle Spalte B'],
                    'remark' => ['Bemerkung', 'Hilfstabelle'],
                    'detail' => ['Zusatz', 'Hilfstabelle (Spalte nach Bemerkung)'],
                    'quantity_milli' => ['Menge (Tausendstel)', 'Hilfstabelle «Menge»'],
                    'unit_cost_cents' => ['Kosten (Rappen)', 'Hilfstabelle «Kosten»'],
                    'factor_ppm' => ['Faktor (Millionstel)', 'Hilfstabelle «Faktor»'],
                    'calculated_fields' => ['Berechnete Felder', 'Felder mit Formel in der Vorlage (gesperrt)'],
                ],
            ],
            'budget_position_amounts' => [
                'table' => ['Betrag einer Position für eine Kostenstelle', 'Organisation', 'Import, Bearbeitung «Budget»'],
                'columns' => [
                    'budget_position_id' => ['Position', 'Verweis auf budget_positions'],
                    'cost_center_id' => ['Kostenstelle', 'Verweis auf cost_centers'],
                    'amount_cents' => ['Budget (Rappen)', 'Kostenstellenblatt, Spalte «JJJJ Budget»'],
                    'share_ppm' => ['Anteil (Millionstel)', 'Hilfstabelle (Anteil je Kostenstelle)'],
                    'calculated_fields' => ['Berechnete Felder', 'Formel in der Vorlage'],
                ],
            ],
            'budget_position_values' => [
                'table' => ['Vergleichswert früherer Jahre (Budget oder Rechnung)', 'Organisation', 'Import'],
                'columns' => [
                    'budget_position_amount_id' => ['Betrag', 'Verweis auf budget_position_amounts'],
                    'year' => ['Jahr', 'Zeile 1 der Spalte'],
                    'value_type' => ['Art', 'Zeile 2 der Spalte', ValueType::class],
                    'amount_cents' => ['Betrag (Rappen)', 'Import'],
                ],
            ],
            'ledgers' => [
                'table' => ['Rechnungskontrolle eines Kalenderjahres', 'Organisation', 'Import, «Neues Jahr»'],
                'columns' => [
                    'year' => ['Jahr', 'Übersicht (Jahresanfang) bzw. «KJ JJJJ»'],
                    'title' => ['Titel', 'Import'],
                    'workbook_template_id' => ['Vorlage', 'Verweis auf workbook_templates'],
                ],
            ],
            'ledger_accounts' => [
                'table' => ['Konto der Rechnungskontrolle (Kostenstelle × Sachkonto, ein Blatt)', 'Organisation', 'Import, «Neues Jahr»'],
                'columns' => [
                    'ledger_id' => ['Rechnungskontrolle', 'Verweis auf ledgers'],
                    'cost_center_id' => ['Kostenstelle', 'Verweis'],
                    'account_id' => ['Konto', 'Verweis'],
                    'title' => ['Titel', 'Blatt, Zelle A4'],
                    'overview_label' => ['Name in der Übersicht', 'Übersicht Spalte «Name»'],
                    'budget_cents' => ['Budget (Rappen)', 'Blatt «Budget» bzw. Budget übernehmen'],
                    'overrun_reason' => ['Begründung der Kreditüberschreitung', 'Konto'],
                ],
            ],
            'invoices' => [
                'table' => ['Rechnung (Beleg) auf einem Konto', 'Organisation', 'Import, Erfassung «Rechnungskontrolle»'],
                'columns' => [
                    'ledger_account_id' => ['Konto', 'Verweis auf ledger_accounts'],
                    'invoiced_on' => ['Datum', 'Spalte «Datum»'],
                    'supplier' => ['Lieferant', 'Spalte «Lieferant»'],
                    'invoice_number' => ['Rechnungsnummer', 'Spalte «Rechnungsnummer»'],
                    'product' => ['Produkt', 'Spalte «Produkt» (kann Namen enthalten)'],
                    'amount_cents' => ['effektive Kosten (Rappen)', 'Spalte «effektive Kosten»'],
                    'planned_cents' => ['geplante Kosten (Rappen)', 'Spalte «geplante Kosten»'],
                    'is_credit_card' => ['Kreditkarte', 'Spalte «Kreditkarte» (X)'],
                    'initials' => ['Kürzel', 'Spalte «Kürzel»'],
                    'decision' => ['Beschluss oder Antrag', 'Spalte'],
                    'note' => ['Bemerkung', 'Spalte «Bemerkung»'],
                    'inventory_ref' => ['Inventar', 'Spalte «PICTS»'],
                    'receipt_name' => ['Beleg', 'Spalte «Link zum Beleg» (Text)'],
                    'receipt_url' => ['Link zum Beleg', 'Hyperlink der Zelle'],
                    'split_group_id' => ['Aufgeteilte Rechnung', 'gleiche Kennung für alle Teile'],
                    'sort_order' => ['Reihenfolge', 'Zeile im Blatt'],
                    'receipt_id' => ['Beleg (PDF)', 'Verweis auf receipts, beim Löschen des Belegs leer'],
                    'commitment_credit_id' => ['Verpflichtungskredit', 'Verweis auf commitment_credits (Vorhaben über mehrere Jahre)'],
                ],
            ],
            'receipts' => [
                'table' => ['Beleg als PDF in der privaten Ablage (finance/belege/<Organisation>/<Jahr>/); eine oder mehrere Rechnungen verweisen darauf (aufgeteilte Rechnung)', 'Organisation', 'Upload «Rechnung erfassen/bearbeiten». Unveränderlich; ohne Rechnung wird der Beleg samt Datei gelöscht.'],
                'columns' => [
                    'file_name' => ['Dateiname', '«JJJJ-MM-TT_Lieferant_Produkt.pdf», für Anzeige und Download'],
                    'original_name' => ['Name beim Hochladen', 'Upload'],
                    'storage_path' => ['Ablage', 'private Ablage, nie öffentlich'],
                    'mime_type' => ['Dateiart', 'nur application/pdf (Prüfung der Signatur «%PDF-»)'],
                    'size_bytes' => ['Grösse', 'Upload'],
                    'sha256' => ['Prüfsumme', 'gleiche Datei wird nur einmal abgelegt'],
                ],
            ],
            'budget_account_notes' => [
                'table' => ['Begründung einer Abweichung vom Vorjahresbudget, je Budget und Sachkonto', 'Organisation', 'Budget'],
                'columns' => [
                    'budget_id' => ['Budget', 'Verweis auf budgets'],
                    'account_id' => ['Konto', 'Verweis auf accounts'],
                    'reason' => ['Begründung', 'Eingabe'],
                ],
            ],
            'supplementary_credits' => [
                'table' => ['Nachtragskredit zu einem Konto (Gemeindegesetz § 115)', 'Organisation', 'Konto'],
                'columns' => [
                    'ledger_account_id' => ['Konto', 'Verweis auf ledger_accounts'],
                    'amount_cents' => ['Betrag (Rappen), grösser als 0', 'Eingabe'],
                    'decided_on' => ['Beschluss vom', 'Eingabe'],
                    'decided_by' => ['Organ', 'Eingabe'],
                    'decision_ref' => ['Beschlussnummer', 'Eingabe'],
                    'reason' => ['Begründung', 'Eingabe'],
                ],
            ],
            'commitment_credits' => [
                'table' => ['Verpflichtungskredit für ein Vorhaben über mehrere Jahre (Gemeindegesetz §§ 106–112)', 'Organisation', 'Verpflichtungskredite'],
                'columns' => [
                    'number' => ['Nummer, je Organisation eindeutig', 'Eingabe'],
                    'name' => ['Bezeichnung', 'Eingabe'],
                    'credit_type' => ['Art', 'Eingabe', ['object' => 'Objektkredit', 'framework' => 'Rahmenkredit']],
                    'expense_kind' => ['Ausgabe', 'Eingabe', ['new' => 'Neue Ausgabe', 'tied' => 'Gebundene Ausgabe']],
                    'gross_cents' => ['Kredit brutto (Rappen)', 'Beschluss'],
                    'contributions_cents' => ['Zugesicherte Beiträge Dritter (Rappen)', 'Beschluss'],
                    'prior_expense_cents' => ['Ausgaben vor der Erfassung im Modul (Rappen)', 'Eingabe'],
                    'prior_income_cents' => ['Einnahmen vor der Erfassung im Modul (Rappen)', 'Eingabe'],
                    'decided_on' => ['Beschluss vom', 'Eingabe'],
                    'decided_by' => ['Organ', 'Eingabe'],
                    'decision_ref' => ['Beschlussnummer', 'Eingabe'],
                    'note' => ['Bemerkung', 'Eingabe'],
                    'status' => ['Stand', 'Abrechnung', ['open' => 'Offen', 'settled' => 'Abgerechnet']],
                    'settled_on' => ['Abgerechnet am', 'Abrechnung'],
                    'accepted_on' => ['Abgenommen am', 'Abrechnung'],
                    'accepted_by' => ['Abgenommen durch (Organ)', 'Abrechnung'],
                    'settlement_reason' => ['Begründung der Abweichung', 'Abrechnung'],
                ],
            ],
            'commitment_supplements' => [
                'table' => ['Zusatzkredit zu einem Verpflichtungskredit (Gemeindegesetz §§ 108–109)', 'Organisation', 'Verpflichtungskredite'],
                'columns' => [
                    'commitment_credit_id' => ['Verpflichtungskredit', 'Verweis auf commitment_credits'],
                    'amount_cents' => ['Betrag (Rappen), grösser als 0', 'Eingabe'],
                    'decided_on' => ['Beschluss vom', 'Eingabe'],
                    'decided_by' => ['Organ', 'Eingabe'],
                    'decision_ref' => ['Beschlussnummer', 'Eingabe'],
                    'reason' => ['Begründung', 'Eingabe'],
                ],
            ],
            'statements' => [
                'table' => ['Budget oder Jahresrechnung der ganzen Schulgemeinde, je Art und Jahr eines', 'Organisation', 'Import aus PDF'],
                'columns' => [
                    'kind' => ['Art', 'Import', StatementKind::class],
                    'year' => ['Jahr', 'Import'],
                    'entity' => ['Name der Gemeinde', 'Import'],
                    'original_name' => ['Dateiname', 'Import'],
                    'storage_path' => ['Ablage des Originals', 'Import'],
                    'sha256' => ['Prüfsumme', 'Import'],
                    'size_bytes' => ['Grösse', 'Import'],
                    'page_map' => ['Ansicht und gedruckte Seitenzahl je Seite des Originals', 'Import, für die Ausgabe des ganzen Dokuments'],
                    'findings' => ['Ergebnis der Prüfung', 'Import'],
                    'checks_passed' => ['Anzahl übereinstimmender Totale', 'Import'],
                    'closing_institution' => ['Institution der Abschlusskonten', 'Import'],
                    'closing_function' => ['Funktion der Abschlusskonten', 'Import'],
                    'edited_at' => ['Letzte Abweichung vom Original', 'Bearbeitung'],
                ],
            ],
            'statement_codes' => [
                'table' => ['Bezeichnungen der Gliederungen eines Abschlusses', 'Organisation', 'Import, neue Zeilen'],
                'columns' => [
                    'statement_id' => ['Abschluss', 'Verweis auf statements'],
                    'scheme' => ['Gliederung', 'Import', ['institution' => 'Institution', 'function' => 'Funktion', 'dimension' => 'Dimension', 'account' => 'Sachkonto', 'project' => 'Vorhaben', 'balance' => 'Bilanzkonto']],
                    'code' => ['Nummer; Dimension als «Institution/Nummer»', 'Import'],
                    'name' => ['Bezeichnung', 'Import'],
                ],
            ],
            'statement_lines' => [
                'table' => ['Einzelbeträge eines Abschlusses; Totale werden immer gerechnet', 'Organisation', 'Import, Bearbeitung'],
                'columns' => [
                    'statement_id' => ['Abschluss', 'Verweis auf statements'],
                    'section' => ['Teil', 'Import', [
                        'er' => 'Erfolgsrechnung', 'ir_vv' => 'Investitionen Verwaltungsvermögen', 'ir_fv' => 'Investitionen Finanzvermögen',
                        'balance' => 'Bilanz', 'er_dim' => 'Erfolgsrechnung je Dimension', 'ir_vv_dim' => 'Investitionen je Dimension',
                    ]],
                    'institution_code' => ['Institution', 'Import'],
                    'function_code' => ['Funktion', 'aus den Beträgen abgeleitet'],
                    'dimension_code' => ['Dimension', 'Import'],
                    'account_code' => ['Sachkonto bzw. Bilanzkonto', 'Import'],
                    'project_code' => ['Vorhaben', 'Import'],
                    'current_cents' => ['Betrag des Jahres (Rappen); Bilanz: Ende des Jahres', 'Import, Bearbeitung'],
                    'compare_cents' => ['Vergleich: Vorjahresbudget bzw. Budget (Rappen); Bilanz: Anfang des Jahres', 'Import, Bearbeitung'],
                    'prior_cents' => ['Frühere Rechnung (Rappen)', 'Import, Bearbeitung'],
                    'note' => ['Begründung der Abweichung', 'Import, Bearbeitung'],
                ],
            ],
            'statement_inputs' => [
                'table' => ['Angaben zu einem Abschluss, die in keiner Einzelzeile stehen', 'Organisation', 'Import, Bearbeitung'],
                'columns' => [
                    'statement_id' => ['Abschluss', 'Verweis auf statements'],
                    'key' => ['Angabe, z. B. population Einwohnerzahl, tax_rate Steuerfuss, cash_… Zeile der Geldflussrechnung', 'Import'],
                    'current_value' => ['Wert des Jahres in Hundertsteln', 'Import, Bearbeitung'],
                    'compare_value' => ['Vergleichswert in Hundertsteln', 'Import, Bearbeitung'],
                    'prior_value' => ['Vorjahr in Hundertsteln', 'Import, Bearbeitung'],
                ],
            ],
        ];
    }
}
