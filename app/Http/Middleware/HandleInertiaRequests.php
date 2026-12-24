<?php

namespace App\Http\Middleware;

use App\Models\User;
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
            'auth' => [
                'user' => $user instanceof User ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email] : null,
                'can' => $user instanceof User ? [
                    'write' => Gate::allows('finance.write'),
                    'import' => Gate::allows('finance.import'),
                ] : ['write' => false, 'import' => false],
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'import' => fn () => $request->session()->get('import'),
            ],
        ];
    }
}
