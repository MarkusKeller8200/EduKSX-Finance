<?php

namespace App\Data;

/**
 * Datenklasse je Spalte (DB-Standard B2) für alle Tabellen des Moduls. Beschreibungen: docs/DATENMODELL.md.
 * Freitexte (Produkt, Bemerkung, Bezeichnungen, Beleg-Namen) können Namen von Lehrpersonen enthalten und gelten
 * darum als personenbezogen: In der Historie steht nur «geändert», kein Wert.
 */
final class DataModel
{
    private const AUDIT = [
        'id' => 'internal', 'organization_id' => 'internal', 'created_at' => 'internal', 'created_by_id' => 'internal',
        'updated_at' => 'internal', 'updated_by_id' => 'internal', 'lock_version' => 'internal',
    ];

    /** @return array<string, array<string, string>> */
    public static function classes(): array
    {
        return [
            'organizations' => self::AUDIT + ['name' => 'internal', 'platform_id' => 'internal'],
            'users' => self::AUDIT + [
                'name' => 'personal', 'email' => 'personal', 'password' => 'secret', 'remember_token' => 'secret',
                'last_login_at' => 'personal', 'two_factor_secret' => 'secret', 'two_factor_recovery_codes' => 'secret',
                'two_factor_confirmed_at' => 'internal', 'two_factor_last_step' => 'internal', 'disabled_at' => 'internal',
                'one_time_password_at' => 'internal',
            ],
            'user_roles' => ['id' => 'internal', 'user_id' => 'internal', 'role' => 'internal', 'created_at' => 'internal', 'created_by_id' => 'internal'],
            'sessions' => [
                'id' => 'secret', 'user_id' => 'internal', 'ip_address' => 'personal', 'user_agent' => 'personal',
                'payload' => 'secret', 'last_activity' => 'internal',
            ],
            'cost_centers' => self::AUDIT + ['code' => 'internal', 'name' => 'internal', 'short_name' => 'internal', 'location' => 'internal', 'sort_order' => 'internal', 'function_code' => 'internal'],
            'accounts' => self::AUDIT + ['code' => 'internal', 'name' => 'internal'],
            'workbook_templates' => array_diff_key(self::AUDIT, ['lock_version' => 1]) + [
                'template_type' => 'internal', 'original_name' => 'internal', 'storage_path' => 'internal', 'sha256' => 'internal',
                'size_bytes' => 'internal', 'findings' => 'internal',
            ],
            'budgets' => self::AUDIT + [
                'year' => 'internal', 'title' => 'internal', 'workbook_template_id' => 'internal', 'status' => 'internal',
                'decided_on' => 'internal', 'decided_by' => 'internal', 'decision_ref' => 'internal',
            ],
            'budget_account_notes' => self::AUDIT + ['budget_id' => 'internal', 'account_id' => 'internal', 'reason' => 'personal'],
            'budget_positions' => self::AUDIT + [
                'budget_id' => 'internal', 'account_id' => 'internal', 'position' => 'internal', 'label' => 'personal',
                'remark' => 'personal', 'detail' => 'personal', 'quantity_milli' => 'internal', 'unit_cost_cents' => 'internal',
                'factor_ppm' => 'internal', 'calculated_fields' => 'internal',
            ],
            'budget_position_amounts' => self::AUDIT + [
                'budget_position_id' => 'internal', 'cost_center_id' => 'internal', 'amount_cents' => 'internal',
                'share_ppm' => 'internal', 'calculated_fields' => 'internal',
            ],
            'budget_position_values' => self::AUDIT + [
                'budget_position_amount_id' => 'internal', 'year' => 'internal', 'value_type' => 'internal', 'amount_cents' => 'internal',
            ],
            'ledgers' => self::AUDIT + ['year' => 'internal', 'title' => 'internal', 'workbook_template_id' => 'internal'],
            'ledger_accounts' => self::AUDIT + [
                'ledger_id' => 'internal', 'cost_center_id' => 'internal', 'account_id' => 'internal', 'title' => 'internal',
                'overview_label' => 'internal', 'budget_cents' => 'internal', 'overrun_reason' => 'personal',
            ],
            'supplementary_credits' => self::AUDIT + [
                'ledger_account_id' => 'internal', 'amount_cents' => 'internal', 'decided_on' => 'internal',
                'decided_by' => 'internal', 'decision_ref' => 'internal', 'reason' => 'personal',
            ],
            'commitment_credits' => self::AUDIT + [
                'number' => 'internal', 'name' => 'internal', 'credit_type' => 'internal', 'expense_kind' => 'internal',
                'gross_cents' => 'internal', 'contributions_cents' => 'internal', 'prior_expense_cents' => 'internal',
                'prior_income_cents' => 'internal', 'decided_on' => 'internal', 'decided_by' => 'internal',
                'decision_ref' => 'internal', 'note' => 'personal', 'status' => 'internal', 'settled_on' => 'internal',
                'accepted_on' => 'internal', 'accepted_by' => 'internal', 'settlement_reason' => 'personal',
            ],
            'commitment_supplements' => self::AUDIT + [
                'commitment_credit_id' => 'internal', 'amount_cents' => 'internal', 'decided_on' => 'internal',
                'decided_by' => 'internal', 'decision_ref' => 'internal', 'reason' => 'personal',
            ],
            'invoices' => self::AUDIT + [
                'ledger_account_id' => 'internal', 'invoiced_on' => 'internal', 'supplier' => 'internal',
                'invoice_number' => 'internal', 'product' => 'personal', 'amount_cents' => 'internal', 'planned_cents' => 'internal',
                'is_credit_card' => 'internal', 'initials' => 'personal', 'decision' => 'internal', 'note' => 'personal',
                'inventory_ref' => 'internal', 'receipt_name' => 'personal', 'receipt_url' => 'personal',
                'split_group_id' => 'internal', 'sort_order' => 'internal', 'receipt_id' => 'internal',
                'commitment_credit_id' => 'internal',
            ],
            'statements' => self::AUDIT + [
                'kind' => 'internal', 'year' => 'internal', 'entity' => 'internal', 'original_name' => 'internal', 'storage_path' => 'internal',
                'sha256' => 'internal', 'size_bytes' => 'internal', 'page_map' => 'internal', 'findings' => 'internal', 'checks_passed' => 'internal',
                'closing_institution' => 'internal', 'closing_function' => 'internal', 'edited_at' => 'internal',
            ],
            'statement_codes' => self::AUDIT + ['statement_id' => 'internal', 'scheme' => 'internal', 'code' => 'internal', 'name' => 'internal'],
            'statement_inputs' => self::AUDIT + ['statement_id' => 'internal', 'key' => 'internal', 'current_value' => 'internal', 'compare_value' => 'internal', 'prior_value' => 'internal'],
            'statement_lines' => self::AUDIT + [
                'statement_id' => 'internal', 'section' => 'internal', 'institution_code' => 'internal', 'function_code' => 'internal',
                'dimension_code' => 'internal', 'account_code' => 'internal', 'project_code' => 'internal', 'current_cents' => 'internal',
                'compare_cents' => 'internal', 'prior_cents' => 'internal', 'note' => 'personal',
            ],
            'receipts' => [
                'id' => 'internal', 'organization_id' => 'internal', 'file_name' => 'personal', 'original_name' => 'personal',
                'storage_path' => 'internal', 'mime_type' => 'internal', 'size_bytes' => 'internal', 'sha256' => 'internal',
                'created_at' => 'internal', 'created_by_id' => 'internal', 'updated_at' => 'internal', 'updated_by_id' => 'internal',
            ],
        ];
    }
}
