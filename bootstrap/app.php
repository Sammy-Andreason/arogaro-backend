<?php

use App\Http\Middleware\EnsureMemberIsActive;
use App\Http\Middleware\EnsureMemberIsOnboarded;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', [
        'prefix' => 'api/v1',
        'middleware' => ['api', 'auth:sanctum', 'throttle:chat-reads', EnsureMemberIsActive::class],
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // No `login` route exists: guests get a 401 (JSON under api/*), and the Filament panel redirects to its own login page.
        $middleware->redirectGuestsTo(null);

        // Refuse locked-out and unfinished members before route bindings run, so they get 403 / 409, not a binding's 404.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureMemberIsActive::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureMemberIsOnboarded::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
