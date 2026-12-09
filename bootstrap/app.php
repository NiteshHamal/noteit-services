<?php

use App\Http\Controllers\HealthController;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Readiness probe, outside the web group so it does not depend on (database) sessions.
            Route::get('/health', HealthController::class)->name('health');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Lets the React client call the API with its session cookie (Sanctum "stateful" mode),
        // while external clients such as Postman keep using bearer tokens.
        $middleware->statefulApi();

        // API only: an unauthenticated request gets a JSON 401, never a redirect to a login page.
        $middleware->redirectGuestsTo(fn () => null);

        // When deployed behind a proxy or load balancer that terminates TLS.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Every response is JSON: there are no HTML pages in this service.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => true);
    })->create();
