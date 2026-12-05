<?php

namespace Tests\Feature;

use App\Models\Asistencia;
use App\Models\AptoFisico;
use App\Models\Auditoria;
use App\Models\Disciplina;
use App\Models\Grupo;
use App\Models\GrupoHorario;
use App\Models\Inscripcion;
use App\Models\Membresia;
use App\Models\Pago;
use App\Models\PagoDetalle;
use App\Models\Socio;
use App\Models\User;
use App\Services\ControlAccesoService;
use App\Services\CredencialService;
use App\Services\PagoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class NucleoFuncionalControlAccesoTest extends TestCase
{
    use RefreshDatabase;

    private User $duena;
    private User $recepcionista;
    private Membresia $membresia;
    private Socio $socio;
    private Disciplina $disciplina;
    private Grupo $grupo;
    private Inscripcion $inscripcion;
    private PagoDetalle $cobertura;
    private ControlAccesoService $control;
    private Carbon $momento;
    private int $secuencia = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'America/Argentina/Buenos_Aires']);
        $this->momento = Carbon::parse('2026-11-09 18:30:00', config('app.timezone'));
        Carbon::setTestNow($this->momento);

        $this->duena = User::create([
            'name' => 'Dueña acceso',
            'email' => 'duena-acceso@test.com',
            'password' => 'password',
            'rol' => 'admin',
        ]);
        $this->recepcionista = User::create([
            'name' => 'Recepción acceso',
            'email' => 'recepcion-acceso@test.com',
            'password' => 'password',
            'rol' => 'recepcionista',
        ]);
        $this->membresia = Membresia::create([
            'nombre' => 'Membresía acceso',
            'precio' => 30000,
            'duracion_dias' => 30,
            'estado' => 'activo',
        ]);

        $this->disciplina = $this->crearDisciplina('Funcional');
        $this->grupo = $this->crearGrupo($this->disciplina, 'Funcional tarde');
        $this->agregarHorario($this->grupo, 'lunes', '18:00:00', '19:00:00');
        $this->socio = $this->crearSocio([
            'pin' => '123456',
            'qr_token' => str_repeat('a', 64),
            'estado_credencial' => CredencialService::ESTADO_ACTIVO,
            'decision_medica' => 'no_requerido',
        ]);
        $this->inscripcion = $this->crearInscripcion($this->socio, $this->grupo);
        $this->cobertura = $this->crearCobertura($this->inscripcion);
        $this->control = app(ControlAccesoService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pin_and_new_qr_share_read_only_access_evaluation(): void
    {
        foreach ([
            [ControlAccesoService::METODO_PIN, $this->socio->pin],
            [ControlAccesoService::METODO_QR, $this->socio->qr_token],
        ] as [$metodo, $identificador]) {
            $resultado = $this->control->evaluarAcceso($identificador, $metodo, null, $this->momento);

            $this->assertTrue($resultado['autorizado']);
            $this->assertSame($this->socio->id, $resultado['socio']->id);
            $this->assertSame($this->grupo->id, $resultado['actividad']['grupo_id']);
            $this->assertSame('lunes', $resultado['dia']);
            $this->assertSame(['dia' => 'lunes', 'hora_inicio' => '18:00', 'hora_fin' => '19:00'], $resultado['horario']);
        }

        $this->assertDatabaseCount('asistencias', 0);
    }

    public function test_missing_revoked_and_legacy_credentials_are_rejected(): void
    {
        $missing = $this->control->evaluarAcceso('999999', ControlAccesoService::METODO_PIN, null, $this->momento);
        $this->assertSame('credencial_invalida', $missing['codigo']);

        $legacy = $this->control->evaluarAcceso($this->socio->token, ControlAccesoService::METODO_QR, null, $this->momento);
        $this->assertSame('credencial_legada', $legacy['codigo']);
        $this->assertFalse($legacy['autorizado']);

        $qrAnterior = $this->socio->qr_token;
        app(CredencialService::class)->revocarCredenciales($this->socio, $this->duena, 'Prueba de revocación');
        $revocada = $this->control->evaluarAcceso($qrAnterior, ControlAccesoService::METODO_QR, null, $this->momento);
        $this->assertSame('credencial_revocada', $revocada['codigo']);
    }

    public function test_inactive_member_and_pending_enrollment_are_denied(): void
    {
        $this->socio->update(['estado' => 'inactivo']);
        $inactivo = $this->control->evaluarAcceso($this->socio->pin, 'pin', $this->grupo->id, $this->momento);
        $this->assertSame('socio_inactivo', $inactivo['codigo']);

        $socioPendiente = $this->crearSocio([
            'pin' => '234567',
            'qr_token' => str_repeat('b', 64),
            'estado_credencial' => CredencialService::ESTADO_ACTIVO,
            'decision_medica' => 'no_requerido',
        ]);
        $pendiente = $this->crearInscripcion($socioPendiente, $this->grupo, Inscripcion::ESTADO_PENDIENTE);
        $this->crearCobertura($pendiente);

        $resultado = $this->control->evaluarAcceso($socioPendiente->pin, 'pin', $this->grupo->id, $this->momento);
        $this->assertSame('inscripcion_pendiente', $resultado['codigo']);

        $socioSinInscripcion = $this->crearSocio([
            'pin' => '345678',
            'qr_token' => str_repeat('c', 64),
            'estado_credencial' => CredencialService::ESTADO_ACTIVO,
            'decision_medica' => 'no_requerido',
        ]);
        $sinInscripcion = $this->control->evaluarAcceso($socioSinInscripcion->pin, 'pin', null, $this->momento);
        $this->assertSame('inscripcion_inexistente', $sinInscripcion['codigo']);
    }

    public function test_rejected_and_dropped_enrollments_never_authorize_access(): void
    {
        foreach ([Inscripcion::ESTADO_RECHAZADA, Inscripcion::ESTADO_BAJA] as $index => $estado) {
            $socio = $this->crearSocio([
                'pin' => '45678' . $index,
                'qr_token' => str_repeat($index === 0 ? 'd' : 'e', 64),
                'estado_credencial' => CredencialService::ESTADO_ACTIVO,
                'decision_medica' => 'no_requerido',
            ]);
            $inscripcion = $this->crearInscripcion($socio, $this->grupo, $estado);
            $this->crearCobertura($inscripcion);

            $resultado = $this->control->evaluarAcceso(
                $socio->pin,
                'pin',
                $this->grupo->id,
                $this->momento
            );

            $this->assertFalse($resultado['autorizado']);
            $this->assertSame('inscripcion_inexistente', $resultado['codigo']);
        }
    }

    public function test_approved_enrollment_and_current_discipline_coverage_authorize_access(): void
    {
        $resultado = $this->control->evaluarAcceso($this->socio->pin, 'pin', $this->grupo->id, $this->momento);

        $this->assertTrue($resultado['autorizado']);
        $this->assertSame($this->disciplina->id, $resultado['actividad']['disciplina_id']);
        $this->assertSame(PagoDetalle::COBERTURA_VIGENTE, $this->cobertura->estado_cobertura);
    }

    public function test_general_membership_is_not_required_when_enrollment_coverage_and_schedule_are_valid(): void
    {
        $this->socio->update([
            'membresia_id' => null,
            'fecha_vencimiento' => null,
        ]);

        $resultado = $this->control->evaluarAcceso(
            $this->socio->pin,
            ControlAccesoService::METODO_PIN,
            $this->grupo->id,
            $this->momento
        );

        $this->assertTrue($resultado['autorizado']);
    }

    public function test_expired_or_other_discipline_coverage_does_not_authorize_access(): void
    {
        $this->cobertura->update([
            'fecha_inicio_cobertura' => '2026-10-01',
            'fecha_fin_cobertura' => '2026-11-08',
        ]);
        $vencida = $this->control->evaluarAcceso($this->socio->pin, 'pin', $this->grupo->id, $this->momento);
        $this->assertSame('cuota_vencida', $vencida['codigo']);

        $otraDisciplina = $this->crearDisciplina('Kickboxing');
        $otroGrupo = $this->crearGrupo($otraDisciplina, 'Kickboxing tarde');
        $this->agregarHorario($otroGrupo, 'lunes', '18:00:00', '19:00:00');
        $otraInscripcion = $this->crearInscripcion($this->socio, $otroGrupo);
        $this->crearCobertura($otraInscripcion);
        $sinCoberturaFuncional = $this->control->evaluarAcceso(
            $this->socio->pin,
            'pin',
            $this->grupo->id,
            $this->momento
        );
        $this->assertSame('cuota_vencida', $sinCoberturaFuncional['codigo']);

        $socioSinCobertura = $this->crearSocio([
            'pin' => '456789',
            'qr_token' => str_repeat('d', 64),
            'estado_credencial' => CredencialService::ESTADO_ACTIVO,
            'decision_medica' => 'no_requerido',
        ]);
        $this->crearInscripcion($socioSinCobertura, $this->grupo);
        $sinPago = $this->control->evaluarAcceso($socioSinCobertura->pin, 'pin', $this->grupo->id, $this->momento);
        $this->assertSame('sin_cobertura', $sinPago['codigo']);

        app(PagoService::class)->registrarPago(
            $socioSinCobertura,
            [[
                'inscripcion_id' => $socioSinCobertura->inscripciones()->firstOrFail()->id,
                'concepto' => 'Cuota del día',
                'fecha_inicio' => $this->momento->toDateString(),
                'fecha_fin' => $this->momento->copy()->endOfMonth()->toDateString(),
                'subtotal' => 30000,
            ]],
            'transferencia',
            $this->recepcionista,
            referencia: 'ACCESO-PRUEBA',
            fechaPago: $this->momento->toDateString()
        );

        $habilitadoTrasPago = $this->control->evaluarAcceso(
            $socioSinCobertura->pin,
            'pin',
            $this->grupo->id,
            $this->momento
        );
        $this->assertTrue($habilitadoTrasPago['autorizado']);

        $entradaTrasPago = $this->control->registrarIngreso(
            $socioSinCobertura->pin,
            ControlAccesoService::METODO_PIN,
            $this->grupo->id,
            $this->recepcionista->id,
            $this->momento,
            'pin_recepcion'
        );
        $this->assertTrue($entradaTrasPago['autorizado']);
        $this->assertSame('pin_recepcion', $entradaTrasPago['asistencia']->metodo_acceso);
    }

    public function test_pending_medical_decision_and_required_missing_or_expired_certificate_are_denied(): void
    {
        $this->socio->update(['decision_medica' => 'pendiente']);
        $pendiente = $this->control->evaluarAcceso($this->socio->pin, 'pin', $this->grupo->id, $this->momento);
        $this->assertSame('decision_medica_pendiente', $pendiente['codigo']);

        $this->socio->update(['decision_medica' => 'requerido']);
        $faltante = $this->control->evaluarAcceso($this->socio->pin, 'pin', $this->grupo->id, $this->momento);
        $this->assertSame('certificado_faltante', $faltante['codigo']);

        $this->crearCertificado('2026-10-01');
        $vencido = $this->control->evaluarAcceso($this->socio->pin, 'pin', $this->grupo->id, $this->momento);
        $this->assertSame('certificado_vencido', $vencido['codigo']);
    }

    public function test_medical_document_pending_owner_approval_denies_access(): void
    {
        $this->socio->update(['decision_medica' => 'requerido']);
        AptoFisico::create([
            'socio_id' => $this->socio->id,
            'archivo' => null,
            'fecha_emision' => '2026-11-01',
            'fecha_vencimiento' => '2027-11-01',
            'estado' => AptoFisico::ESTADO_PENDIENTE_REVISION,
        ]);

        $resultado = $this->control->evaluarAcceso(
            $this->socio->pin,
            ControlAccesoService::METODO_PIN,
            $this->grupo->id,
            $this->momento
        );

        $this->assertFalse($resultado['autorizado']);
        $this->assertSame('certificado_pendiente_aprobacion', $resultado['codigo']);
        $this->assertStringContainsString('aprobación de la dueña', $resultado['mensaje']);
    }

    public function test_operational_surfaces_hide_medical_denial_details(): void
    {
        $this->socio->update(['decision_medica' => 'requerido']);

        $this->actingAs($this->recepcionista);
        Livewire::test(\App\Livewire\ControlAcceso::class)
            ->set('identificador', $this->socio->pin)
            ->call('consultar')
            ->assertSee('No habilitado. Consultar con la dueña.')
            ->assertDontSee('certificado médico');

        $token = $this->recepcionista->createToken('test-token')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson(route('api.control-acceso.scan'), [
                'identificador' => $this->socio->pin,
                'metodo' => 'pin',
                'accion' => 'ingreso',
                'grupo_id' => $this->grupo->id,
            ])
            ->assertForbidden()
            ->assertJsonPath('data.codigo', 'requisitos_pendientes')
            ->assertJsonPath('data.mensaje', 'No habilitado. Consultar con la dueña.')
            ->assertDontSee('certificado médico');

        Http::fake();
        Livewire::test(\App\Livewire\TerminalAcceso::class)
            ->call('seleccionarOperacion', 'ingreso')
            ->set('pin', $this->socio->pin)
            ->call('procesar')
            ->assertSee('No habilitado. Consultar con la dueña.')
            ->assertDontSee('certificado médico');

        $this->get(route('terminal.scan', $this->socio->qr_token))
            ->assertForbidden()
            ->assertSee('No habilitado. Consultar con la dueña.')
            ->assertDontSee('certificado médico');
    }

    public function test_certificate_is_valid_on_its_expiration_date_and_no_requirement_is_silent(): void
    {
        $this->socio->update(['decision_medica' => 'requerido']);
        $this->crearCertificado('2026-11-09');
        $vigente = $this->control->evaluarAcceso($this->socio->pin, 'pin', $this->grupo->id, $this->momento);
        $this->assertTrue($vigente['autorizado']);
        $this->assertStringNotContainsString('médico', mb_strtolower($vigente['mensaje']));

        $this->socio->update(['decision_medica' => 'no_requerido']);
        $noRequerido = $this->control->evaluarAcceso($this->socio->pin, 'pin', $this->grupo->id, $this->momento);
        $this->assertTrue($noRequerido['autorizado']);
        $this->assertSame('Acceso autorizado.', $noRequerido['mensaje']);
    }

    public function test_wrong_day_time_and_disabled_group_are_denied(): void
    {
        $martes = $this->momento->copy()->addDay();
        $diaIncorrecto = $this->control->evaluarAcceso($this->socio->pin, 'pin', $this->grupo->id, $martes);
        $this->assertSame('fuera_de_horario', $diaIncorrecto['codigo']);
        $this->assertSame('Funcional tarde', $diaIncorrecto['actividad']['grupo']);
        $this->assertSame('lunes', $diaIncorrecto['horario']['dia']);
        $this->assertSame('18:00', $diaIncorrecto['horario']['hora_inicio']);

        $fueraDeHora = $this->control->evaluarAcceso(
            $this->socio->pin,
            'pin',
            $this->grupo->id,
            $this->momento->copy()->setTime(19, 0)
        );
        $this->assertSame('clase_finalizada', $fueraDeHora['codigo']);

        $this->grupo->update(['estado' => 'inactivo']);
        $inactivo = $this->control->evaluarAcceso($this->socio->pin, 'pin', $this->grupo->id, $this->momento);
        $this->assertSame('grupo_inactivo', $inactivo['codigo']);
    }

    public function test_full_group_does_not_block_members_already_enrolled(): void
    {
        for ($index = 0; $index < 14; $index++) {
            $socio = $this->crearSocio([
                'pin' => str_pad((string) (200000 + $index), 6, '0', STR_PAD_LEFT),
                'qr_token' => str_pad(dechex($index + 100), 64, '0', STR_PAD_LEFT),
                'estado_credencial' => CredencialService::ESTADO_ACTIVO,
                'decision_medica' => 'no_requerido',
            ]);
            $this->crearInscripcion($socio, $this->grupo);
        }

        $this->assertSame(15, $this->grupo->inscripciones()->where('estado', Inscripcion::ESTADO_APROBADA)->count());
        $resultado = $this->control->evaluarAcceso(
            $this->socio->pin,
            ControlAccesoService::METODO_PIN,
            $this->grupo->id,
            $this->momento
        );

        $this->assertTrue($resultado['autorizado']);
    }

    public function test_different_discipline_selection_returns_only_members_own_class_details(): void
    {
        $otraDisciplina = $this->crearDisciplina('Kickboxing');
        $otroGrupo = $this->crearGrupo($otraDisciplina, 'Kickboxing tarde');

        $resultado = $this->control->evaluarAcceso(
            $this->socio->pin,
            ControlAccesoService::METODO_PIN,
            $otroGrupo->id,
            $this->momento
        );

        $this->assertSame('inscripcion_inexistente', $resultado['codigo']);
        $this->assertSame('Funcional tarde', $resultado['actividad']['grupo']);
        $this->assertSame('lunes', $resultado['horario']['dia']);
        $this->assertDatabaseCount('asistencias', 0);
    }

    public function test_ambiguous_activity_requires_explicit_group_selection(): void
    {
        $segundaDisciplina = $this->crearDisciplina('Yoga');
        $segundoGrupo = $this->crearGrupo($segundaDisciplina, 'Yoga tarde');
        $this->agregarHorario($segundoGrupo, 'lunes', '18:00:00', '19:00:00');
        $segundaInscripcion = $this->crearInscripcion($this->socio, $segundoGrupo);
        $this->crearCobertura($segundaInscripcion);

        $resultado = $this->control->evaluarAcceso($this->socio->pin, 'pin', null, $this->momento);
        $this->assertSame('actividad_ambigua', $resultado['codigo']);
        $this->assertCount(2, $resultado['actividad']['opciones']);
    }

    public function test_entry_window_boundaries_in_terminal_mobile_qr_and_reception(): void
    {
        Http::fake();
        $this->grupo->horarios()->update(['hora_inicio' => '15:00:00', 'hora_fin' => '16:00:00']);
        // Cada ingreso autorizado registra en la misma operación una sola asistencia a la
        // clase confirmada, vinculada a la permanencia; un rechazo no registra nada.
        $verificarClaseYLimpiar = function (bool $autorizado): void {
            $clases = \App\Models\AsistenciaClase::query()->get();
            $this->assertCount($autorizado ? 1 : 0, $clases);
            if ($autorizado) {
                $this->assertSame($this->grupo->id, $clases->first()->grupo_id);
                $this->assertSame('15:00:00', $clases->first()->hora_inicio_programada);
                $this->assertSame(Asistencia::query()->value('id'), $clases->first()->asistencia_id);
            }
            \App\Models\AsistenciaClase::query()->delete();
            Asistencia::query()->delete();
        };

        foreach ([
            '14:54:59' => 'Podés ingresar desde las 14:55.',
            '14:55:00' => null,
            '15:00:00' => null,
            '15:30:00' => null,
            '15:30:01' => 'Acceso denegado por tardanza. Consultá en Recepción por tu próximo turno',
            '16:00:00' => 'La clase ya finalizó.',
        ] as $hora => $motivo) {
            Carbon::setTestNow($this->momento->copy()->setTimeFromTimeString($hora));
            $terminal = Livewire::test(\App\Livewire\TerminalAcceso::class)
                ->call('seleccionarOperacion', 'ingreso')
                ->set('pin', $this->socio->pin)->call('procesar')
                ->assertSet('estadoAcceso', $motivo === null ? 'exito' : 'error');
            if ($motivo !== null) {
                $terminal->assertSee($motivo);
            }
            $this->assertSame($motivo === null ? $hora : null, Asistencia::query()->abierta()->value('hora_ingreso'));
            $verificarClaseYLimpiar($motivo === null);

            $qr = $this->post(route('terminal.scan.ingreso'), ['identificador' => $this->socio->qr_token])
                ->assertStatus($motivo === null ? 200 : 403);
            if ($motivo !== null) {
                $qr->assertSee($motivo);
            }
            $this->assertSame($motivo === null ? $hora : null, Asistencia::query()->abierta()->value('hora_ingreso'));
            $verificarClaseYLimpiar($motivo === null);

            $recepcion = Livewire::actingAs($this->recepcionista)->test(\App\Livewire\ControlAcceso::class)
                ->set('identificador', $this->socio->pin)->call('consultar');
            $this->assertDatabaseCount('asistencias', 0);
            if ($motivo === null) {
                $recepcion->assertSet('puedeConfirmarIngreso', true)
                    ->set('identificador', $this->socio->pin)->call('confirmarIngreso')
                    ->assertSet('estadoAcceso', 'exito');
            } else {
                $recepcion->assertSet('puedeConfirmarIngreso', false)->assertSee($motivo);
            }
            $this->assertSame($motivo === null ? $hora : null, Asistencia::query()->abierta()->value('hora_ingreso'));
            $verificarClaseYLimpiar($motivo === null);
        }

        $this->assertDatabaseCount('asistencias_clases', 0);

        Carbon::setTestNow($this->momento->copy()->setTime(15, 30));
        $confirmacion = Livewire::actingAs($this->recepcionista)->test(\App\Livewire\ControlAcceso::class)
            ->set('identificador', $this->socio->pin)->call('consultar')
            ->assertSet('puedeConfirmarIngreso', true);
        Carbon::setTestNow($this->momento->copy()->setTime(15, 30, 1));
        $confirmacion->set('identificador', $this->socio->pin)->call('confirmarIngreso')
            ->assertSet('estadoAcceso', 'error')->assertSee('Acceso denegado por tardanza');
        $this->assertDatabaseCount('asistencias', 0);

        $this->grupo->horarios()->update(['hora_fin' => '15:20:00']);
        $consulta = $this->control->evaluarAcceso($this->socio->pin, 'pin', null, $this->momento->copy()->setTime(15, 20));
        $this->assertSame('clase_finalizada', $consulta['codigo']);
    }

    public function test_reception_confirms_selected_group_and_evaluates_next_available_group(): void
    {
        $this->grupo->horarios()->update(['hora_inicio' => '15:00:00', 'hora_fin' => '16:00:00']);
        $otro = $this->crearGrupo($this->crearDisciplina('Otro turno'), 'Otro turno');
        $this->agregarHorario($otro, 'lunes', '15:30:00', '16:30:00');
        $this->crearCobertura($this->crearInscripcion($this->socio, $otro));
        Carbon::setTestNow($this->momento->copy()->setTime(15, 25));

        $recepcion = Livewire::actingAs($this->recepcionista)->test(\App\Livewire\ControlAcceso::class)
            ->set('identificador', $this->socio->pin)->call('consultar')
            ->assertSet('requiereSeleccionGrupo', true);
        $this->assertDatabaseCount('asistencias', 0);
        $recepcion->set('grupoSeleccionado', $otro->id)
            ->set('identificador', $this->socio->pin)->call('consultar')
            ->assertSet('grupoConfirmado', $otro->id)
            ->set('grupoSeleccionado', $this->grupo->id)
            ->set('identificador', $this->socio->pin)->call('confirmarIngreso')
            ->assertSet('estadoAcceso', 'exito');
        $evento = Auditoria::where('accion', 'acceso_autorizado')->sole();
        $this->assertSame($otro->id, $evento->datos_despues['grupo_id']);

        Asistencia::query()->delete();
        Http::fake();
        Livewire::test(\App\Livewire\TerminalAcceso::class)
            ->call('seleccionarOperacion', 'ingreso')
            ->set('pin', $this->socio->pin)->call('procesar')
            ->assertSee('Funcional tarde')->assertSee('Otro turno')
            ->set('grupoSeleccionado', $otro->id)
            ->set('pin', $this->socio->pin)->call('procesar')
            ->assertSet('actividadAcceso.grupo_id', $otro->id)
            ->assertSet('estadoAcceso', 'exito');

        Asistencia::query()->delete();
        $this->get(route('terminal.scan', $this->socio->qr_token))
            ->assertForbidden()->assertSee('Funcional tarde')->assertSee('Otro turno');
        $this->assertDatabaseCount('asistencias', 0);
        $this->post(route('terminal.scan.ingreso'), [
            'identificador' => $this->socio->qr_token,
            'grupo_id' => $otro->id,
        ])->assertOk()->assertSee('Otro turno');
        $this->assertSame($otro->id, Auditoria::where('accion', 'acceso_autorizado')->latest('id')->firstOrFail()->datos_despues['grupo_id']);

        Asistencia::query()->delete();
        $alFinalizar = $this->control->evaluarAcceso($this->socio->qr_token, 'qr', null, $this->momento->copy()->setTime(16, 0));
        $this->assertTrue($alFinalizar['autorizado']);
        $this->assertSame($otro->id, $alFinalizar['actividad']['grupo_id']);
    }

    public function test_duplicate_open_entry_is_denied_and_repeated_requests_create_one_entry(): void
    {
        $primera = $this->control->registrarIngreso($this->socio->pin, 'pin', $this->grupo->id, $this->recepcionista->id, $this->momento);
        $segunda = $this->control->registrarIngreso($this->socio->pin, 'pin', $this->grupo->id, $this->recepcionista->id, $this->momento);

        $this->assertTrue($primera['autorizado']);
        $this->assertSame('ingreso_duplicado', $segunda['codigo']);
        $this->assertSame(1, Asistencia::where('socio_id', $this->socio->id)->whereNull('hora_salida')->count());
    }

    public function test_midnight_closure_preserves_normal_exit_and_runs_only_once_per_stay(): void
    {
        $normal = $this->control->registrarIngreso($this->socio->pin, 'pin', $this->grupo->id, null, $this->momento)['asistencia'];
        $salida = $this->control->registrarSalida($this->socio, $this->recepcionista->id, $this->momento->copy()->addMinutes(40));
        $this->assertTrue($salida['autorizado']);
        $this->assertSame('19:10:00', $normal->fresh()->hora_salida);
        $this->assertSame(40, $normal->fresh()->tiempo_permanencia);

        $pendiente = Asistencia::create([
            'socio_id' => $this->socio->id,
            'fecha' => $this->momento->toDateString(),
            'hora_ingreso' => '19:30:00',
        ]);
        $medianoche = $this->momento->copy()->addDay()->startOfDay();
        Asistencia::create(['socio_id' => $this->crearSocio()->id, 'fecha' => $medianoche->toDateString(), 'hora_ingreso' => '00:00:00']);
        $retrasada = Asistencia::create([
            'socio_id' => $this->crearSocio()->id,
            'fecha' => $this->momento->copy()->subDays(2)->toDateString(),
            'hora_ingreso' => '19:45:00',
        ]);
        $this->artisan('permanencias:cerrar-vencidas')->expectsOutput('Permanencias cerradas por el sistema: 1')->assertSuccessful();
        $this->assertTrue($pendiente->fresh()->estaAbierta());
        $this->assertNotNull($retrasada->fresh()->cierre_automatico_at);

        Carbon::setTestNow($medianoche);
        $paneles = collect([$this->duena, $this->recepcionista])->map(
            fn (User $operador) => Livewire::actingAs($operador)->test(\App\Livewire\Dashboard::class)->assertSet('sociosEnSala', 2)
        );
        $this->artisan('permanencias:cerrar-vencidas')->expectsOutput('Permanencias cerradas por el sistema: 1')->assertSuccessful();
        $this->artisan('permanencias:cerrar-vencidas')->expectsOutput('Permanencias cerradas por el sistema: 0')->assertSuccessful();

        $cerrada = $pendiente->fresh();
        $this->assertSame($medianoche->toIso8601String(), $cerrada->cierre_automatico_at->toIso8601String());
        $this->assertNull($cerrada->hora_salida);
        $this->assertNull($cerrada->fecha_salida);
        $this->assertNull($cerrada->tiempo_permanencia);
        $this->assertSame('Desconocida', $cerrada->permanencia_formateada);
        $this->assertSame(40.0, (float) Asistencia::conPermanenciaVerificable()->avg('tiempo_permanencia'));
        $this->assertNull($normal->fresh()->cierre_automatico_at);
        $evento = Auditoria::where('accion', 'permanencia_cerrada_automaticamente')->where('auditable_id', $pendiente->id)->sole();
        $this->assertNull($evento->user_id);
        $this->assertSame('sistema', $evento->datos_despues['ejecutado_por']);
        $this->assertSame(Asistencia::MOTIVO_CIERRE_AUTOMATICO, $evento->datos_despues['motivo']);

        foreach ($paneles as $panel) {
            $panel->call('syncGymState', ['access'])->assertSet('sociosEnSala', 1);
        }
        foreach ([$this->duena, $this->recepcionista] as $operador) {
            Livewire::actingAs($operador)->test(\App\Livewire\Asistencias\ListarAsistencias::class)
                ->assertSee(Asistencia::MOTIVO_CIERRE_AUTOMATICO)
                ->assertSee('Desconocida');
        }
    }

    public function test_access_evaluation_does_not_replace_credentials(): void
    {
        $pin = $this->socio->pin;
        $qr = $this->socio->qr_token;

        $this->control->evaluarAcceso($pin, 'pin', $this->grupo->id, $this->momento);
        $this->socio->update(['decision_medica' => 'requerido']);
        $this->crearCertificado('2026-12-01');
        $this->control->evaluarAcceso($pin, 'pin', $this->grupo->id, $this->momento);

        $this->assertSame($pin, $this->socio->fresh()->pin);
        $this->assertSame($qr, $this->socio->fresh()->qr_token);
    }

    public function test_exit_is_allowed_after_coverage_expires(): void
    {
        $entrada = $this->control->registrarIngreso($this->socio->pin, 'pin', $this->grupo->id, null, $this->momento);
        $this->assertTrue($entrada['autorizado']);

        $this->cobertura->update([
            'fecha_inicio_cobertura' => '2026-10-01',
            'fecha_fin_cobertura' => '2026-11-08',
        ]);
        $salida = $this->control->registrarSalidaPorCredencial(
            $this->socio->qr_token,
            'qr',
            null,
            $this->momento->copy()->addHour()
        );

        $this->assertTrue($salida['autorizado']);
        $this->assertNotNull($entrada['asistencia']->fresh()->hora_salida);
    }

    public function test_exit_with_required_missing_certificate_allows_exit_but_not_reentry(): void
    {
        $this->comprobarSalidaConRequisitosIncumplidos(false);
    }

    public function test_exit_with_expired_coverage_and_required_missing_certificate_denies_reentry(): void
    {
        $this->comprobarSalidaConRequisitosIncumplidos(true);
    }

    private function comprobarSalidaConRequisitosIncumplidos(bool $vencerCobertura): void
    {
        $inicio = $this->momento->copy()->setTime(18, 10);
        $entrada = $this->control->registrarIngreso($this->socio->pin, 'pin', $this->grupo->id, null, $inicio);
        $this->assertTrue($entrada['autorizado']);
        $this->socio->update(['decision_medica' => 'requerido']);
        $this->assertSame(0, AptoFisico::where('socio_id', $this->socio->id)->count());
        if ($vencerCobertura) {
            $this->cobertura->update([
                'fecha_inicio_cobertura' => '2026-10-01',
                'fecha_fin_cobertura' => '2026-11-08',
            ]);
        }
        $momentoSalida = $inicio->copy()->addMinutes(15);
        $salida = $this->control->registrarSalidaPorCredencial($this->socio->qr_token, 'qr', $this->recepcionista->id, $momentoSalida);
        $this->assertTrue($salida['autorizado']);
        $this->assertSame(15, $entrada['asistencia']->fresh()->tiempo_permanencia);
        $reingreso = $this->control->registrarIngreso($this->socio->pin, 'pin', $this->grupo->id, null, $momentoSalida->copy()->addMinute());
        $this->assertFalse($reingreso['autorizado']);
        $this->assertSame($vencerCobertura ? 'cuota_vencida' : 'certificado_faltante', $reingreso['codigo']);
        $this->assertDatabaseCount('asistencias', 1);
        if ($vencerCobertura) {
            $this->cobertura->update(['fecha_fin_cobertura' => '2026-11-30']);
            $sinCertificado = $this->control->registrarIngreso($this->socio->pin, 'pin', $this->grupo->id, null, $momentoSalida->copy()->addMinute());
            $this->assertFalse($sinCertificado['autorizado']);
            $this->assertSame('certificado_faltante', $sinCertificado['codigo']);
        }
    }

    public function test_exit_with_expired_coverage_and_unapproved_certificate_allows_exit_but_not_reentry(): void
    {
        $inicio = $this->momento->copy()->setTime(18, 10);
        $entrada = $this->control->registrarIngreso($this->socio->pin, 'pin', $this->grupo->id, null, $inicio);
        $this->assertTrue($entrada['autorizado']);
        $this->socio->update(['decision_medica' => 'requerido']);
        AptoFisico::create([
            'socio_id' => $this->socio->id,
            'archivo' => null,
            'fecha_emision' => '2026-11-01',
            'fecha_vencimiento' => '2027-11-01',
            'estado' => AptoFisico::ESTADO_PENDIENTE_REVISION,
        ]);
        $this->cobertura->update([
            'fecha_inicio_cobertura' => '2026-10-01',
            'fecha_fin_cobertura' => '2026-11-08',
        ]);
        $momento = $inicio->copy()->addMinutes(15);
        $salida = $this->control->registrarSalidaPorCredencial($this->socio->pin, 'pin', $this->recepcionista->id, $momento);
        $this->assertTrue($salida['autorizado']);
        $this->assertSame(15, $entrada['asistencia']->fresh()->tiempo_permanencia);
        $reingreso = $this->control->registrarIngreso($this->socio->pin, 'pin', $this->grupo->id, null, $momento->copy()->addMinute());
        $this->assertFalse($reingreso['autorizado']);
        $this->assertSame('cuota_vencida', $reingreso['codigo']);
        $this->cobertura->update(['fecha_fin_cobertura' => '2026-11-30']);
        $reingreso = $this->control->registrarIngreso($this->socio->pin, 'pin', $this->grupo->id, null, $momento->copy()->addMinute());
        $this->assertFalse($reingreso['autorizado']);
        $this->assertSame('certificado_pendiente_aprobacion', $reingreso['codigo']);
        $this->assertDatabaseCount('asistencias', 1);
    }

    public function test_exit_crossing_midnight_preserves_dates_and_elapsed_minutes(): void
    {
        $entrada = $this->control->registrarIngreso($this->socio->pin, 'pin', $this->grupo->id, null, $this->momento);
        $this->assertTrue($entrada['autorizado']);
        $salida = $this->control->registrarSalida($this->socio, $this->recepcionista->id, $this->momento->copy()->addDay()->startOfDay()->addMinutes(15));
        $this->assertTrue($salida['autorizado']);
        $asistencia = $entrada['asistencia']->fresh();
        $this->assertSame('2026-11-09', $asistencia->fecha->toDateString());
        $this->assertSame('2026-11-10', $asistencia->fecha_salida->toDateString());
        $this->assertSame(345, $asistencia->tiempo_permanencia);
    }

    public function test_exit_after_more_than_24_hours_requires_review_without_closing_entry(): void
    {
        $entrada = $this->control->registrarIngreso($this->socio->pin, 'pin', $this->grupo->id, null, $this->momento);
        $this->assertTrue($entrada['autorizado']);
        $salida = $this->control->registrarSalida($this->socio, $this->recepcionista->id, $this->momento->copy()->addHours(24)->addMinute());
        $this->assertFalse($salida['autorizado']);
        $this->assertSame('permanencia_requiere_revision', $salida['codigo']);
        $this->assertNull($entrada['asistencia']->fresh()->hora_salida);
    }

    public function test_duplicate_exit_does_not_replace_the_first_exit(): void
    {
        $entrada = $this->control->registrarIngreso($this->socio->pin, 'pin', $this->grupo->id, null, $this->momento);
        $this->assertTrue($entrada['autorizado']);
        $primera = $this->control->registrarSalida($this->socio, $this->recepcionista->id, $this->momento->copy()->addMinutes(15));
        $this->assertTrue($primera['autorizado']);
        $segunda = $this->control->registrarSalida($this->socio, $this->recepcionista->id, $this->momento->copy()->addMinutes(30));
        $this->assertFalse($segunda['autorizado']);
        $this->assertSame('sin_ingreso_abierto', $segunda['codigo']);
        $this->assertSame(15, $entrada['asistencia']->fresh()->tiempo_permanencia);
        $this->assertDatabaseCount('asistencias', 1);
    }

    public function test_qr_get_is_read_only_and_legacy_qr_get_cannot_enter(): void
    {
        $this->get(route('terminal.scan', $this->socio->qr_token))->assertOk();
        $this->get(route('terminal.scan', $this->socio->token))->assertForbidden();

        $this->assertDatabaseCount('asistencias', 0);
        // Abrir el QR se audita solo como consulta, nunca como ingreso.
        $this->assertSame(2, Auditoria::where('accion', 'like', 'consulta_qr_%')->count());
        $this->assertSame(0, Auditoria::whereIn('accion', ['acceso_autorizado', 'acceso_denegado'])->count());
    }

    public function test_qr_get_does_not_register_an_entry_or_close_an_existing_permanence(): void
    {
        $entrada = $this->control->registrarIngreso(
            $this->socio->pin,
            ControlAccesoService::METODO_PIN,
            $this->grupo->id,
            null,
            $this->momento
        );
        $this->assertTrue($entrada['autorizado']);
        $auditCount = Auditoria::count();

        $this->get(route('terminal.scan', $this->socio->qr_token))
            ->assertForbidden()
            ->assertSee('Registrar salida');

        $this->assertNull($entrada['asistencia']->fresh()->hora_salida);
        $this->assertSame($auditCount + 1, Auditoria::count());
        $this->assertSame(1, Auditoria::where('accion', 'like', 'consulta_qr_%')->count());
        $this->assertSame(1, Asistencia::where('socio_id', $this->socio->id)->count());
    }

    public function test_new_qr_post_records_entry_through_the_shared_engine(): void
    {
        $this->get(route('terminal.scan', $this->socio->qr_token))
            ->assertOk()
            ->assertViewIs('terminal.scan-mobile')
            ->assertSee('Confirmar ingreso')
            ->assertSee('name="_token"', false);

        $response = $this->post(route('terminal.scan.ingreso'), [
            'identificador' => $this->socio->qr_token,
            'grupo_id' => $this->grupo->id,
        ]);
        $response->assertOk()
            ->assertViewIs('terminal.scan-mobile')
            ->assertSee('¡Bienvenido, Socio 1!')
            ->assertSee('Funcional');

        $replay = $this->post(route('terminal.scan.ingreso'), [
            'identificador' => $this->socio->qr_token,
            'grupo_id' => $this->grupo->id,
        ]);
        $replay->assertForbidden()
            ->assertViewIs('terminal.scan-mobile')
            ->assertSee('Ya existe un ingreso abierto');

        $this->assertDatabaseHas('asistencias', [
            'socio_id' => $this->socio->id,
            'metodo_acceso' => 'qr_movil',
            'hora_salida' => null,
        ]);
        $this->assertSame(1, Asistencia::where('socio_id', $this->socio->id)->count());
    }

    public function test_revoked_qr_can_only_close_an_existing_permanence(): void
    {
        $entrada = $this->control->registrarIngreso(
            $this->socio->pin,
            ControlAccesoService::METODO_PIN,
            $this->grupo->id,
            null,
            $this->momento
        );
        $tokenRevocado = $this->socio->qr_token;
        app(CredencialService::class)->revocarCredenciales($this->socio, $this->duena, 'QR extraviado');

        $this->get(route('terminal.scan', $tokenRevocado))
            ->assertForbidden()
            ->assertSee('Registrar salida')
            ->assertSee('ACCESO DENEGADO');
        $this->assertNull($entrada['asistencia']->fresh()->hora_salida);

        Carbon::setTestNow($this->momento->copy()->addMinute());
        $this->post(route('terminal.scan.salida'), ['identificador' => $tokenRevocado])
            ->assertOk()
            ->assertSee('Salida registrada');

        $this->assertNotNull($entrada['asistencia']->fresh()->hora_salida);
        $this->assertSame(1, Asistencia::where('socio_id', $this->socio->id)->count());

        // La salida queda auditada como «salida con credencial revocada».
        $salida = Auditoria::where('accion', 'salida_con_credencial_revocada')->firstOrFail();
        $this->assertSame($this->socio->id, $salida->auditable_id);
        $this->assertSame('salida', $salida->datos_despues['metodo']);
        $this->assertSame('salida_registrada', $salida->datos_despues['resultado']);
        $this->assertStringNotContainsString($tokenRevocado, Auditoria::all()->toJson());
    }

    public function test_misma_credencial_por_terminal_y_qr_casi_al_mismo_tiempo_genera_alerta(): void
    {
        $this->control->registrarIngreso($this->socio->pin, ControlAccesoService::METODO_PIN, $this->grupo->id, null, $this->momento);
        Carbon::setTestNow($this->momento->copy()->addSeconds(40));
        $this->post(route('terminal.scan.ingreso'), ['identificador' => $this->socio->qr_token, 'grupo_id' => $this->grupo->id]);

        $alertas = app(\App\Services\MonitorCredencialesService::class)->alertas();
        $this->assertSame(['terminal_y_qr'], array_column($alertas, 'tipo'));
        $this->assertStringContainsString('40 segundos', $alertas[0]['detalle']);

        Livewire::actingAs($this->duena)->test(\App\Livewire\Dashboard::class)
            ->assertSee('Credencial usada por Terminal y QR casi al mismo tiempo');
        Livewire::actingAs($this->recepcionista)->test(\App\Livewire\Dashboard::class)
            ->assertDontSee('Alertas de seguridad');
    }

    public function test_terminal_y_qr_separados_por_mas_de_dos_minutos_no_alertan(): void
    {
        $this->control->registrarIngreso($this->socio->pin, ControlAccesoService::METODO_PIN, $this->grupo->id, null, $this->momento);
        Carbon::setTestNow($this->momento->copy()->addMinutes(5));
        $this->get(route('terminal.scan', $this->socio->qr_token));

        $this->assertSame([], app(\App\Services\MonitorCredencialesService::class)->alertas());
    }

    public function test_qr_with_expired_payment_is_denied_without_creating_attendance(): void
    {
        $this->cobertura->update([
            'fecha_inicio_cobertura' => '2026-10-01',
            'fecha_fin_cobertura' => '2026-11-08',
        ]);

        $this->get(route('terminal.scan', $this->socio->qr_token))
            ->assertForbidden()
            ->assertSee('Cuota vencida. Regularizar en recepción.');
        $response = $this->post(route('terminal.scan.ingreso'), [
            'identificador' => $this->socio->qr_token,
            'grupo_id' => $this->grupo->id,
        ]);
        $response->assertForbidden()
            ->assertSee('Cuota vencida. Regularizar en recepción.');

        $this->assertDatabaseCount('asistencias', 0);
    }

    public function test_terminal_accepts_only_six_digit_pin_and_shows_minimal_access_details(): void
    {
        Http::fake();

        $component = Livewire::test(\App\Livewire\TerminalAcceso::class)
            ->call('seleccionarOperacion', 'ingreso')
            ->set('pin', '12345')
            ->call('procesar')
            ->assertHasErrors(['pin'])
            ->assertSet('pin', '');

        $component->set('pin', $this->socio->pin)
            ->call('procesar')
            ->assertSet('estadoAcceso', 'exito')
            ->assertSet('pin', '')
            ->assertSee('Funcional')
            ->assertSee('Lunes')
            ->assertDontSee('DNI')
            ->assertDontSee('Membresía')
            ->assertDontSee('Escanear QR');

        $this->assertSame(1, Asistencia::where('socio_id', $this->socio->id)->count());
    }

    public function test_terminal_registers_pin_entry_and_exit_with_the_same_credential(): void
    {
        Http::fake();
        $terminal = Livewire::test(\App\Livewire\TerminalAcceso::class)
            ->assertSee('Registrar ingreso')
            ->assertSee('Registrar salida')
            ->call('seleccionarOperacion', 'ingreso')
            ->set('pin', $this->socio->pin)
            ->call('procesar')
            ->assertSet('estadoAcceso', 'exito');

        $asistencia = Asistencia::where('socio_id', $this->socio->id)->sole();
        $terminal->call('resetState')
            ->call('seleccionarOperacion', 'ingreso')
            ->set('pin', $this->socio->pin)
            ->call('procesar')
            ->assertSet('estadoAcceso', 'error')
            ->assertSee('Ya existe un ingreso abierto para este socio.');
        $this->assertSame(1, Asistencia::where('socio_id', $this->socio->id)->count());

        Carbon::setTestNow($this->momento->copy()->addMinutes(25));
        $terminal->call('resetState')
            ->call('seleccionarOperacion', 'salida')
            ->set('pin', $this->socio->pin)
            ->call('procesar')
            ->assertSet('estadoAcceso', 'salida')
            ->assertSet('minutosPermanencia', 25)
            ->assertSet('salidaRegistradaEn', '09/11/2026 18:55:00')
            ->assertSee('Salida registrada')
            ->assertSee('09/11/2026 18:55:00')
            ->assertSee('25 minutos');

        $cerrada = $asistencia->fresh();
        $this->assertSame('pin_terminal', $cerrada->metodo_acceso);
        $this->assertSame('pin_terminal', $cerrada->metodo_salida);
        $this->assertSame($this->momento->toDateString(), $cerrada->fecha_salida->toDateString());
        $this->assertSame('18:55:00', $cerrada->hora_salida);
        $this->assertSame(25, $cerrada->tiempo_permanencia);
        $this->assertDatabaseHas('intentos_credencial', [
            'metodo' => 'pin',
            'canal' => 'terminal',
            'codigo' => 'salida_registrada',
        ]);
        $auditoriaSalida = Auditoria::where('tipo_evento', 'acceso')->latest('id')->firstOrFail();
        $this->assertSame('salida', $auditoriaSalida->datos_despues['metodo']);
        $this->assertSame('salida_registrada', $auditoriaSalida->datos_despues['resultado']);
    }

    public function test_terminal_reports_exit_without_open_entry_and_does_not_create_movement(): void
    {
        Http::fake();
        Livewire::test(\App\Livewire\TerminalAcceso::class)
            ->call('seleccionarOperacion', 'salida')
            ->set('pin', $this->socio->pin)
            ->call('procesar')
            ->assertSet('estadoAcceso', 'error')
            ->assertSee('Salida no registrada')
            ->assertSee('No hay un ingreso abierto para registrar la salida.');

        $this->assertDatabaseCount('asistencias', 0);
        $this->assertDatabaseHas('intentos_credencial', [
            'metodo' => 'pin',
            'canal' => 'terminal',
            'codigo' => 'sin_ingreso_abierto',
        ]);
    }

    public function test_terminal_exit_ignores_expired_coverage_medical_change_and_finished_class(): void
    {
        $entrada = $this->control->registrarIngreso(
            $this->socio->pin,
            ControlAccesoService::METODO_PIN,
            $this->grupo->id,
            null,
            $this->momento
        );
        $this->assertTrue($entrada['autorizado']);
        $this->cobertura->update([
            'fecha_inicio_cobertura' => '2026-10-01',
            'fecha_fin_cobertura' => '2026-11-08',
        ]);
        $this->socio->update(['decision_medica' => 'requerido']);
        Carbon::setTestNow($this->momento->copy()->setTime(20, 30));
        Http::fake();

        Livewire::test(\App\Livewire\TerminalAcceso::class)
            ->call('seleccionarOperacion', 'salida')
            ->set('pin', $this->socio->pin)
            ->call('procesar')
            ->assertSet('estadoAcceso', 'salida')
            ->assertSet('minutosPermanencia', 120);

        $this->assertSame(120, $entrada['asistencia']->fresh()->tiempo_permanencia);
        $this->assertSame('20:30:00', $entrada['asistencia']->fresh()->hora_salida);
    }

    public function test_terminal_allows_reentry_after_pin_exit_when_entry_rules_still_pass(): void
    {
        Carbon::setTestNow($this->momento->copy()->setTime(18, 10));
        Http::fake();
        $terminal = Livewire::test(\App\Livewire\TerminalAcceso::class)
            ->call('seleccionarOperacion', 'ingreso')
            ->set('pin', $this->socio->pin)
            ->call('procesar')
            ->assertSet('estadoAcceso', 'exito');

        Carbon::setTestNow($this->momento->copy()->setTime(18, 15));
        $terminal->call('resetState')
            ->call('seleccionarOperacion', 'salida')
            ->set('pin', $this->socio->pin)
            ->call('procesar')
            ->assertSet('estadoAcceso', 'salida');

        Carbon::setTestNow($this->momento->copy()->setTime(18, 20));
        $terminal->call('resetState')
            ->call('seleccionarOperacion', 'ingreso')
            ->set('pin', $this->socio->pin)
            ->call('procesar')
            ->assertSet('estadoAcceso', 'exito');

        $this->assertSame(2, Asistencia::where('socio_id', $this->socio->id)->count());
        $this->assertSame(1, Asistencia::where('socio_id', $this->socio->id)->abierta()->count());
    }

    public function test_terminal_pin_exit_closes_qr_and_reception_entries(): void
    {
        Http::fake();
        Carbon::setTestNow($this->momento->copy()->setTime(18, 10));
        $qrEntry = $this->control->registrarIngreso(
            $this->socio->qr_token,
            ControlAccesoService::METODO_QR,
            $this->grupo->id,
            null,
            $this->momento->copy()->setTime(18, 10),
            'qr_movil'
        );
        $this->assertTrue($qrEntry['autorizado']);

        Carbon::setTestNow($this->momento->copy()->setTime(18, 15));
        $terminal = Livewire::test(\App\Livewire\TerminalAcceso::class)
            ->call('seleccionarOperacion', 'salida')
            ->set('pin', $this->socio->pin)
            ->call('procesar')
            ->assertSet('estadoAcceso', 'salida');
        $this->assertSame('qr_movil', $qrEntry['asistencia']->fresh()->metodo_acceso);
        $this->assertSame('pin_terminal', $qrEntry['asistencia']->fresh()->metodo_salida);

        Carbon::setTestNow($this->momento->copy()->setTime(18, 20));
        $receptionEntry = $this->control->registrarIngreso(
            $this->socio->pin,
            ControlAccesoService::METODO_PIN,
            $this->grupo->id,
            $this->recepcionista->id,
            $this->momento->copy()->setTime(18, 20),
            'pin_recepcion',
            'recepcion'
        );
        $this->assertTrue($receptionEntry['autorizado']);

        Carbon::setTestNow($this->momento->copy()->setTime(18, 30));
        $terminal->call('resetState')
            ->call('seleccionarOperacion', 'salida')
            ->set('pin', $this->socio->pin)
            ->call('procesar')
            ->assertSet('estadoAcceso', 'salida');
        $this->assertSame('pin_recepcion', $receptionEntry['asistencia']->fresh()->metodo_acceso);
        $this->assertSame('pin_terminal', $receptionEntry['asistencia']->fresh()->metodo_salida);
    }

    public function test_terminal_keypad_preserves_leading_zeroes_and_rejects_wrong_six_digit_pin(): void
    {
        Http::fake();
        $this->socio->update(['pin' => '000123']);

        $component = Livewire::test(\App\Livewire\TerminalAcceso::class)
            ->call('seleccionarOperacion', 'ingreso');
        foreach (str_split('000123') as $digit) {
            $component->call('appendDigit', $digit);
        }
        $component->assertSet('pin', '000123')
            ->assertSee('Teclado numérico del PIN')
            ->call('procesar')
            ->assertSet('estadoAcceso', 'exito');

        $this->control->registrarSalida(
            $this->socio,
            null,
            $this->momento->copy()->addMinute()
        );
        $resultado = $this->control->registrarIngreso(
            '999999',
            ControlAccesoService::METODO_PIN,
            $this->grupo->id,
            null,
            $this->momento->copy()->addMinutes(2)
        );
        $this->assertFalse($resultado['autorizado']);
        $this->assertSame('credencial_invalida', $resultado['codigo']);
        $this->assertDatabaseHas('auditorias', [
            'tipo_evento' => 'acceso',
            'accion' => 'acceso_denegado',
        ]);
        $this->assertStringNotContainsString('999999', json_encode(
            Auditoria::where('tipo_evento', 'acceso')->latest('id')->firstOrFail()->datos_despues
        ));
    }

    public function test_reception_can_see_recent_denial_reason_without_pin_or_medical_details(): void
    {
        $this->socio->update(['decision_medica' => 'requerido']);
        $this->actingAs($this->recepcionista);

        Livewire::test(\App\Livewire\ControlAcceso::class)
            ->set('identificador', $this->socio->pin)
            ->call('consultar')
            ->assertSee('Últimos eventos de acceso')
            ->assertSee('No habilitado. Consultar con la dueña.')
            ->assertDontSee('certificado médico')
            ->assertDontSee($this->socio->pin);
    }

    public function test_reception_previews_then_confirms_pin_entry_and_can_select_a_group(): void
    {
        $this->actingAs($this->recepcionista);

        $component = Livewire::test(\App\Livewire\ControlAcceso::class)
            ->set('identificador', $this->socio->pin)
            ->call('consultar')
            ->assertSet('estadoAcceso', 'preparado')
            ->assertSet('puedeConfirmarIngreso', true);

        $this->assertDatabaseCount('asistencias', 0);

        $component->set('identificador', $this->socio->pin)
            ->call('confirmarIngreso')
            ->assertSet('estadoAcceso', 'exito')
            ->assertSet('identificador', '');
        $this->assertSame(1, Asistencia::where('socio_id', $this->socio->id)->count());

        $this->assertDatabaseHas('auditorias', [
            'user_id' => $this->recepcionista->id,
            'tipo_evento' => 'acceso',
            'accion' => 'acceso_autorizado',
        ]);
    }

    public function test_reception_must_select_an_activity_before_confirming_ambiguous_pin(): void
    {
        $otraDisciplina = $this->crearDisciplina('Yoga');
        $otroGrupo = $this->crearGrupo($otraDisciplina, 'Yoga tarde');
        $this->agregarHorario($otroGrupo, 'lunes', '18:00:00', '19:00:00');
        $inscripcion = $this->crearInscripcion($this->socio, $otroGrupo);
        $this->crearCobertura($inscripcion);
        $this->actingAs($this->recepcionista);

        Livewire::test(\App\Livewire\ControlAcceso::class)
            ->set('identificador', $this->socio->pin)
            ->call('consultar')
            ->assertSet('estadoAcceso', 'error')
            ->assertSet('requiereSeleccionGrupo', true)
            ->assertCount('opcionesActividad', 2);

        $this->assertDatabaseCount('asistencias', 0);
    }

    public function test_only_owner_and_reception_can_access_reception_control(): void
    {
        $otro = User::create([
            'name' => 'Usuario sin permiso',
            'email' => 'sin-permiso@test.com',
            'password' => 'password',
            'rol' => 'instructor',
        ]);

        $this->actingAs($otro)
            ->get(route('control-acceso'))
            ->assertForbidden();

        $this->assertDatabaseCount('asistencias', 0);
    }

    public function test_access_action_requires_operator_authorization_and_audits_without_credentials(): void
    {
        $payload = [
            'identificador' => $this->socio->pin,
            'metodo' => 'pin',
            'accion' => 'ingreso',
            'grupo_id' => $this->grupo->id,
        ];
        $this->postJson(route('api.control-acceso.scan'), $payload)->assertUnauthorized();

        $response = $this->actingAs($this->recepcionista)
            ->postJson(route('api.control-acceso.scan'), $payload)
            ->assertOk()
            ->assertJsonPath('data.autorizado', true);

        $auditoria = Auditoria::query()->where('accion', 'acceso_autorizado')->latest('id')->firstOrFail();
        $datos = json_encode($auditoria->datos_despues);
        $this->assertSame($this->recepcionista->id, $auditoria->user_id);
        $this->assertStringNotContainsString($this->socio->pin, $datos);
        $this->assertStringNotContainsString($this->socio->qr_token, $datos);
        $this->assertSame($this->socio->id, $response->json('data.socio.id'));

        $this->actingAs($this->recepcionista)
            ->postJson(route('api.control-acceso.scan'), array_merge($payload, ['identificador' => '999999']))
            ->assertForbidden()
            ->assertJsonPath('data.codigo', 'credencial_invalida');
        $denegada = Auditoria::query()->where('accion', 'acceso_denegado')->latest('id')->firstOrFail();
        $this->assertSame('credencial_invalida', $denegada->datos_despues['resultado']);
        $this->assertStringNotContainsString('999999', json_encode($denegada->datos_despues));
    }

    public function test_api_requires_explicit_method_and_action_instead_of_legacy_dni_toggle(): void
    {
        $token = $this->recepcionista->createToken('test')->plainTextToken;
        $this->withToken($token)
            ->postJson(route('api.asistencias.store'), [
                'socio_id' => $this->socio->id,
                'fecha' => $this->momento->toDateString(),
                'hora_ingreso' => $this->momento->format('H:i:s'),
            ])
            ->assertUnprocessable();

        $this->assertDatabaseCount('asistencias', 0);
    }

    private function crearSocio(array $atributos = []): Socio
    {
        $numero = ++$this->secuencia;

        return Socio::create(array_merge([
            'membresia_id' => $this->membresia->id,
            'nombre' => "Socio {$numero}",
            'apellido' => 'Acceso',
            'dni' => str_pad((string) $numero, 8, '0', STR_PAD_LEFT),
            'sexo' => 'M',
            'token' => 'legacy-' . $numero,
            'fecha_alta' => $this->momento->toDateString(),
            'estado' => 'activo',
            'decision_medica' => 'no_requerido',
            'estado_credencial' => CredencialService::ESTADO_SIN_EMITIR,
        ], $atributos));
    }

    private function crearDisciplina(string $nombre): Disciplina
    {
        return Disciplina::create(['nombre' => $nombre, 'estado' => 'activa']);
    }

    private function crearGrupo(Disciplina $disciplina, string $nombre): Grupo
    {
        return Grupo::create([
            'disciplina_id' => $disciplina->id,
            'nombre' => $nombre,
            'cupo_maximo' => 15,
            'estado' => 'activo',
        ]);
    }

    private function agregarHorario(Grupo $grupo, string $dia, string $inicio, string $fin): void
    {
        GrupoHorario::create([
            'grupo_id' => $grupo->id,
            'dia_semana' => $dia,
            'hora_inicio' => $inicio,
            'hora_fin' => $fin,
        ]);
    }

    private function crearInscripcion(
        Socio $socio,
        Grupo $grupo,
        string $estado = Inscripcion::ESTADO_APROBADA
    ): Inscripcion {
        return Inscripcion::create([
            'socio_id' => $socio->id,
            'grupo_id' => $grupo->id,
            'fecha_inscripcion' => $this->momento->toDateString(),
            'estado' => $estado,
            'aprobado_por' => $estado === Inscripcion::ESTADO_APROBADA ? $this->duena->id : null,
            'aprobado_at' => $estado === Inscripcion::ESTADO_APROBADA ? $this->momento : null,
        ]);
    }

    private function crearCobertura(Inscripcion $inscripcion): PagoDetalle
    {
        $pago = Pago::create([
            'socio_id' => $inscripcion->socio_id,
            'operador_id' => $this->duena->id,
            'fecha_pago' => $this->momento->toDateString(),
            'importe' => 30000,
            'metodo_pago' => 'efectivo',
            'estado' => Pago::ESTADO_ACTIVO,
        ]);

        return PagoDetalle::create([
            'pago_id' => $pago->id,
            'inscripcion_id' => $inscripcion->id,
            'concepto' => 'Cuota mensual',
            'fecha_inicio_cobertura' => '2026-11-01',
            'fecha_fin_cobertura' => '2026-11-30',
            'subtotal' => 30000,
            'estado_cobertura' => PagoDetalle::COBERTURA_VIGENTE,
        ]);
    }

    private function crearCertificado(string $vencimiento): void
    {
        $this->socio->aptosFisicos()->create([
            'archivo' => null,
            'fecha_emision' => '2026-10-01',
            'fecha_vencimiento' => $vencimiento,
            'estado' => 'vigente',
        ]);
    }
}
