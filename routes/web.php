<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LedgerAccountController;
use App\Http\Controllers\LedgerController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

// Routen der Website deutsch, der API englisch (DB-Standard A1)
Route::middleware('guest')->group(function () {
    Route::get('anmelden', [AuthController::class, 'create'])->name('login');
    Route::post('anmelden', [AuthController::class, 'store'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('abmelden', [AuthController::class, 'destroy'])->name('logout');

    Route::middleware('can:finance.read')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::get('rechnungskontrolle/{ledger}', [LedgerController::class, 'show'])->name('ledgers.show');
        Route::get('rechnungskontrolle/{ledger}/export', [LedgerController::class, 'export'])->name('ledgers.export');
        Route::get('rechnungskontrolle/{ledger}/konten/{ledgerAccount}', [LedgerAccountController::class, 'show'])->name('ledger-accounts.show');

        Route::get('budget/{budget}', [BudgetController::class, 'show'])->name('budgets.show');
        Route::get('budget/{budget}/konten/{account}', [BudgetController::class, 'account'])->name('budgets.account');
        Route::get('budget/{budget}/export', [BudgetController::class, 'export'])->name('budgets.export');

        Route::get('belege/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');

        Route::get('einstellungen', [SettingsController::class, 'edit'])->name('settings');
        Route::put('einstellungen/passwort', [SettingsController::class, 'password'])->name('settings.password');
    });

    Route::middleware('can:finance.write')->group(function () {
        Route::post('rechnungskontrolle/{ledger}/rechnungen', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::patch('rechnungen/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
        Route::delete('rechnungen/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
        Route::patch('rechnungskontrolle/{ledger}/konten/{ledgerAccount}', [LedgerAccountController::class, 'update'])->name('ledger-accounts.update');
        Route::post('rechnungskontrolle/{ledger}/budget-uebernehmen', [LedgerController::class, 'applyBudget'])->name('ledgers.apply-budget');

        Route::patch('budget/positionen/{position}', [BudgetController::class, 'updatePosition'])->name('budgets.positions.update');
        Route::patch('budget/betraege/{amount}', [BudgetController::class, 'updateAmount'])->name('budgets.amounts.update');
        Route::post('budget/{budget}/konten/{account}/positionen', [BudgetController::class, 'storePosition'])->name('budgets.positions.store');
    });

    Route::middleware('can:finance.import')->group(function () {
        Route::get('import', [ImportController::class, 'create'])->name('import');
        Route::post('import', [ImportController::class, 'store'])->name('import.store');
        Route::post('rechnungskontrolle/{ledger}/neues-jahr', [LedgerController::class, 'rollover'])->name('ledgers.rollover');
    });
});
