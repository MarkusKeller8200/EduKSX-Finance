import { LucideIcon } from 'lucide-react';

export interface User {
    id: string;
    name: string;
    email: string;
    avatar?: string;
}

export interface Auth {
    user: User;
    can: { write: boolean; import: boolean };
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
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
    auth: Auth;
    flash: { success?: string | null; error?: string | null; import?: ImportResult | null };
    [key: string]: unknown;
}

export interface YearRef {
    id: string;
    year: number;
    title: string;
}

export interface SummaryAccount {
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
}

export interface Summary {
    groups: SummaryGroup[];
    totals: { budget_cents: number; effective_cents: number; planned_cents: number; rest_cents: number; usage: number | null };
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
    lock_version: number;
}
