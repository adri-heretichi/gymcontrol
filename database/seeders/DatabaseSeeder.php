<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Carga inicial: cuentas de Administración y Recepción, disciplinas con sus
 * precios y el catálogo vigente de grupos y horarios. No crea socios.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (User::query()->doesntExist()) {
            $admin = config('gymcontrol-demo.admin_password');
            $recepcion = config('gymcontrol-demo.reception_password');
            if (is_string($admin) && $admin !== '' && is_string($recepcion) && $recepcion !== '') {
                // Instalación de demostración: claves provistas por el entorno.
                User::create(['name' => 'Administrador General', 'email' => 'admin@gymcontrol.com', 'rol' => 'admin', 'password' => $admin]);
                User::create(['name' => 'Recepcionista de Turno', 'email' => 'recep@gymcontrol.com', 'rol' => 'recepcionista', 'password' => $recepcion]);
            } else {
                $this->call(UserSeeder::class);
            }
        }

        $this->call([
            DisciplinaSeeder::class,
            CatalogoSeeder::class,
        ]);
    }
}
