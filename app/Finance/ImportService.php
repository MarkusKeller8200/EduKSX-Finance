<?php

namespace App\Finance;

use App\Enums\BudgetStatus;
use App\Enums\TemplateType;
use App\Finance\Excel\BudgetLayout;
use App\Finance\Excel\Finding;
use App\Finance\Excel\LedgerLayout;
use App\Models\Account;
use App\Models\Budget;
use App\Models\BudgetPosition;
use App\Models\BudgetPositionAmount;
use App\Models\BudgetPositionValue;
use App\Models\CostCenter;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Models\SupplementaryCredit;
use App\Models\WorkbookTemplate;
use App\Support\Money;
use App\Support\Tenant;
use App\Workbook\XlsxWorkbook;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Import einer Budgeteingabe oder Rechnungskontrolle aus Excel. Die Datei wird unverändert als Vorlage gespeichert
 * (für den originalgetreuen Export); die Werte kommen in die Datenbank. Alles in einer Transaktion (A6), Historie
 * mit Quelle «import» (A7).
 */
final class ImportService
{
    /**
     * @return array{type: TemplateType, id: string, year: int, findings: list<array{level: string, sheet: string, cell: string|null, message: string}>, counts: array<string, int>}
     */
    public function import(string $path, string $originalName, bool $replace = false): array
    {
        $workbook = XlsxWorkbook::open($path);
        if (BudgetLayout::looksLike($workbook) && $workbook->hasSheet(BudgetLayout::HELPER_SHEET)) {
            return $this->importBudget($workbook, $path, $originalName, $replace);
        }
        if (LedgerLayout::looksLike($workbook)) {
            return $this->importLedger($workbook, $path, $originalName, $replace);
        }
        if (BudgetLayout::looksLike($workbook)) {
            return $this->importBudget($workbook, $path, $originalName, $replace);
        }
        throw new RuntimeException('Die Datei ist weder eine Budgeteingabe noch eine Rechnungskontrolle.');
    }

    /**
     * @return array{type: TemplateType, id: string, year: int, findings: list<array{level: string, sheet: string, cell: string|null, message: string}>, counts: array<string, int>}
     */
    private function importLedger(XlsxWorkbook $workbook, string $path, string $originalName, bool $replace): array
    {
        $layout = LedgerLayout::read($workbook);
        $year = $layout->year ?? throw new RuntimeException('Das Kalenderjahr ist in der Datei nicht erkennbar (Übersicht oder «KJ JJJJ»).');
        $findings = array_map(fn (Finding $f) => $f->toArray(), $layout->findings);

        return DataChanges::withSource('import', fn () => DB::transaction(function () use ($layout, $year, $path, $originalName, $replace, $findings) {
            $existing = Ledger::query()->where('year', $year)->first();
            if ($existing !== null) {
                if (! $replace) {
                    throw new RuntimeException("Die Rechnungskontrolle {$year} besteht bereits. Zum Ersetzen «bestehende ersetzen» wählen.");
                }
                $this->assertReplaceable($existing);
                $existing->delete();
            }
            $template = $this->storeTemplate($path, $originalName, TemplateType::Ledger, $findings);
            $centers = $this->costCenters($layout->costCenters);
            $ledger = Ledger::query()->create(['year' => $year, 'title' => "Rechnungskontrolle {$year}", 'workbook_template_id' => $template->id]);
            $invoices = 0;
            foreach ($layout->sheets as $sheet) {
                $account = $this->account($sheet['account'], $sheet['overview_label'] ?? $this->accountNameFromTitle($sheet['title']));
                $ledgerAccount = LedgerAccount::query()->create([
                    'ledger_id' => $ledger->id,
                    'cost_center_id' => $centers[$sheet['cost_center']]->id,
                    'account_id' => $account->id,
                    'title' => $sheet['title'] ?? $sheet['sheet'],
                    'overview_label' => $sheet['overview_label'],
                    'budget_cents' => $sheet['budget_cents'],
                ]);
                foreach ($sheet['invoices'] as $row) {
                    Invoice::query()->create([
                        'ledger_account_id' => $ledgerAccount->id,
                        'invoiced_on' => $row['invoiced_on'] ?? null,
                        'supplier' => self::limit($row['supplier'] ?? null, 200),
                        'invoice_number' => self::limit($row['invoice_number'] ?? null, 100),
                        'product' => self::limit($row['product'] ?? null, 500),
                        'amount_cents' => $row['amount_cents'] ?? null,
                        'planned_cents' => $row['planned_cents'] ?? null,
                        'is_credit_card' => (bool) ($row['is_credit_card'] ?? false),
                        'initials' => self::limit($row['initials'] ?? null, 20),
                        'decision' => self::limit($row['decision'] ?? null, 300),
                        'note' => self::limit($row['note'] ?? null, 1000),
                        'inventory_ref' => self::limit($row['inventory_ref'] ?? null, 100),
                        'receipt_name' => self::limit($row['receipt_name'] ?? null, 300),
                        'receipt_url' => self::validUrl($row['receipt_url'] ?? null),
                        'sort_order' => $row['sort_order'],
                    ]);
                    $invoices++;
                }
            }

            return [
                'type' => TemplateType::Ledger, 'id' => $ledger->id, 'year' => $year, 'findings' => $findings,
                'counts' => ['Konten' => count($layout->sheets), 'Rechnungen' => $invoices, 'Kostenstellen' => count($centers)],
            ];
        }));
    }

    /**
     * @return array{type: TemplateType, id: string, year: int, findings: list<array{level: string, sheet: string, cell: string|null, message: string}>, counts: array<string, int>}
     */
    private function importBudget(XlsxWorkbook $workbook, string $path, string $originalName, bool $replace): array
    {
        $layout = BudgetLayout::read($workbook);
        $year = $layout->year ?? throw new RuntimeException('Das Budgetjahr ist in der Datei nicht erkennbar («Budget JJJJ» in Zeile 1).');
        $findings = array_map(fn (Finding $f) => $f->toArray(), $layout->findings);
        $positions = $layout->positions();

        return DataChanges::withSource('import', fn () => DB::transaction(function () use ($layout, $year, $path, $originalName, $replace, $findings, $positions) {
            $existing = Budget::query()->where('year', $year)->first();
            if ($existing !== null) {
                if (! $replace) {
                    throw new RuntimeException("Das Budget {$year} besteht bereits. Zum Ersetzen «bestehende ersetzen» wählen.");
                }
                if ($existing->status !== BudgetStatus::Draft) {
                    throw new RuntimeException("Das Budget {$year} ist nicht mehr im Entwurf (Stand: {$existing->status->label()}) und lässt sich nicht ersetzen.");
                }
                $existing->delete();
            }
            $template = $this->storeTemplate($path, $originalName, TemplateType::Budget, $findings);
            $centerInput = [];
            $order = 0;
            foreach ($layout->units as $unit) {
                $centerInput[$unit['code']] = ['code' => $unit['code'], 'name' => $unit['name'], 'short_name' => null, 'location' => null, 'sort_order' => ++$order];
            }
            $centers = $this->costCenters($centerInput);
            $budget = Budget::query()->create(['year' => $year, 'title' => $layout->title ?? "Budget {$year}", 'workbook_template_id' => $template->id]);
            $accounts = [];
            foreach ($layout->accounts as $code => $name) {
                $accounts[(string) $code] = $this->account((string) $code, $name, true);
            }
            $amountCount = 0;
            foreach ($positions as $row) {
                $accounts[$row['account']] ??= $this->account($row['account'], $row['account']);
                $position = BudgetPosition::query()->create([
                    'budget_id' => $budget->id,
                    'account_id' => $accounts[$row['account']]->id,
                    'position' => $row['position'],
                    'label' => self::limit($row['label'], 300),
                    'remark' => self::limit($row['remark'], 500),
                    'detail' => self::limit($row['detail'], 300),
                    'quantity_milli' => Money::scaled($row['quantity'], 1000),
                    'unit_cost_cents' => Money::cents($row['unit_cost']),
                    'factor_ppm' => Money::scaled($row['factor'], 1_000_000),
                    'calculated_fields' => $row['calculated'] === [] ? null : $row['calculated'],
                ]);
                foreach ($row['amounts'] as $code => $amount) {
                    $positionAmount = BudgetPositionAmount::query()->create([
                        'budget_position_id' => $position->id,
                        'cost_center_id' => $centers[(string) $code]->id,
                        'amount_cents' => Money::cents($amount['amount']),
                        'share_ppm' => Money::scaled($amount['share'], 1_000_000),
                        'calculated_fields' => $amount['calculated'] === [] ? null : $amount['calculated'],
                    ]);
                    $amountCount++;
                    foreach ($amount['values'] as $value) {
                        BudgetPositionValue::query()->create([
                            'budget_position_amount_id' => $positionAmount->id,
                            'year' => $value['year'],
                            'value_type' => $value['type'],
                            'amount_cents' => (int) Money::cents($value['amount']),
                        ]);
                    }
                }
            }

            return [
                'type' => TemplateType::Budget, 'id' => $budget->id, 'year' => $year, 'findings' => $findings,
                'counts' => ['Konten' => count($accounts), 'Positionen' => count($positions), 'Kostenstellen' => count($centers)],
            ];
        }));
    }

    /** Beschlossene Kredite und ihre Zuordnungen stehen nicht im Excel; ein Ersetzen würde sie verlieren. */
    private function assertReplaceable(Ledger $ledger): void
    {
        $accounts = LedgerAccount::query()->where('ledger_id', $ledger->id)->select('id');
        if (SupplementaryCredit::query()->whereIn('ledger_account_id', clone $accounts)->exists()
            || Invoice::query()->whereIn('ledger_account_id', clone $accounts)->whereNotNull('commitment_credit_id')->exists()) {
            throw new RuntimeException("Zur Rechnungskontrolle {$ledger->year} gibt es Nachtrags- oder Verpflichtungskredite. Sie lässt sich nicht aus Excel ersetzen.");
        }
    }

    /**
     * Kostenstellen anlegen oder ergänzen (bestehende Angaben werden nur ergänzt, nicht überschrieben).
     *
     * @param  array<string|int, array{code: string, name?: string, short_name: ?string, location: ?string, sort_order: int}>  $input
     * @return array<string, CostCenter>
     */
    private function costCenters(array $input): array
    {
        $out = [];
        foreach ($input as $data) {
            $code = (string) $data['code'];
            $center = CostCenter::query()->where('code', $code)->first();
            if ($center === null) {
                $center = CostCenter::query()->create([
                    'code' => $code,
                    'name' => $data['name'] ?? $data['short_name'] ?? $code,
                    'short_name' => $data['short_name'] ?? $data['name'] ?? $code,
                    'location' => $data['location'],
                    'sort_order' => $data['sort_order'],
                ]);
            } else {
                $updates = [];
                if (isset($data['name']) && ($center->name === $center->short_name || $center->name === $code)) {
                    $updates['name'] = $data['name'];
                }
                if (($data['short_name'] ?? null) !== null && $center->short_name === $center->name && $center->short_name !== $data['short_name']) {
                    $updates['short_name'] = $data['short_name'];
                }
                if ($data['location'] !== null && $center->location === null) {
                    $updates['location'] = $data['location'];
                }
                if ($updates !== []) {
                    $center->update($updates);
                }
            }
            $out[$code] = $center;
        }

        return $out;
    }

    private function account(string $code, ?string $name, bool $official = false): Account
    {
        $account = Account::query()->where('code', $code)->first();
        $name = trim((string) $name) !== '' ? trim((string) $name) : $code;
        if ($account === null) {
            return Account::query()->create(['code' => $code, 'name' => mb_substr($name, 0, 200)]);
        }
        if ($official && $account->name !== $name) {
            $account->update(['name' => mb_substr($name, 0, 200)]);
        }

        return $account;
    }

    private function accountNameFromTitle(?string $title): ?string
    {
        if ($title === null) {
            return null;
        }
        $parts = preg_split('/\s+[-:]\s+|:\s*/', $title, 2) ?: [$title];

        return trim($parts[1] ?? $parts[0]);
    }

    /**
     * @param  list<array{level: string, sheet: string, cell: string|null, message: string}>  $findings
     */
    private function storeTemplate(string $path, string $originalName, TemplateType $type, array $findings): WorkbookTemplate
    {
        $disk = Storage::disk((string) config('finance.disk'));
        $target = trim((string) config('finance.templates_path'), '/').'/'.Tenant::id().'/'.Str::uuid7().'.xlsx';
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Die Datei konnte nicht gelesen werden.');
        }
        $disk->put($target, $content);

        return WorkbookTemplate::query()->create([
            'template_type' => $type,
            'original_name' => mb_substr(basename($originalName), 0, 255),
            'storage_path' => $target,
            'sha256' => hash('sha256', $content),
            'size_bytes' => strlen($content),
            'findings' => $findings,
        ]);
    }

    private static function limit(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }

    private static function validUrl(?string $url): ?string
    {
        if ($url === null || strlen($url) > 2000) {
            return null;
        }

        return str_starts_with($url, 'http') || str_starts_with($url, '../') ? $url : null;
    }
}
