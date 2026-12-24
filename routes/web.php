<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CommitmentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\InfoController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LedgerAccountController;
use App\Http\Controllers\LedgerController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SecondFactorController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StatementController;
use App\Http\Controllers\SupplementaryCreditController;
use Illuminate\Support\Facades\Route;

// Routen der Website deutsch, der API englisch (DB-Standard A1)
Route::middleware('guest')->group(function () {
    Route::get('anmelden', [AuthController::class, 'create'])->name('login');
    Route::post('anmelden', [AuthController::class, 'store'])->middleware('throttle:10,1');
});

// Informationsseiten ohne Anmeldung (KONZEPT-MODULVORLAGE §4.3)
Route::get('hilfe', [InfoController::class, 'help'])->name('help');
Route::get('versionen', [InfoController::class, 'versions'])->name('versions');
Route::get('entwickler', [InfoController::class, 'developers'])->name('developers');
Route::get('ki-hinweise', [InfoController::class, 'ai'])->name('ai');
Route::get('datenschutz', [InfoController::class, 'privacy'])->name('privacy');
Route::get('rechtliches', [InfoController::class, 'legal'])->name('legal');
Route::get('impressum', [InfoController::class, 'imprint'])->name('imprint');
Route::get('sitemap', [InfoController::class, 'sitemap'])->name('sitemap');
Route::get('api/docs', [InfoController::class, 'api'])->name('api.docs');

Route::middleware('auth')->group(function () {
    Route::post('abmelden', [AuthController::class, 'destroy'])->name('logout');
});

Route::middleware(['auth', 'second-factor', 'own-password'])->group(function () {
    Route::get('einstellungen/zwei-faktor', [SecondFactorController::class, 'show'])->name('second-factor');
    Route::post('einstellungen/zwei-faktor', [SecondFactorController::class, 'begin'])->name('second-factor.begin');
    Route::post('einstellungen/zwei-faktor/bestaetigen', [SecondFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('second-factor.confirm');

    Route::prefix('admin')->middleware(['can:administration.access', 'second-factor:required'])->group(function () {
        Route::get('/', OverviewController::class)->name('admin');
        Route::get('konten', [AccountController::class, 'index'])->middleware('can:finance.admin')->name('admin.accounts');
        Route::get('einstellungen', [AdminSettingsController::class, 'edit'])->middleware('can:finance.admin')->name('admin.settings');
        Route::get('kostenstellen', [AdminSettingsController::class, 'costCenters'])->middleware('can:finance.admin')->name('admin.cost-centers');

        Route::middleware(['can:finance.admin', 'second-factor:required,fresh'])->group(function () {
            Route::post('konten', [AccountController::class, 'store'])->name('admin.accounts.store');
            Route::patch('konten/{account}', [AccountController::class, 'update'])->whereUuid('account')->name('admin.accounts.update');
            Route::post('konten/{account}/passwort', [AccountController::class, 'resetPassword'])->whereUuid('account')->name('admin.accounts.password');
            Route::delete('konten/{account}/zwei-faktor', [AccountController::class, 'resetSecondFactor'])->whereUuid('account')->name('admin.accounts.second-factor');
            Route::put('einstellungen', [AdminSettingsController::class, 'update'])->name('admin.settings.update');
            Route::patch('kostenstellen/{costCenter}', [AdminSettingsController::class, 'updateCostCenter'])->name('admin.cost-centers.update');
        });
    });

    Route::middleware('can:finance.read')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::get('rechnungskontrolle/{ledger}', [LedgerController::class, 'show'])->name('ledgers.show');
        Route::get('rechnungskontrolle/{ledger}/export', [LedgerController::class, 'export'])->name('ledgers.export');
        Route::get('rechnungskontrolle/{ledger}/formeln', [LedgerController::class, 'repairs'])->name('ledgers.repairs');
        Route::get('rechnungskontrolle/{ledger}/konten/{ledgerAccount}', [LedgerAccountController::class, 'show'])->name('ledger-accounts.show');

        Route::get('budget/{budget}', [BudgetController::class, 'show'])->name('budgets.show');
        Route::get('budget/{budget}/konten/{account}', [BudgetController::class, 'account'])->name('budgets.account');
        Route::get('budget/{budget}/export', [BudgetController::class, 'export'])->name('budgets.export');

        Route::get('auswertung/{ledger}', [ReportController::class, 'show'])->name('reports.show');
        Route::get('auswertung/{ledger}/export', [ReportController::class, 'export'])->name('reports.export');
        Route::get('kontierung', [ReportController::class, 'guide'])->name('reports.guide');

        Route::get('verpflichtungskredite', [CommitmentController::class, 'index'])->name('commitments.index');
        Route::get('verpflichtungskredite/{commitment}', [CommitmentController::class, 'show'])->name('commitments.show');

        Route::get('schulgemeinde/{statement}', [StatementController::class, 'show'])->name('statements.show');
        Route::get('schulgemeinde/{statement}/export', [StatementController::class, 'export'])->name('statements.export');
        Route::get('schulgemeinde/{statement}/excel/export', [StatementController::class, 'excel'])->name('statements.excel');
        Route::get('schulgemeinde/{statement}/original/export', [StatementController::class, 'original'])->name('statements.original');

        Route::get('belege/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');

        Route::get('einstellungen', [SettingsController::class, 'edit'])->name('settings');
        Route::put('einstellungen/passwort', [SettingsController::class, 'password'])->name('settings.password');
    });

    Route::middleware('can:finance.write')->group(function () {
        Route::post('rechnungskontrolle/{ledger}/rechnungen', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::patch('rechnungen/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
        Route::delete('rechnungen/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
        Route::patch('rechnungskontrolle/{ledger}/konten/{ledgerAccount}', [LedgerAccountController::class, 'update'])->name('ledger-accounts.update');
        Route::patch('rechnungskontrolle/{ledger}/konten/{ledgerAccount}/begruendung', [LedgerAccountController::class, 'overrun'])->name('ledger-accounts.overrun');
        Route::post('rechnungskontrolle/{ledger}/budget-uebernehmen', [LedgerController::class, 'applyBudget'])->name('ledgers.apply-budget');

        Route::patch('budget/positionen/{position}', [BudgetController::class, 'updatePosition'])->name('budgets.positions.update');
        Route::patch('budget/betraege/{amount}', [BudgetController::class, 'updateAmount'])->name('budgets.amounts.update');
        Route::post('budget/{budget}/konten/{account}/positionen', [BudgetController::class, 'storePosition'])->name('budgets.positions.store');
        Route::put('budget/{budget}/konten/{account}/begruendung', [BudgetController::class, 'reason'])->name('budgets.reason');
        Route::post('schulgemeinde/{statement}/zeilen', [StatementController::class, 'storeLine'])->name('statements.lines.store');
        Route::patch('schulgemeinde/zeilen/{line}', [StatementController::class, 'updateLine'])->name('statements.lines.update');
        Route::patch('schulgemeinde/{statement}/angaben/{key}', [StatementController::class, 'updateInput'])->name('statements.inputs.update');
        Route::delete('schulgemeinde/zeilen/{line}', [StatementController::class, 'destroyLine'])->name('statements.lines.destroy');
        Route::post('budget/{budget}/einreichen', [BudgetController::class, 'submit'])->name('budgets.submit');
        Route::post('budget/{budget}/zuruecknehmen', [BudgetController::class, 'withdraw'])->name('budgets.withdraw');
    });

    // Beschlüsse der zuständigen Organe
    Route::middleware('can:finance.credits')->group(function () {
        Route::post('budget/{budget}/beschluss', [BudgetController::class, 'approve'])->name('budgets.approve');
        Route::delete('budget/{budget}/beschluss', [BudgetController::class, 'revoke'])->name('budgets.revoke');
        Route::post('rechnungskontrolle/{ledger}/konten/{ledgerAccount}/nachtragskredite', [SupplementaryCreditController::class, 'store'])->name('supplementary-credits.store');
        Route::delete('nachtragskredite/{supplementaryCredit}', [SupplementaryCreditController::class, 'destroy'])->name('supplementary-credits.destroy');
        Route::post('verpflichtungskredite', [CommitmentController::class, 'store'])->name('commitments.store');
        Route::patch('verpflichtungskredite/{commitment}', [CommitmentController::class, 'update'])->name('commitments.update');
        Route::delete('verpflichtungskredite/{commitment}', [CommitmentController::class, 'destroy'])->name('commitments.destroy');
        Route::post('verpflichtungskredite/{commitment}/zusatzkredite', [CommitmentController::class, 'storeSupplement'])->name('commitments.supplements.store');
        Route::delete('zusatzkredite/{supplement}', [CommitmentController::class, 'destroySupplement'])->name('commitments.supplements.destroy');
        Route::post('verpflichtungskredite/{commitment}/abrechnung', [CommitmentController::class, 'settle'])->name('commitments.settle');
        Route::delete('verpflichtungskredite/{commitment}/abrechnung', [CommitmentController::class, 'reopen'])->name('commitments.reopen');
        Route::post('verpflichtungskredite/{commitment}/abnahme', [CommitmentController::class, 'accept'])->name('commitments.accept');
    });

    Route::middleware('can:finance.import')->group(function () {
        Route::get('import', [ImportController::class, 'create'])->name('import');
        Route::post('import', [ImportController::class, 'store'])->name('import.store');
        Route::delete('schulgemeinde/{statement}', [StatementController::class, 'destroy'])->name('statements.destroy');
        Route::post('rechnungskontrolle/{ledger}/konten', [LedgerController::class, 'storeAccount'])->name('ledger-accounts.store');
        Route::delete('rechnungskontrolle/{ledger}/konten/{ledgerAccount}', [LedgerAccountController::class, 'destroy'])->name('ledger-accounts.destroy');
        Route::post('rechnungskontrolle/{ledger}/neues-jahr', [LedgerController::class, 'rollover'])->name('ledgers.rollover');
    });
});
