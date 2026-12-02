<?php

namespace Database\Seeders;

use RuntimeException;

/** Paso 3: 15 plazas de HC + inscripciones por horario + casos especiales. */
class DemoFenixInscripcionesSeeder extends DemoFenixBaseSeeder
{
    public function run(DemoFenixDefensaSeeder $carga): void
    {
        $carga->verificarEtapa();
        $recepcion = $this->recepcion();
        for ($codigo = 25; $codigo <= 39; $codigo++) {
            $this->inscribir($this->socio($codigo), $this->grupo('HC'), $recepcion);
        }
        if ($this->grupo('HC')->alumnosInscriptosCount() !== 15) {
            throw new RuntimeException('El grupo HC no quedó completo con 15/15 plazas.');
        }
        foreach (self::INSCRIPCIONES_PAGAS as $numero => $grupo) {
            $this->inscribir($this->socio($numero), $this->grupo($grupo), $recepcion);
        }
        $this->inscribir($this->socio(6), $this->grupo('H17'), $recepcion); // Segunda disciplina SIN pago.
        $this->command?->info('38 inscripciones creadas. HC está completo; S09/S10 no se inscribieron.');
    }
}
