<?php

namespace Database\Seeders;

use App\Models\Disciplina;
use App\Models\Grupo;
use App\Services\HorarioGimnasioService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Catálogo ficticio optativo para una instalación nueva de demostración. */
class DemoFenixCatalogoEnsayoSeeder extends Seeder
{
    public function run(): void
    {
        DemoFenixDefensaSeeder::confirmarBase();

        DB::transaction(function (): void {
            DemoFenixDefensaSeeder::bloquearCarga();
            $disciplina = Disciplina::where('nombre', 'Funcional')->where('estado', 'activo')->firstOrFail();
            if ($disciplina->precio <= 0) {
                throw new RuntimeException('La disciplina Funcional necesita un precio vigente.');
            }

            foreach (array_keys(DemoFenixDefensaSeeder::TURNOS) as $hora) {
                $inicio = sprintf('%02d:00:00', $hora);
                $fin = sprintf('%02d:00:00', $hora + 1);
                $nombre = sprintf('Ensayo Fénix %02d:00', $hora);
                $dias = array_keys(HorarioGimnasioService::DIAS_SEMANA);
                $grupo = Grupo::with('horarios')->where('nombre', $nombre)->first();
                if ($grupo) {
                    $diasExistentes = $grupo->horarios->where('hora_inicio', $inicio)
                        ->where('hora_fin', $fin)->pluck('dia_semana')->all();
                    if ($grupo->disciplina_id !== $disciplina->id || $grupo->estado !== 'activo'
                        || $grupo->cupo_maximo !== 15 || $grupo->horarios->count() !== count($dias)
                        || array_diff($dias, $diasExistentes) !== []) {
                        throw new RuntimeException("El grupo $nombre ya existe con otra configuración.");
                    }

                    continue;
                }

                foreach ($dias as $dia) {
                    $conflicto = HorarioGimnasioService::buscarSuperposicionProfesora($dia, $inicio, $fin);
                    if ($conflicto) {
                        throw new RuntimeException("El grupo {$conflicto->nombre} ya ocupa $dia $inicio–$fin. Se conservó el catálogo existente.");
                    }
                }

                $grupo = Grupo::create([
                    'disciplina_id' => $disciplina->id,
                    'nombre' => $nombre,
                    'profesor' => 'Profesora de demostración',
                    'cupo_maximo' => 15,
                    'estado' => 'activo',
                ]);

                // La franja 20:00–21:00 existe solo en el catálogo aislado de ensayo.
                $grupo->horarios()->createMany(array_map(fn (string $dia) => [
                    'dia_semana' => $dia,
                    'hora_inicio' => $inicio,
                    'hora_fin' => $fin,
                ], $dias));
            }
        });
    }
}
