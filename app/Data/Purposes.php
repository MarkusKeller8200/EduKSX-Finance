<?php

namespace App\Data;

/**
 * Zweck je Tabelle (DB-Standard B9): Zweck, Rechtsgrundlage, Geltungsbereich, Betroffene, Empfänger, Löschfrist.
 * Grundlage für docs/DATENSCHUTZ-VERZEICHNIS.md. Arbeitshilfe, keine Rechtsberatung; Fristen in eckigen Klammern
 * bestätigt die Schule.
 */
final class Purposes
{
    /**
     * @var array<string, array{purpose: string, basis: string, scope: string, subjects: string, recipients: string, retention: string, tables: list<string>}>
     */
    public const MAP = [
        'finance' => [
            'purpose' => 'Budget planen und Rechnungen der Fachstelle kontrollieren (Budgeteingabe, Rechnungskontrolle, Excel-Austausch mit der Schulverwaltung); Budget und Jahresrechnung der Schulgemeinde einlesen, bearbeiten und ausgeben',
            'basis' => 'Finanzhaushalt der Schulgemeinde (Gemeindegesetz Kanton Zürich, Rechnungslegung HRM2); Auftrag der Schulpflege an die Fachstelle',
            'scope' => 'Organisation',
            'subjects' => 'Lieferanten; in Freitexten Lehrpersonen und Mitarbeitende (Empfänger von Lizenzen, Lehrmitteln); im Budget Stellen mit Lohnanteilen; im PDF von Budget und Jahresrechnung unterzeichnende Behördenmitglieder',
            'recipients' => 'Fachstelle, Schulverwaltung (Finanzen), Schulpflege; Revisionsstelle auf Anfrage',
            'retention' => '[10 Jahre] nach Abschluss des Rechnungsjahres (Aufbewahrung Buchungsbelege), danach löschen oder dem Archiv anbieten',
            'tables' => [
                'cost_centers', 'accounts', 'workbook_templates', 'budgets', 'budget_positions', 'budget_position_amounts',
                'budget_position_values', 'budget_account_notes', 'ledgers', 'ledger_accounts', 'invoices', 'receipts',
                'supplementary_credits', 'commitment_credits', 'commitment_supplements',
                'statements', 'statement_codes', 'statement_lines', 'statement_inputs',
            ],
        ],
        'accounts' => [
            'purpose' => 'Konten, Anmeldung und Rechte der Personen, die das Modul nutzen',
            'basis' => 'Arbeitsverhältnis bzw. Auftrag; Zugang nur für berechtigte Personen',
            'scope' => 'Organisation',
            'subjects' => 'Mitarbeitende der Fachstelle und Schulverwaltung',
            'recipients' => 'Verwaltung des Moduls',
            'retention' => 'bis zum Austritt; Sitzungen nach Ablauf (höchstens 8 Stunden Leerlauf)',
            'tables' => ['organizations', 'users', 'user_roles', 'sessions'],
        ],
        'history' => [
            'purpose' => 'Nachvollziehbarkeit von Änderungen (wer, wann, was)',
            'basis' => 'Pflicht zur Informationssicherheit und Nachvollziehbarkeit (ISDS)',
            'scope' => 'Organisation',
            'subjects' => 'Personen, die etwas ändern',
            'recipients' => 'Verwaltung des Moduls',
            'retention' => '[10 Jahre] wie die Daten; personenbezogene Werte nie gespeichert (nur «geändert»)',
            'tables' => ['data_changes'],
        ],
        'security_log' => [
            'purpose' => 'Informationssicherheit: Anmeldungen, zweiter Faktor und Änderungen an Konten nachvollziehen; keine Verhaltenskontrolle',
            'basis' => 'Pflicht zur Informationssicherheit (§ 7 IDG)',
            'scope' => 'Organisation',
            'subjects' => 'Personen mit Konto',
            'recipients' => 'Verwaltung des Moduls',
            'retention' => '[1 Jahr], Änderungen an Rechten [5 Jahre]; danach leere Hülle in der Prüfkette',
            'tables' => ['security_events', 'security_holds', 'security_hold_entries', 'security_hold_requests', 'security_target_ends'],
        ],
        'operation' => [
            'purpose' => 'Betrieb: Einstellungen des Moduls',
            'basis' => 'Betrieb der Anwendung',
            'scope' => 'Plattform/intern',
            'subjects' => 'keine (Kontaktangaben der Schule im Impressum)',
            'recipients' => 'Verwaltung des Moduls; Impressum öffentlich',
            'retention' => 'bis zur nächsten Änderung',
            'tables' => ['settings'],
        ],
    ];

    /** @return list<string> */
    public static function tables(): array
    {
        $tables = [];
        foreach (self::MAP as $purpose) {
            array_push($tables, ...$purpose['tables']);
        }

        return $tables;
    }
}
