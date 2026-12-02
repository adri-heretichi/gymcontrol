<?php

namespace Database\Seeders;

use Carbon\Carbon;

/** Paso 4: cuotas vigentes para casos preparados, sin pagar segunda disciplina del socio 0006. */
class DemoFenixPagosSeeder extends DemoFenixBaseSeeder
{
    public function run(DemoFenixDefensaSeeder $carga): void
    {
        $carga->verificarEtapa();
        $recepcion = $this->recepcion();
        $hoy = Carbon::today(config('app.timezone'));
        foreach (self::INSCRIPCIONES_PAGAS as $codigo => $grupo) {
            $this->cobrar($this->socio($codigo), $this->inscripcion($codigo, $grupo), $recepcion, $hoy);
        }
        $this->command?->info('22 pagos de demo. Segunda disciplina del socio 0006 queda SIN pagar.');
    }
}
