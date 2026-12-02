<?php

use App\Http\Middleware\ControlarSesionOperador;
use App\Http\Middleware\FlushRealtimeChanges;
use App\Http\Middleware\SoloRedLocal;
use App\Http\Middleware\ValidarRol;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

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
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
