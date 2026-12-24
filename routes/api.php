<?php

use App\Http\Controllers\Api\BudgetController;
use App\Http\Controllers\Api\CommitmentCreditController;
use App\Http\Controllers\Api\LedgerController;
use App\Http\Controllers\Api\OpenApiController;
use App\Http\Middleware\SetTenant;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

Route::get('openapi.json', OpenApiController::class)->name('api.openapi');

// Lesende API v1 mit der Sitzung der Website (Token-Anmeldung folgt mit dem Anschluss an EduKSX-Ident)
Route::prefix('v1')->middleware([
    EncryptCookies::class,
    StartSession::class,
    'auth',
    'second-factor',
    'own-password',
    SetTenant::class,
    'can:finance.read',
    'throttle:api',
])->group(function () {
    Route::get('ledgers', [LedgerController::class, 'index'])->name('api.ledgers.index');
    Route::get('ledgers/{ledger}', [LedgerController::class, 'show'])->name('api.ledgers.show');
    Route::get('ledgers/{ledger}/invoices', [LedgerController::class, 'invoices'])->name('api.ledgers.invoices');
    Route::get('ledgers/{ledger}/report', [LedgerController::class, 'report'])->name('api.ledgers.report');
    Route::get('commitment-credits', [CommitmentCreditController::class, 'index'])->name('api.commitment-credits.index');
    Route::get('budgets', [BudgetController::class, 'index'])->name('api.budgets.index');
    Route::get('budgets/{budget}', [BudgetController::class, 'show'])->name('api.budgets.show');
});
