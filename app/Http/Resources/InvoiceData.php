<?php

namespace App\Http\Resources;

use App\Models\Invoice;

/** Rechnung als Daten für Oberfläche und API (Beträge in Rappen, Datum ISO 8601). */
final class InvoiceData
{
    /** @return array<string, mixed> */
    public static function make(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'ledger_account_id' => $invoice->ledger_account_id,
            'invoiced_on' => $invoice->invoiced_on?->toDateString(),
            'supplier' => $invoice->supplier,
            'invoice_number' => $invoice->invoice_number,
            'product' => $invoice->product,
            'amount_cents' => $invoice->amount_cents,
            'planned_cents' => $invoice->planned_cents,
            'is_credit_card' => $invoice->is_credit_card,
            'initials' => $invoice->initials,
            'decision' => $invoice->decision,
            'note' => $invoice->note,
            'inventory_ref' => $invoice->inventory_ref,
            'receipt_name' => $invoice->receipt_name,
            'receipt_url' => $invoice->receipt_url,
            'receipt' => $invoice->receipt === null ? null : [
                'id' => $invoice->receipt->id,
                'file_name' => $invoice->receipt->file_name,
                'size_bytes' => $invoice->receipt->size_bytes,
                'url' => $invoice->receipt->url(),
            ],
            'commitment_credit_id' => $invoice->commitment_credit_id,
            'split_group_id' => $invoice->split_group_id,
            'lock_version' => $invoice->lock_version,
        ];
    }
}
