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
    public const TURNOS_DISCIPLINAS = [
        15 => 'Funcional',
        16 => 'Krav Maga Kids',
        17 => 'Kapap Krav Maga',
        18 => 'Kickboxing Muay Thai',
        19 => 'Funcional',
    ];

    public static function nombreGrupo(int $hora): string
    {
        if (! isset(self::TURNOS_DISCIPLINAS[$hora])) {
            throw new RuntimeException("No hay disciplina de demostración configurada para las {$hora}:00.");
        }

        return sprintf('Ensayo Fénix %s %02d:00', self::TURNOS_DISCIPLINAS[$hora], $hora);
    }

    public function run(): void
    {
        DemoFenixDefensaSeeder::confirmarBase();

        DB::transaction(function (): void {
            DemoFenixDefensaSeeder::bloquearCarga();
            $dias = array_keys(HorarioGimnasioService::DIAS_SEMANA);
            foreach (self::TURNOS_DISCIPLINAS as $hora => $nombreDisciplina) {
                $inicio = sprintf('%02d:00:00', $hora);
                $fin = sprintf('%02d:00:00', $hora + 1);
                $nombre = self::nombreGrupo($hora);
                $disciplina = Disciplina::where('nombre', $nombreDisciplina)
                    ->where('estado', 'activo')->firstOrFail();
                if ($disciplina->precio <= 0) {
                    throw new RuntimeException("La disciplina {$nombreDisciplina} necesita un precio vigente.");
                }

                $grupo = Grupo::with('horarios')->where('nombre', $nombre)->first();
                if ($grupo) {
                    $diasExistentes = $grupo->horarios->where('hora_inicio', $inicio)
                        ->where('hora_fin', $fin)->pluck('dia_semana')->all();
                    if ($grupo->disciplina_id !== $disciplina->id || $grupo->estado !== 'activo'
                        || $grupo->cupo_maximo !== 15 || $grupo->horarios->count() !== count($dias)
                        || count($diasExistentes) !== count($dias)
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

                $grupo->horarios()->createMany(array_map(fn (string $dia) => [
                    'dia_semana' => $dia,
                    'hora_inicio' => $inicio,
                    'hora_fin' => $fin,
                ], $dias));
            }
        });
    }
}
