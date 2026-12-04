<?php

use App\Services\CierrePermanenciasService;
use Database\Seeders\DemoFenixDefensaSeeder;
use Database\Seeders\DemoFenixInicialSeeder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('demo:inicializar {--espera=60}', function (): int {
    $limite = hrtime(true) + max(0, (int) $this->option('espera')) * 1_000_000_000;
    while (true) {
        try {
            DB::connection()->getPdo();
            break;
        } catch (\PDOException $error) {
            DB::purge();
            if (hrtime(true) >= $limite) {
                $this->error('La base de demostración no acepta conexiones. '.$error->getMessage());

                return 1;
            }
            sleep(1);
        }
    }

    DemoFenixDefensaSeeder::confirmarBase();
    if (! config('app.key')) {
        $this->error('Definí APP_KEY antes de inicializar la demostración.');

        return 1;
    }

    $estado = $this->call('migrate', ['--force' => true]);

    return $estado ?: $this->call('db:seed', ['--class' => DemoFenixInicialSeeder::class, '--force' => true]);
})->purpose('Migrar e inicializar la base aislada de demostración');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('permanencias:cerrar-vencidas', function (CierrePermanenciasService $cierres) {
    $this->info('Permanencias cerradas por el sistema: '.$cierres->cerrarPendientes());
})->purpose('Cerrar permanencias abiertas de días anteriores');

// Cada minuto incluye las 00:00 de Formosa y recupera cierres si el proceso se demora.
Schedule::command('permanencias:cerrar-vencidas')->everyMinute()->timezone(config('app.timezone'));
