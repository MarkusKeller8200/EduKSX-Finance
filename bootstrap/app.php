<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureOwnPassword;
use App\Http\Middleware\EnsureSecondFactor;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetTenant;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Http\Middleware\SessionTimeout;
use EduKSX\Core\Http\Problem;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            SessionTimeout::class,
            EnsureAccountActive::class,
            SetTenant::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
        $middleware->alias(['second-factor' => EnsureSecondFactor::class, 'own-password' => EnsureOwnPassword::class]);
        // Mandant vor dem Laden von Modellen aus der Route (globaler Scope, B1), nach der Anmeldung
        $middleware->appendToPriorityList(Authenticate::class, SetTenant::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, SetTenant::class);
        $middleware->redirectGuestsTo('/anmelden');
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Website: veralteter Stand beim Speichern → zurück mit Hinweis (API: 409 conflict über Problem)
        $exceptions->render(function (StaleModel $e, Request $request) {
            if (! Problem::handles($request)) {
                return back()->with('error', $e->getMessage());
            }

            return null;
        });
        Problem::register($exceptions);
    })->create();
