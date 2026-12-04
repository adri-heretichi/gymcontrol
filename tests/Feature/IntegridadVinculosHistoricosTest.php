<?php

namespace Tests\Feature;

use App\Models\Asistencia;
use App\Models\AsistenciaClase;
use App\Models\Disciplina;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IntegridadVinculosHistoricosTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_base_rechaza_vinculos_cruzados_y_conserva_la_identidad_de_la_clase(): void
    {
        $socio = $this->socio('99001001');
        $otro = $this->socio('99001002');
        $disciplina = Disciplina::create(['nombre' => 'Funcional QA', 'estado' => 'activo']);
        $grupo = Grupo::create(['disciplina_id' => $disciplina->id, 'nombre' => 'A', 'cupo_maximo' => 15]);
        $distinto = Grupo::create(['disciplina_id' => $disciplina->id, 'nombre' => 'B', 'cupo_maximo' => 15]);
        $permanencia = Asistencia::create(['socio_id' => $socio->id, 'fecha' => '2026-12-09', 'hora_ingreso' => '15:00:00']);
        $permanenciaAjena = Asistencia::create(['socio_id' => $otro->id, 'fecha' => '2026-12-09', 'hora_ingreso' => '15:00:00']);
        $inscripcion = Inscripcion::create(['socio_id' => $socio->id, 'grupo_id' => $grupo->id, 'fecha_inscripcion' => '2026-12-09']);
        $clase = [
            'socio_id' => $socio->id, 'grupo_id' => $grupo->id, 'fecha' => '2026-12-09',
            'hora_inicio_programada' => '15:00:00', 'estado' => 'puntual',
        ];

        $this->rechaza(fn () => DB::table('asistencias_clases')->insert($clase + ['asistencia_id' => $permanenciaAjena->id]));
        $this->rechaza(fn () => DB::table('asistencias_clases')->insert(array_replace($clase, [
            'grupo_id' => $distinto->id, 'inscripcion_id' => $inscripcion->id,
        ])));

        $primera = AsistenciaClase::create($clase + ['asistencia_id' => $permanencia->id, 'inscripcion_id' => $inscripcion->id]);
        AsistenciaClase::create(array_replace($clase, ['hora_inicio_programada' => '16:00:00', 'asistencia_id' => $permanencia->id]));
        $ausencia = AsistenciaClase::create(array_replace($clase, [
            'hora_inicio_programada' => '17:00:00', 'estado' => 'ausencia_confirmada',
        ]));
        $this->assertSame(2, $permanencia->asistenciasClases()->count());
        $this->assertNull($ausencia->asistencia_id);
        $this->rechaza(fn () => DB::table('asistencias')->where('id', $permanencia->id)->update(['socio_id' => $otro->id]));

        $solicitud = [
            'socio_id' => $socio->id, 'grupo_id' => $grupo->id, 'inscripcion_id' => $inscripcion->id,
            'solicitante_id' => User::factory()->create()->id,
            'tipo' => Solicitud::TIPO_BAJA_INSCRIPCION, 'descripcion' => 'Baja solicitada',
        ];
        $this->rechaza(fn () => DB::table('solicitudes')->insert(array_replace($solicitud, ['socio_id' => $otro->id])));
        $historial = Solicitud::create($solicitud);
        $inscripcion->delete();
        $permanencia->delete();

        $this->assertNull($primera->refresh()->asistencia_id);
        $this->assertNull($primera->inscripcion_id);
        $this->assertSame($socio->id, $primera->socio_id);
        $this->assertNull($historial->refresh()->inscripcion_id);
        $this->assertSame($grupo->id, $historial->grupo_id);
        $this->assertSame($socio->id, $historial->socio_id);
    }

    private function socio(string $dni): Socio
    {
        return Socio::create([
            'dni' => $dni, 'nombre' => 'Socio', 'apellido' => 'QA', 'sexo' => 'M',
            'token' => $dni, 'fecha_alta' => '2026-12-01', 'estado' => 'activo',
        ]);
    }

    private function rechaza(callable $operacion): void
    {
        try {
            $operacion();
        } catch (QueryException $e) {
            $this->assertStringContainsString('Vinculo historico invalido', $e->getMessage());

            return;
        }

        $this->fail('La base aceptó un vínculo inconsistente.');
    }
}
