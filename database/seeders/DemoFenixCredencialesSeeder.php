<?php

namespace Database\Seeders;

use App\Services\CredencialService;

/** Paso 7: PIN y QR reales emitidos por GymControl, nunca correlativos. */
class DemoFenixCredencialesSeeder extends DemoFenixBaseSeeder
{
    public function run(DemoFenixDefensaSeeder $carga): void
    {
        $carga->verificarEtapa();
        $duena = $this->duena();
        $servicio = app(CredencialService::class);
        foreach ([15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 2, 5, 6, 7, 8, 11, 12, 13, 14] as $codigo) {
            $servicio->emitirPrimeraVez($this->socio($codigo), $duena);
        }
        $this->command?->info('19 pares PIN/QR emitidos. No se muestran ni exportan los tokens.');
        $this->command?->warn('S08 continúa activo: imprimir QR primero y revocarlo EN VIVO. S01 y S03 sin emitir.');
    }
}
