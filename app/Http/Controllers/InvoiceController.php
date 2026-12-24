<?php

namespace App\Http\Controllers;

use App\Finance\LedgerService;
use App\Finance\ReceiptService;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class InvoiceController extends Controller
{
    public function __construct(private readonly ReceiptService $receipts) {}

    public function store(Request $request, Ledger $ledger, LedgerService $service): RedirectResponse
    {
        $data = $this->validated($request) + $request->validate([
            'ledger_account_id' => ['required', 'uuid'],
            'split' => ['nullable', 'array', 'max:20'],
            'split.*.ledger_account_id' => ['required', 'uuid'],
            'split.*.weight' => ['required', 'numeric', 'min:0', 'max:1000'],
        ]);
        $account = LedgerAccount::query()->where('ledger_id', $ledger->id)->where('id', (string) $data['ledger_account_id'])->firstOrFail();
        $weights = [];
        foreach ((array) ($data['split'] ?? []) as $part) {
            if (is_array($part) && (float) ($part['weight'] ?? 0) > 0) {
                $weights[(string) $part['ledger_account_id']] = (float) $part['weight'];
            }
        }
        if (count($weights) >= 2) {
            try {
                $parts = $service->createSplitInvoice($ledger, $data, $weights);
            } catch (InvalidArgumentException $e) {
                return back()->withErrors(['split' => $e->getMessage()]);
            }

            return back()->with('success', 'Rechnung auf '.count($parts).' Konten aufgeteilt.');
        }
        try {
            $service->createInvoice($account, $data);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['commitment_credit_id' => $e->getMessage()]);
        }

        return back()->with('success', 'Rechnung erfasst.');
    }

    public function update(Request $request, Invoice $invoice, LedgerService $service): RedirectResponse
    {
        $data = $this->validated($request) + $request->validate(['lock_version' => ['nullable', 'integer']]);
        try {
            $service->updateInvoice($invoice, $data, $data['lock_version'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['commitment_credit_id' => $e->getMessage()]);
        }

        return back()->with('success', 'Rechnung gespeichert.');
    }

    public function destroy(Request $request, Invoice $invoice, LedgerService $service): RedirectResponse
    {
        return $this->attempt(
            fn () => $service->deleteInvoice($invoice, $request->integer('lock_version', $invoice->lock_version)),
            'Rechnung gelöscht.',
        );
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'invoiced_on' => ['nullable', 'date_format:Y-m-d'],
            'supplier' => ['nullable', 'string', 'max:200'],
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'product' => ['nullable', 'string', 'max:500'],
            'amount' => ['nullable', 'string', 'max:30'],
            'planned' => ['nullable', 'string', 'max:30'],
            'is_credit_card' => ['boolean'],
            'initials' => ['nullable', 'string', 'max:20'],
            'decision' => ['nullable', 'string', 'max:300'],
            'note' => ['nullable', 'string', 'max:1000'],
            'inventory_ref' => ['nullable', 'string', 'max:100'],
            'commitment_credit_id' => ['nullable', 'uuid'],
            'receipt_name' => ['nullable', 'string', 'max:300'],
            'receipt_url' => ['nullable', 'url:https,http', 'max:2000'],
            'receipt' => ['nullable', 'file', 'extensions:pdf', 'mimetypes:application/pdf', 'max:'.(int) config('finance.max_receipt_kb')],
            'remove_receipt' => ['boolean'],
        ]);
        $file = $request->file('receipt');
        if ($file instanceof UploadedFile) {
            try {
                $receipt = $this->receipts->store($file, $data);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['receipt' => $e->getMessage()]);
            }
            $data['receipt_id'] = $receipt->id;
            if (($data['receipt_name'] ?? null) === null || $data['receipt_name'] === '') {
                $data['receipt_name'] = $receipt->file_name;
            }
        } elseif ($request->boolean('remove_receipt')) {
            $data['receipt_id'] = null;
        }
        unset($data['receipt'], $data['remove_receipt']);
        try {
            $data['amount_cents'] = Money::cents($data['amount'] ?? null);
            $data['planned_cents'] = Money::cents($data['planned'] ?? null);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }
        unset($data['amount'], $data['planned']);

        return $data;
    }
}
