<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoFenixInicialSeeder extends Seeder
{
    public function run(): void
    {
        DemoFenixDefensaSeeder::confirmarBase();

        DB::transaction(function (): void {
            if (DemoFenixDefensaSeeder::cargada()) {
                $this->command?->info('La demostración ya está cargada. Se conservó la práctica.');

                return;
            }

            if (User::query()->doesntExist()) {
                $admin = config('gymcontrol-demo.admin_password');
                $recepcion = config('gymcontrol-demo.reception_password');
                if (! is_string($admin) || ! is_string($recepcion)
                    || strlen($admin) < 12 || strlen($recepcion) < 12 || $admin === $recepcion) {
                    throw new RuntimeException('Definí dos contraseñas de demo distintas de al menos 12 caracteres.');
                }

                User::create(['name' => 'Administración de demo', 'email' => 'admin@gymcontrol.com', 'rol' => 'admin', 'password' => $admin]);
                User::create(['name' => 'Recepción de demo', 'email' => 'recep@gymcontrol.com', 'rol' => 'recepcionista', 'password' => $recepcion]);
            }

            $this->call([
                DisciplinaSeeder::class,
                MembresiaSeeder::class,
                DemoFenixCatalogoEnsayoSeeder::class,
                DemoFenixDefensaSeeder::class,
            ]);
        });
    }
}
