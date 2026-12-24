<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Mandantenkontext aus dem angemeldeten Konto (DB-Standard B1). */
final class SetTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }
        $previous = Tenant::has() ? Tenant::id() : null;
        Tenant::set($user->organization_id);
        try {
            return $next($request);
        } finally {
            Tenant::set($previous);
        }
    }
}
