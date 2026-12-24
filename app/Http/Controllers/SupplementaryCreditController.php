<?php

namespace App\Http\Controllers;

use App\Finance\CreditService;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Models\SupplementaryCredit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Nachtragskredite je Konto (Gemeindegesetz §115) */
final class SupplementaryCreditController extends Controller
{
    public function store(Request $request, Ledger $ledger, LedgerAccount $ledgerAccount, CreditService $service): RedirectResponse
    {
        abort_unless($ledgerAccount->ledger_id === $ledger->id, 404);
        $data = CommitmentController::decision($request, $this->amount(...));

        return $this->attempt(fn () => $service->addSupplementaryCredit($ledgerAccount, $data), 'Nachtragskredit erfasst.');
    }

    public function destroy(Request $request, SupplementaryCredit $supplementaryCredit, CreditService $service): RedirectResponse
    {
        return $this->attempt(fn () => $service->deleteSupplementaryCredit($supplementaryCredit, $request->input('lock_version')), 'Nachtragskredit gelöscht.');
    }
}
