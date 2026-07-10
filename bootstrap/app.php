<?php

use App\Http\Middleware\ContarVisitaPagina;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\VerificarPermiso;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web([
            ContarVisitaPagina::class,
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'permiso' => VerificarPermiso::class,
        ]);

        $middleware->trustProxies(at: '*');

        $middleware->validateCsrfTokens(except: [
            'pagofacil/callback',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (
            Response $response,
            \Throwable $exception,
            Request $request
        ): Response {
            if (
                $response->getStatusCode() === 403
                && ! $request->expectsJson()
            ) {
                return Inertia::render('Errors/403', [
                    'mensaje' =>
                        'No tienes autorización para acceder a este recurso.',
                ])->toResponse($request)->setStatusCode(403);
            }

            return $response;
        });
    })
    ->create();
