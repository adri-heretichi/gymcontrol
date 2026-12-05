<?php

namespace Tests\Feature;

use App\Models\Disciplina;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Pago;
use App\Models\PagoDetalle;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SocioEstadoListadoTest extends TestCase
{
    use RefreshDatabase;

    private User $duena;
    private Grupo $grupo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->duena = User::factory()->create(['rol' => 'admin']);
        $disciplina = Disciplina::create(['nombre' => 'Funcional', 'estado' => 'activa']);
        $this->grupo = Grupo::create([
            'disciplina_id' => $disciplina->id,
            'nombre' => 'Grupo de prueba',
            'cupo_maximo' => 10,
            'estado' => 'activo',
        ]);
    }

    public function test_listado_distingue_estado_administrativo_de_las_etapas_de_acceso(): void
    {
        $preliminar = $this->crearSocio('Preliminar');
        $pendienteInscripcion = $this->crearSocio('Inscripción pendiente');
        $pendientePago = $this->crearSocio('Pago pendiente', 'no_requerido');
        $decisionPendiente = $this->crearSocio('Decisión pendiente');
        $documentacionPendiente = $this->crearSocio('Documento pendiente', 'requerido');
        $requisitosCompletos = $this->crearSocio('Requisitos completos', 'no_requerido');
        $inactivo = $this->crearSocio('Inactivo', 'no_requerido', 'inactivo');

        $this->crearInscripcion($pendienteInscripcion, Inscripcion::ESTADO_PENDIENTE);
        $this->crearInscripcion($pendientePago, Inscripcion::ESTADO_APROBADA);

        $this->crearInscripcionConPago($decisionPendiente);
        $this->crearInscripcionConPago($documentacionPendiente);
        $this->crearInscripcionConPago($requisitosCompletos);

        $this->actingAs($this->duena)
            ->get('/socios')
            ->assertOk()
            ->assertSee('Activo')
            ->assertSee('Inactivo')
            ->assertSee('Registro preliminar')
            ->assertSee('Inscripción pendiente')
            ->assertSee('Cobertura pendiente')
            ->assertSee('Revisión pendiente')
            ->assertSee('Habilitado');

        $this->assertSame('activo', $preliminar->fresh()->estado);
        $this->assertSame('inactivo', $inactivo->fresh()->estado);
    }

    public function test_duena_ve_ambos_pendientes_en_orden_de_alta_y_conserva_busqueda(): void
    {
        $recepcion = User::factory()->create(['rol' => 'recepcionista']);
        $normal = $this->crearSocio('Caso normal', 'no_requerido');
        $pendiente = $this->crearSocio('Caso pendiente');
        $solicitud = $pendiente->solicitudes()->create([
            'solicitante_id' => $recepcion->id,
            'tipo' => Solicitud::TIPO_EXCEPCION_MEDICA,
            'descripcion' => 'Revisión de prueba',
            'estado' => Solicitud::ESTADO_PENDIENTE,
        ]);

        $this->actingAs($this->duena)->get('/socios?buscar=Caso')
            ->assertOk()
            ->assertSeeInOrder(['Caso pendiente', 'Decisión médica pendiente', 'Revisión administrativa pendiente', 'Caso normal'])
            ->assertSee('Ver ficha');

        $pendiente->update(['decision_medica' => 'no_requerido']);
        $this->get('/socios?buscar=Caso')
            ->assertSeeInOrder([$pendiente->nombre, 'Revisión administrativa pendiente', $normal->nombre])
            ->assertDontSee('Decisión médica pendiente');

        $solicitud->update(['estado' => Solicitud::ESTADO_RECHAZADA, 'revisado_por' => $this->duena->id, 'fecha_decision' => now()]);
        // Orden aprobado (PR #25): el alta más reciente primero; el estado ya no reordena el listado.
        $this->get('/socios?buscar=Caso')
            ->assertSeeInOrder([$pendiente->nombre, $normal->nombre])
            ->assertDontSee('Revisión administrativa pendiente');
        $this->get('/socios?buscar=Caso&orden=alfabetico')
            ->assertSeeInOrder([$normal->nombre, $pendiente->nombre]);
        $this->get('/socios?buscar=normal')->assertSee('Caso normal')->assertDontSee('Caso pendiente');
    }

    public function test_recepcion_ve_aprobaciones_y_solicitudes_propias_en_orden_de_alta_sin_mezclar_cuentas(): void
    {
        $recepcion = User::factory()->create(['rol' => 'recepcionista']);
        $otraRecepcion = User::factory()->create(['rol' => 'recepcionista']);
        $normal = $this->crearSocio('Caso normal', 'no_requerido');
        $resuelto = $this->crearSocio('Caso resuelto', 'no_requerido');
        $aprobado = $this->crearSocio('Caso aprobado', 'no_requerido');

        $this->crearInscripcion($aprobado, Inscripcion::ESTADO_APROBADA);
        $resuelto->solicitudes()->create([
            'solicitante_id' => $recepcion->id,
            'tipo' => Solicitud::TIPO_EXCEPCION_MEDICA,
            'descripcion' => 'Revisión de prueba',
            'estado' => Solicitud::ESTADO_APROBADA,
            'datos_solicitud' => ['decision_medica' => 'no_requerido'],
            'revisado_por' => $this->duena->id,
            'fecha_decision' => now()->addSecond(),
        ]);

        $this->actingAs($recepcion)->get('/socios')
            ->assertOk()
            ->assertSeeInOrder([$aprobado->nombre, 'Inscripción aprobada', 'Cobertura pendiente',
                $resuelto->nombre, 'Revisión médica resuelta · No requiere certificado', $normal->nombre]);
        $this->get('/socios?orden=alfabetico')
            ->assertSeeInOrder([$aprobado->nombre, $normal->nombre, $resuelto->nombre, 'Revisión médica resuelta · No requiere certificado']);
        $this->actingAs($otraRecepcion)->get('/socios')
            ->assertSeeInOrder([$aprobado->nombre, $resuelto->nombre, $normal->nombre])
            ->assertDontSee('Revisión médica resuelta');
    }

    public function test_recepcion_ve_consultar_con_la_duena_en_lugar_de_etiquetas_medicas(): void
    {
        $recepcion = User::factory()->create(['rol' => 'recepcionista']);
        $decisionPendiente = $this->crearSocio('Decisión pendiente');
        $documentacionPendiente = $this->crearSocio('Documento pendiente', 'requerido');
        $this->crearInscripcionConPago($decisionPendiente);
        $this->crearInscripcionConPago($documentacionPendiente);

        $this->actingAs($recepcion)->get('/socios')
            ->assertOk()
            ->assertSeeInOrder([$decisionPendiente->nombre, 'Consultar con la dueña'])
            ->assertSeeInOrder([$documentacionPendiente->nombre, 'Consultar con la dueña'])
            ->assertDontSee('Revisión pendiente')
            ->assertDontSee('Pendiente de decisión médica')
            ->assertDontSee('Documentación médica pendiente');

        $this->actingAs($this->duena)->get('/socios')
            ->assertOk()
            ->assertSee('Revisión pendiente')
            ->assertDontSee('Consultar con la dueña');
    }

    private function crearSocio(string $nombre, string $decision = 'pendiente', string $estado = 'activo'): Socio
    {
        static $numero = 0;
        $numero++;

        return Socio::create([
            'nombre' => $nombre,
            'apellido' => 'Prueba',
            'dni' => str_pad((string) $numero, 8, '0', STR_PAD_LEFT),
            'sexo' => 'F',
            'token' => 'ESTADO-' . $numero,
            'fecha_alta' => today()->toDateString(),
            'estado' => $estado,
            'decision_medica' => $decision,
        ]);
    }

    private function crearInscripcion(Socio $socio, string $estado): Inscripcion
    {
        return Inscripcion::create([
            'socio_id' => $socio->id,
            'grupo_id' => $this->grupo->id,
            'fecha_inscripcion' => today()->toDateString(),
            'estado' => $estado,
            'aprobado_por' => $estado === Inscripcion::ESTADO_APROBADA ? $this->duena->id : null,
            'aprobado_at' => $estado === Inscripcion::ESTADO_APROBADA ? now() : null,
        ]);
    }

    private function crearInscripcionConPago(Socio $socio): void
    {
        $inscripcion = $this->crearInscripcion($socio, Inscripcion::ESTADO_APROBADA);
        $pago = Pago::create([
            'socio_id' => $socio->id,
            'operador_id' => $this->duena->id,
            'fecha_pago' => today()->toDateString(),
            'importe' => 10000,
            'metodo_pago' => 'efectivo',
            'estado' => Pago::ESTADO_ACTIVO,
        ]);

        PagoDetalle::create([
            'pago_id' => $pago->id,
            'inscripcion_id' => $inscripcion->id,
            'concepto' => 'Cobertura de prueba',
            'fecha_inicio_cobertura' => today()->startOfMonth()->toDateString(),
            'fecha_fin_cobertura' => today()->endOfMonth()->toDateString(),
            'subtotal' => 10000,
            'estado_cobertura' => PagoDetalle::COBERTURA_VIGENTE,
        ]);
    }
}
