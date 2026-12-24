export interface Auth {
    user: { id: string; name: string; email: string; organization?: string | null } | null;
    can: { write: boolean; import: boolean; credits: boolean; admin: boolean };
}

export interface Finding {
    level: 'warning' | 'info';
    sheet: string;
    cell: string | null;
    message: string;
}

export interface ImportResult {
    type: string;
    year: number;
    url: string;
    counts: Record<string, number>;
    findings: Finding[];
}

export interface SharedData {
    name: string;
    version: string;
    build: string | null;
    auth: Auth;
    years: { ledgers: { id: string; year: number }[]; budgets: { id: string; year: number }[]; statements: { id: string; label: string }[] };
    links: { source: string; issues: string; pages: string; support: string };
    flash: { success?: string | null; error?: string | null; import?: ImportResult | null };
    [key: string]: unknown;
}

export interface YearRef {
    id: string;
    year: number;
    title: string;
}

/** Stand der Kreditkontrolle, siehe app/Enums/CreditState.php */
export type CreditState = 'ok' | 'warning' | 'over' | 'unfunded' | 'income';

export interface SummaryAccount {
    supplement_cents: number;
    credit_cents: number;
    open_cents: number;
    available_cents: number;
    state: CreditState;
    state_label: string;
    overrun_reason: string | null;
    account_group: string;
    account_group_name: string;
    id: string;
    number: string;
    name: string;
    title: string;
    budget_cents: number | null;
    effective_cents: number;
    planned_cents: number;
    rest_cents: number;
    usage: number | null;
    invoice_count: number;
}

export interface SummaryGroup {
    cost_center: { id: string; code: string; name: string; short_name: string; location: string | null };
    accounts: SummaryAccount[];
    budget_cents: number;
    effective_cents: number;
    planned_cents: number;
    rest_cents: number;
    supplement_cents: number;
    open_cents: number;
    available_cents: number;
}

export interface Summary {
    groups: SummaryGroup[];
    income: { budget_cents: number; effective_cents: number } | null;
    totals: {
        budget_cents: number;
        effective_cents: number;
        planned_cents: number;
        rest_cents: number;
        usage: number | null;
        supplement_cents: number;
        credit_cents: number;
        open_cents: number;
        available_cents: number;
    };
    forecast: {
        as_of: string;
        days_elapsed: number;
        days_in_year: number;
        budget_per_day_cents: number;
        spent_per_day_cents: number;
        remaining_per_day_cents: number;
        projected_cents: number;
        projected_saving_cents: number;
    };
}

export interface Invoice {
    id: string;
    ledger_account_id: string;
    invoiced_on: string | null;
    supplier: string | null;
    invoice_number: string | null;
    product: string | null;
    amount_cents: number | null;
    planned_cents: number | null;
    is_credit_card: boolean;
    initials: string | null;
    decision: string | null;
    note: string | null;
    inventory_ref: string | null;
    receipt_name: string | null;
    receipt_url: string | null;
    receipt: { id: string; file_name: string; size_bytes: number; url: string } | null;
    split_group_id: string | null;
    commitment_credit_id: string | null;
    hint: string | null;
    lock_version: number;
}

export interface DecidedCredit {
    id: string;
    amount_cents: number;
    decided_on: string;
    decided_by: string;
    decision_ref: string | null;
    reason: string;
    lock_version: number;
}

export interface Commitment {
    id: string;
    number: string;
    name: string;
    credit_type: 'object' | 'framework';
    expense_kind: 'new' | 'tied';
    gross_cents: number;
    contributions_cents: number;
    prior_expense_cents: number;
    prior_income_cents: number;
    decided_on: string;
    decided_by: string;
    decision_ref: string | null;
    note: string | null;
    status: 'open' | 'settled';
    settled_on: string | null;
    accepted_on: string | null;
    accepted_by: string | null;
    settlement_reason: string | null;
    lock_version: number;
}

export interface CommitmentControl {
    supplements_cents: number;
    limit_cents: number;
    net_limit_cents: number;
    expense_cents: number;
    income_cents: number;
    net_expense_cents: number;
    open_cents: number;
    available_cents: number;
    usage: number | null;
    state: CreditState;
    state_label: string;
    years: { year: number; expense_cents: number; income_cents: number; open_cents: number }[];
}
