<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Rechnung (Beleg) auf einem Konto der Rechnungskontrolle.
 *
 * @property string $id
 * @property string $ledger_account_id
 * @property Carbon|null $invoiced_on
 * @property string|null $supplier
 * @property string|null $invoice_number
 * @property string|null $product
 * @property int|null $amount_cents
 * @property int|null $planned_cents
 * @property bool $is_credit_card
 * @property string|null $initials
 * @property string|null $decision
 * @property string|null $note
 * @property string|null $inventory_ref
 * @property string|null $receipt_name
 * @property string|null $receipt_url
 * @property string|null $split_group_id
 * @property string|null $receipt_id
 * @property-read Receipt|null $receipt
 * @property string|null $commitment_credit_id
 * @property-read CommitmentCredit|null $commitmentCredit
 * @property int $sort_order
 * @property-read LedgerAccount $ledgerAccount
 */
class Invoice extends FinanceModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return parent::casts() + [
            'invoiced_on' => 'date', 'amount_cents' => 'integer', 'planned_cents' => 'integer',
            'is_credit_card' => 'boolean', 'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Receipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    /** @return BelongsTo<CommitmentCredit, $this> */
    public function commitmentCredit(): BelongsTo
    {
        return $this->belongsTo(CommitmentCredit::class);
    }

    /** Offene Verpflichtung: bestellt bzw. geplant, aber noch ohne Rechnungsbetrag */
    public function openCents(): int
    {
        return $this->amount_cents === null ? (int) $this->planned_cents : 0;
    }

    /** Link zum Beleg: abgelegtes PDF im Modul, sonst der eingetragene Link (z. B. SharePoint) */
    public function receiptLink(): ?string
    {
        return $this->receipt !== null ? $this->receipt->url() : $this->receipt_url;
    }

    /** @return BelongsTo<LedgerAccount, $this> */
    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class);
    }
}
