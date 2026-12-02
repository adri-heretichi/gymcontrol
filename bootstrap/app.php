<?php

use App\Http\Middleware\ControlarSesionOperador;
use App\Http\Middleware\FlushRealtimeChanges;
use App\Http\Middleware\SoloRedLocal;
use App\Http\Middleware\ValidarRol;
use App\Services\AuditoriaAccesoProhibido;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(FlushRealtimeChanges::class);
        $middleware->web(append: [ControlarSesionOperador::class]);
        $middleware->alias([
            'rol' => ValidarRol::class,
            'red.local' => SoloRedLocal::class,
            'abilities' => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
            'ability' => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($e->getStatusCode() === 403) {
                AuditoriaAccesoProhibido::registrar($request);
            }

            return null;
        });
    })->create();
