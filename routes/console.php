<?php

use App\Services\CierrePermanenciasService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('permanencias:cerrar-vencidas', function (CierrePermanenciasService $cierres) {
    $this->info('Permanencias cerradas por el sistema: '.$cierres->cerrarPendientes());
})->purpose('Cerrar permanencias abiertas de días anteriores');

// Cada minuto incluye las 00:00 de Formosa y recupera cierres si el proceso se demora.
Schedule::command('permanencias:cerrar-vencidas')->everyMinute()->timezone(config('app.timezone'));
