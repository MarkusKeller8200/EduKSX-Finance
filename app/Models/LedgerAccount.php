<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Konto in der Rechnungskontrolle: Kostenstelle × Sachkonto mit Budget des Jahres (ein Blatt der Abrechnung).
 *
 * @property string $id
 * @property string $ledger_id
 * @property string $cost_center_id
 * @property string $account_id
 * @property string $title
 * @property string|null $overview_label
 * @property int|null $budget_cents
 * @property string|null $overrun_reason Begründung einer Kreditüberschreitung (Gemeindegesetz §116)
 * @property-read CostCenter $costCenter
 * @property-read Account $account
 * @property-read Ledger $ledger
 */
class LedgerAccount extends FinanceModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return parent::casts() + ['budget_cents' => 'integer'];
    }

    /** @return BelongsTo<Ledger, $this> */
    public function ledger(): BelongsTo
    {
        return $this->belongsTo(Ledger::class);
    }

    /** @return BelongsTo<CostCenter, $this> */
    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderBy('sort_order')->orderBy('invoiced_on');
    }

    /**
     * Rechnungen ohne Sortierung (für Summen und Zähler)
     *
     * @return HasMany<Invoice, $this>
     */
    public function invoiceRecords(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return HasMany<SupplementaryCredit, $this> */
    public function supplementaryCredits(): HasMany
    {
        return $this->hasMany(SupplementaryCredit::class);
    }

    /** Vollständige Kontonummer, z. B. 1130.3104.00 */
    public function number(): string
    {
        return $this->costCenter->code.'.'.$this->account->code;
    }

    /** Blattname in der Abrechnung, z. B. 1130.3104 */
    public function sheetName(): string
    {
        return $this->costCenter->code.'.'.$this->account->nature();
    }
}
