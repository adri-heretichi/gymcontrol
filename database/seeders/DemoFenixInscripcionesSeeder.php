<?php

namespace Database\Seeders;

use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Socio;
use RuntimeException;

/** Paso 3: 15 plazas de HC + inscripciones por horario + casos especiales. */
class DemoFenixInscripcionesSeeder extends DemoFenixBaseSeeder
{
    public function run(): void
    {
        $this->verificarEntorno();
        if (Socio::count() !== 39 || Grupo::count() !== 7 || Inscripcion::query()->exists()) {
            throw new RuntimeException('Deben existir 39 socios, 7 grupos y cero inscripciones antes de este paso.');
        }
        $recepcion = $this->recepcion();
        for ($codigo = 25; $codigo <= 39; $codigo++) {
            $this->inscribir($this->socio($codigo), $this->grupo('HC'), $recepcion);
        }
        if ($this->grupo('HC')->alumnosInscriptosCount() !== 15) {
            throw new RuntimeException('El grupo HC no quedó completo con 15/15 plazas.');
        }
        foreach ([15 => 'H15', 16 => 'H15', 17 => 'H16', 18 => 'H16', 19 => 'H17',
            20 => 'H17', 21 => 'H18', 22 => 'H18', 23 => 'H19', 24 => 'H19'] as $numero => $grupo) {
            $this->inscribir($this->socio($numero), $this->grupo($grupo), $recepcion);
        }
        foreach ([1 => 'H15', 2 => 'H15', 3 => 'H16', 4 => 'H16', 5 => 'H15', 6 => 'H15',
            7 => 'HM', 8 => 'H16', 11 => 'H16', 12 => 'H17', 13 => 'H17', 14 => 'H18'] as $numero => $grupo) {
            $this->inscribir($this->socio($numero), $this->grupo($grupo), $recepcion);
        }
        $this->inscribir($this->socio(6), $this->grupo('H17'), $recepcion); // Segunda disciplina SIN pago.
        if (Inscripcion::count() !== 38) {
            throw new RuntimeException('Se esperaban 38 inscripciones confirmadas.');
        }
        $this->command?->info('38 inscripciones creadas. HC está completo; S09/S10 no se inscribieron.');
    }
}
