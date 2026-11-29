<?php

namespace Database\Seeders;

use App\Models\Disciplina;
use App\Models\Grupo;
use App\Models\Socio;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Paso 1: 7 grupos de demostración. */
class DemoFenixGruposSeeder extends DemoFenixBaseSeeder
{
    public function run(): void
    {
        $this->verificarEntorno();
        $this->duena();
        $this->recepcion();
        if (Grupo::query()->exists() || Socio::query()->exists()
            || DB::table('pagos')->exists() || DB::table('inscripciones')->exists()) {
            throw new RuntimeException('La carga de grupos solo se permite en una base de demostración nueva y vacía.');
        }
        if (Disciplina::count() !== 4) {
            throw new RuntimeException('Primero ejecutar DisciplinaSeeder: deben existir las cuatro disciplinas originales.');
        }
        foreach (Disciplina::PLANES_FENIX as $nombre) {
            if (! Disciplina::where('nombre', $nombre)->exists()) {
                throw new RuntimeException('Falta disciplina original: '.$nombre);
            }
        }
        $grupos = $this->crearGrupos();
        $this->command?->info('Grupos demo creados: '.count($grupos).'.');
    }
}
