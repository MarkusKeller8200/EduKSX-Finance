<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\CommitmentCredit;
use App\Models\CostCenter;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\Receipt;
use App\Models\User;
use App\Support\Tenant;
use EduKSX\Core\System\SystemOverview;
use Inertia\Inertia;
use Inertia\Response;

/** Übersicht der Administration: nur Zahlen und Systemprüfungen, keine Namen (KONZEPT-MODULVORLAGE MV2). */
final class OverviewController extends Controller
{
    public function __invoke(): Response
    {
        $system = SystemOverview::toArray();

        return Inertia::render('admin/overview', [
            'counts' => [
                ['label' => 'Konten von Personen', 'value' => User::query()->where('organization_id', Tenant::id())->count()],
                ['label' => 'davon mit zweitem Faktor', 'value' => User::query()->where('organization_id', Tenant::id())->whereNotNull('two_factor_confirmed_at')->count()],
                ['label' => 'Rechnungsjahre', 'value' => Ledger::query()->count()],
                ['label' => 'Budgets', 'value' => Budget::query()->count()],
                ['label' => 'Rechnungen', 'value' => Invoice::query()->count()],
                ['label' => 'Belege (PDF)', 'value' => Receipt::query()->count()],
                ['label' => 'Verpflichtungskredite', 'value' => CommitmentCredit::query()->count()],
                ['label' => 'Kostenstellen ohne Funktion', 'value' => CostCenter::query()->whereNull('function_code')->count()],
            ],
            'system' => array_intersect_key($system, array_flip(['version', 'core_version', 'php', 'stage', 'has_errors', 'checks'])),
        ]);
    }
}
