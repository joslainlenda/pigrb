<?php

use App\Support\Probleme;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Session SPA (Laravel Sanctum) : cookies et en-tête X-XSRF-TOKEN pour le front Angular.
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Toutes les erreurs de l'API sont renvoyées au format RFC 9457 (application/problem+json).
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*')) {
                return Probleme::depuisException($e, $request);
            }

            return null;
        });
    })->create();
