<?php

namespace Database\Seeders;

use App\Models\Disciplina;
use App\Models\Grupo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo vigente de grupos y horarios. Crea los grupos que faltan y nunca
 * modifica los existentes: conserva cupos, horarios, estados y precios.
 */
class CatalogoSeeder extends Seeder
{
    public const LUNES_A_VIERNES = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes'];

    /** Turnos de mañana: grupo A de 08:00 a 09:00 y grupo B de 09:00 a 10:00. */
    public const MANANA = [
        'Krav Maga Kids' => 'lunes',
        'Kapap Krav Maga' => 'martes',
        'Kickboxing Muay Thai' => 'miercoles',
        'Funcional' => 'jueves',
    ];

    /** Turnos de tarde, de lunes a viernes. */
    public const TARDE = [
        15 => 'Funcional',
        16 => 'Krav Maga Kids',
        17 => 'Kapap Krav Maga',
        18 => 'Kickboxing Muay Thai',
        19 => 'Funcional',
    ];

    /**
     * @return list<array{disciplina: string, nombre: string, profesor: string, cupo: int, dias: list<string>, inicio: string, fin: string}>
     */
    public static function grupos(): array
    {
        $grupos = [];
        foreach (self::MANANA as $disciplina => $dia) {
            foreach (['A' => 8, 'B' => 9] as $letra => $hora) {
                $grupos[] = self::grupo($disciplina, "DEMO FENIX - Grupo $letra", 'Coach de demostración', [$dia], $hora);
            }
        }
        foreach (self::TARDE as $hora => $disciplina) {
            $grupos[] = self::grupo($disciplina, sprintf('Ensayo Fénix %s %02d:00', $disciplina, $hora), 'Profesora de demostración', self::LUNES_A_VIERNES, $hora);
        }

        return $grupos;
    }

    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (self::grupos() as $definicion) {
                $disciplina = Disciplina::where('nombre', $definicion['disciplina'])->firstOrFail();
                $grupo = Grupo::firstOrCreate(
                    ['disciplina_id' => $disciplina->id, 'nombre' => $definicion['nombre']],
                    ['profesor' => $definicion['profesor'], 'cupo_maximo' => $definicion['cupo'], 'estado' => 'activo'],
                );
                if (! $grupo->wasRecentlyCreated) {
                    continue;
                }

                $grupo->horarios()->createMany(array_map(fn (string $dia) => [
                    'dia_semana' => $dia,
                    'hora_inicio' => $definicion['inicio'],
                    'hora_fin' => $definicion['fin'],
                ], $definicion['dias']));
            }
        });
    }

    private static function grupo(string $disciplina, string $nombre, string $profesor, array $dias, int $hora): array
    {
        return [
            'disciplina' => $disciplina,
            'nombre' => $nombre,
            'profesor' => $profesor,
            'cupo' => 15,
            'dias' => $dias,
            'inicio' => sprintf('%02d:00:00', $hora),
            'fin' => sprintf('%02d:00:00', $hora + 1),
        ];
    }
}
