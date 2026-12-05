<?php

use App\Models\User;
use App\Services\CierrePermanenciasService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\GrupoLlenoEnsayoSeeder;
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
        } catch (PDOException $error) {
            DB::purge();
            if (hrtime(true) >= $limite) {
                $this->error('La base de demostración no acepta conexiones. '.$error->getMessage());

                return 1;
            }
            sleep(1);
        }
    }

    GrupoLlenoEnsayoSeeder::confirmarBase();
    if (! config('app.key')) {
        $this->error('Definí APP_KEY antes de inicializar la demostración.');

        return 1;
    }

    $estado = $this->call('migrate', ['--force' => true]);
    if (! $estado && User::query()->doesntExist()) {
        $admin = config('gymcontrol-demo.admin_password');
        $recepcion = config('gymcontrol-demo.reception_password');
        if (! is_string($admin) || ! is_string($recepcion)
            || strlen($admin) < 12 || strlen($recepcion) < 12 || $admin === $recepcion) {
            $this->error('Definí dos contraseñas de demo distintas de al menos 12 caracteres.');

            return 1;
        }
    }
    $estado = $estado ?: $this->call('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);

    return $estado ?: $this->call('db:seed', ['--class' => GrupoLlenoEnsayoSeeder::class, '--force' => true]);
})->purpose('Migrar e inicializar la base aislada de demostración con el grupo de ensayo');

Artisan::command('demo:cargar-local {--confirmar-base=}', function (): int {
    $nombreEsperado = 'gymcontrol';
    if (! app()->environment('local') || $this->option('confirmar-base') !== $nombreEsperado) {
        $this->error('La carga local requiere APP_ENV=local y --confirmar-base=gymcontrol.');

        return 1;
    }

    if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
        $this->error('La carga local requiere una conexión MySQL/MariaDB.');

        return 1;
    }

    $seleccionada = DB::selectOne('SELECT DATABASE() AS nombre')->nombre;
    $configurada = config('database.connections.'.config('database.default').'.database');
    if ($seleccionada !== $nombreEsperado || $configurada !== $nombreEsperado) {
        $this->error('La base configurada y la seleccionada deben ser exactamente gymcontrol.');

        return 1;
    }

    config([
        'gymcontrol-demo.database' => $nombreEsperado,
        'gymcontrol-demo.allow_current_database' => true,
    ]);

    return $this->call('db:seed', [
        '--class' => GrupoLlenoEnsayoSeeder::class,
        '--force' => true,
    ]);
})->purpose('Cargar el grupo de ensayo en la base local confirmada, sin reiniciarla');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('permanencias:cerrar-vencidas', function (CierrePermanenciasService $cierres) {
    $this->info('Permanencias cerradas por el sistema: '.$cierres->cerrarPendientes());
})->purpose('Cerrar permanencias abiertas de días anteriores');

// Cada minuto incluye las 00:00 de Formosa y recupera cierres si el proceso se demora.
Schedule::command('permanencias:cerrar-vencidas')->everyMinute()->timezone(config('app.timezone'));
