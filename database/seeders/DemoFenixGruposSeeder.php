<?php

namespace Database\Seeders;

/** Paso 1: 7 grupos de demostración. */
class DemoFenixGruposSeeder extends DemoFenixBaseSeeder
{
    public function run(DemoFenixDefensaSeeder $carga): void
    {
        $carga->verificarEtapa();
        $grupos = $this->crearGrupos();
        $this->command?->info('Grupos demo creados: '.count($grupos).'.');
    }
}
