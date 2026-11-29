<?php

namespace Database\Seeders;

use App\Models\Inscripcion;
use App\Models\Pago;
use Carbon\Carbon;
use RuntimeException;

/** Paso 4: cuotas vigentes para casos preparados, sin pagar segunda disciplina del socio 0006. */
class DemoFenixPagosSeeder extends DemoFenixBaseSeeder
{
    public function run(): void
    {
        $this->verificarEntorno();
        if (Inscripcion::count() !== 38 || Pago::query()->exists()) {
            throw new RuntimeException('Primero completar las 38 inscripciones; todavía no deben existir pagos.');
        }
        $recepcion = $this->recepcion();
        $hoy = Carbon::today(config('app.timezone'));
        foreach ([15 => 'H15', 16 => 'H15', 17 => 'H16', 18 => 'H16', 19 => 'H17', 20 => 'H17',
            21 => 'H18', 22 => 'H18', 23 => 'H19', 24 => 'H19'] as $codigo => $grupo) {
            $this->cobrar($this->socio($codigo), $this->inscripcion($codigo, $grupo), $recepcion, $hoy);
        }
        foreach ([1 => 'H15', 2 => 'H15', 3 => 'H16', 4 => 'H16', 5 => 'H15', 6 => 'H15',
            7 => 'HM', 8 => 'H16', 11 => 'H16', 12 => 'H17', 13 => 'H17', 14 => 'H18'] as $codigo => $grupo) {
            $this->cobrar($this->socio($codigo), $this->inscripcion($codigo, $grupo), $recepcion, $hoy);
        }
        if (Pago::count() !== 22) {
            throw new RuntimeException('Cantidad de pagos demo inesperada (se esperaban 22).');
        }
        $this->command?->info('22 pagos de demo. Segunda disciplina del socio 0006 queda SIN pagar.');
    }
}
