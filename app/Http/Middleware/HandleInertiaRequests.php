<?php

namespace App\Http\Middleware;

use App\Models\Budget;
use App\Models\Ledger;
use App\Models\Statement;
use App\Models\User;
use EduKSX\Core\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'version' => trim((string) @file_get_contents(base_path('VERSION'))),
            'build' => config('finance.commit') ? substr((string) config('finance.commit'), 0, 7) : null,
            'auth' => [
                'user' => $user instanceof User ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'organization' => $user->organization?->name] : null,
                'can' => $user instanceof User ? [
                    'write' => Gate::allows('finance.write'),
                    'import' => Gate::allows('finance.import'),
                    'credits' => Gate::allows('finance.credits'),
                    'admin' => Gate::allows('administration.access'),
                ] : ['write' => false, 'import' => false, 'credits' => false, 'admin' => false],
            ],
            // Menü: Jahre von Rechnungskontrolle, Budget und Abschlüssen der Schulgemeinde (nur mit Leserecht)
            'years' => fn () => $user instanceof User && Gate::allows('finance.read') ? [
                'ledgers' => Ledger::query()->orderByDesc('year')->get(['id', 'year']),
                'budgets' => Budget::query()->orderByDesc('year')->get(['id', 'year']),
                'statements' => Statement::query()->orderByDesc('year')->orderBy('kind')->get(['id', 'year', 'kind'])
                    ->map(fn (Statement $s) => ['id' => $s->id, 'label' => $s->title()]),
            ] : ['ledgers' => [], 'budgets' => [], 'statements' => []],
            'links' => fn () => [
                'source' => 'https://github.com/MarkusKeller8200/EduKSX-Finance/tree/'.(config('finance.commit') ?: 'main'),
                'issues' => app(Settings::class)->string('site.issues_url'),
                'pages' => app(Settings::class)->string('site.pages_url'),
                'support' => app(Settings::class)->string('site.support_url'),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'import' => fn () => $request->session()->get('import'),
            ],
        ];
    }
}
