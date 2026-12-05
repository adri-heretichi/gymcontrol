<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Livewire\Disciplinas\CrearDisciplina;
use App\Livewire\Socios\VerSocio;
use App\Models\Asistencia;
use App\Models\AsistenciaClase;
use App\Models\Auditoria;
use App\Models\Disciplina;
use App\Models\Grupo;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Models\User;
use App\Services\AccessActivityService;
use App\Services\CertificadoMedicoService;
use App\Support\Volver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class PanelesTiempoRealYNavegacionTest extends TestCase
{
    use RefreshDatabase;

    private User $duena;

    private User $recepcion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->duena = User::factory()->create(['rol' => 'admin']);
        $this->recepcion = User::factory()->create(['rol' => 'recepcionista']);
    }

    private function socio(string $nombre, string $dni, string $decision = 'pendiente'): Socio
    {
        return Socio::create(['nombre' => $nombre, 'apellido' => 'Panel', 'dni' => $dni, 'sexo' => 'F',
            'token' => 'panel-'.$dni, 'fecha_alta' => today()->toDateString(), 'estado' => 'activo',
            'estado_credencial' => 'sin_emitir', 'decision_medica' => $decision]);
    }

    public function test_alta_de_recepcion_aparece_en_decisiones_medicas_y_la_decision_la_resuelve_en_ambos_paneles(): void
    {
        // Los avisos en vivo de este flujo se comprueban en RealtimeSyncTest (requiere commits reales).
        $this->actingAs($this->recepcion);
        $socio = $this->socio('Lucía', '30111222');

        $solicitud = app(CertificadoMedicoService::class)->informarRevisionADuena($socio, $this->recepcion);

        $this->actingAs($this->duena);
        $panel = Livewire::test(Dashboard::class)
            ->assertSet('decisionesMedicasPendientes', 1)
            ->assertSee('Decisiones médicas pendientes')
            ->assertSee('Panel, Lucía')
            ->assertSee('volver='.urlencode('/dashboard#decisiones-medicas'), false)
            ->assertSee('#decision-medica', false);

        // La dueña abre la ficha desde el bloque y guarda «No requiere certificado».
        Livewire::withQueryParams(['volver' => '/dashboard#decisiones-medicas'])
            ->test(VerSocio::class, ['socio' => $socio])
            ->assertSet('volver', '/dashboard#decisiones-medicas')
            ->set('decision_medica_seleccionada', 'no_requerido')
            ->call('actualizarDecisionMedica')
            ->assertSee('Volver a Decisiones médicas pendientes');

        $this->assertSame('no_requerido', $socio->fresh()->decision_medica);
        $this->assertSame(Solicitud::ESTADO_APROBADA, $solicitud->fresh()->estado);

        // Sin recargar: la sincronización baja el contador y quita al socio de la lista.
        $panel->call('syncGymState', ['medical'])
            ->assertSet('decisionesMedicasPendientes', 0)
            ->assertSet('decisionesMedicasLista', [])
            ->assertSee('No hay decisiones médicas pendientes.');

        // Recepción ve el estado de su propia solicitud y no recibe datos médicos.
        $this->actingAs($this->recepcion);
        Livewire::test(Dashboard::class)
            ->assertSet('solicitudesPendientes', 0)
            ->assertSet('decisionesMedicasLista', [])
            ->assertSee('Aprobada')
            ->assertDontSee('Decisiones médicas pendientes');
    }

    public function test_asistencias_de_hoy_cuentan_socios_distintos_y_el_enlace_abre_el_dia_de_hoy(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-05 19:00', config('app.timezone')));
        $disciplina = Disciplina::create(['nombre' => 'Funcional', 'estado' => 'activa']);
        $grupoA = Grupo::create(['disciplina_id' => $disciplina->id, 'nombre' => 'Mañana', 'cupo_maximo' => 10, 'estado' => 'activo']);
        $grupoB = Grupo::create(['disciplina_id' => $disciplina->id, 'nombre' => 'Tarde', 'cupo_maximo' => 10, 'estado' => 'activo']);
        $ana = $this->socio('Ana', '30000001', 'no_requerido');
        $bea = $this->socio('Bea', '30000002', 'no_requerido');
        foreach ([[$ana, $grupoA, '08:00:00', 'puntual'], [$ana, $grupoB, '18:00:00', 'tarde'], [$bea, $grupoB, '18:00:00', 'pendiente'],
            [$bea, $grupoA, '08:00:00', 'ausencia_confirmada']] as [$socio, $grupo, $hora, $estado]) {
            AsistenciaClase::create(['socio_id' => $socio->id, 'grupo_id' => $grupo->id, 'fecha' => '2026-12-05',
                'hora_inicio_programada' => $hora, 'hora_marcado' => $hora, 'estado' => $estado, 'origen_registro' => 'pin_terminal']);
        }
        // Una clase de otro día no cuenta.
        AsistenciaClase::create(['socio_id' => $bea->id, 'grupo_id' => $grupoA->id, 'fecha' => '2026-12-04',
            'hora_inicio_programada' => '08:00:00', 'hora_marcado' => '08:00:00', 'estado' => 'puntual', 'origen_registro' => 'pin_terminal']);

        foreach ([$this->duena, $this->recepcion] as $usuario) {
            $this->actingAs($usuario);
            Livewire::test(Dashboard::class)
                ->assertSet('asistenciasClasesHoy', 2)
                ->assertSet('filasClaseHoy', 3)
                ->assertSee('Funcional · Mañana')->assertSee('Funcional · Tarde')
                ->assertSee(e(route('asistencias.index', ['periodo' => 'dia', 'dia' => '2026-12-05'])), false);
        }
        Carbon::setTestNow();
    }

    public function test_feed_ordena_por_momento_muestra_canal_y_grupo_de_la_salida_y_el_cierre_del_sistema(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-05 12:00', config('app.timezone')));
        $disciplina = Disciplina::create(['nombre' => 'Yoga', 'estado' => 'activa']);
        $grupo = Grupo::create(['disciplina_id' => $disciplina->id, 'nombre' => 'Grupo Sol', 'cupo_maximo' => 10, 'estado' => 'activo']);
        $socio = $this->socio('Carla', '30000003', 'no_requerido');
        $asistencia = Asistencia::create(['socio_id' => $socio->id, 'fecha' => '2026-12-05', 'hora_ingreso' => '09:00:00',
            'fecha_salida' => '2026-12-05', 'hora_salida' => '10:05:00', 'metodo_acceso' => 'qr_movil', 'metodo_salida' => 'pin_terminal']);
        $clase = AsistenciaClase::create(['socio_id' => $socio->id, 'grupo_id' => $grupo->id, 'fecha' => '2026-12-05',
            'hora_inicio_programada' => '09:00:00', 'hora_marcado' => '09:00:00', 'estado' => 'puntual', 'origen_registro' => 'qr_movil']);
        \DB::table('clase_permanencias')->insert(['asistencia_id' => $asistencia->id, 'clase_id' => $clase->id]);

        $registrar = function (string $accion, array $datos, string $momento, $entidad = null) use ($socio) {
            $auditoria = Auditoria::registrar(tipoEvento: 'acceso', accion: $accion, entidad: $entidad ?? $socio, datosDespues: $datos);
            Auditoria::whereKey($auditoria->id)->update(['created_at' => Carbon::parse($momento, config('app.timezone'))]);
        };
        $registrar('acceso_autorizado', ['metodo' => 'qr', 'origen' => 'qr_movil', 'grupo_id' => $grupo->id, 'asistencia_id' => $asistencia->id], '2026-12-05 09:00:00');
        // Salida histórica sin canal guardado: el canal se toma de la permanencia vinculada.
        $registrar('acceso_autorizado', ['metodo' => 'salida', 'grupo_id' => null, 'asistencia_id' => $asistencia->id], '2026-12-05 10:05:00');
        $registrar('acceso_denegado', ['metodo' => 'pin', 'resultado' => 'fuera_de_horario'], '2026-12-05 11:00:00');
        // Un evento fechado en el futuro todavía no ocurrió.
        $registrar('acceso_autorizado', ['metodo' => 'pin', 'origen' => 'pin_terminal'], '2026-12-08 08:00:00');
        $cierre = Auditoria::registrar(tipoEvento: 'asistencia_fisica', accion: 'permanencia_cerrada_automaticamente', entidad: $asistencia,
            datosDespues: ['motivo' => Asistencia::MOTIVO_CIERRE_AUTOMATICO], ejecutadoPorSistema: true);
        Auditoria::whereKey($cierre->id)->update(['created_at' => Carbon::parse('2026-12-05 11:30', config('app.timezone'))]);

        $feed = app(AccessActivityService::class)->recent();

        $this->assertSame(['Cierre automático', 'Ingreso rechazado', 'Salida', 'Ingreso'], $feed->pluck('operacion')->all());
        $this->assertSame(['Sistema', 'PIN', 'PIN · Terminal', 'QR'], $feed->pluck('metodo')->all());
        $this->assertTrue($feed[0]['sistema']);
        $this->assertSame('Carla Panel', $feed[0]['socio']);
        $this->assertSame('Yoga · Grupo Sol', $feed[2]['grupo']);
        $this->assertSame('Yoga · Grupo Sol', $feed[3]['grupo']);
        $this->assertFalse($feed->contains(fn ($e) => $e['metodo'] === 'Salida'));
        Carbon::setTestNow();
    }

    public function test_ultimas_operaciones_ordenan_por_el_ultimo_movimiento_y_omiten_registros_futuros(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-05 12:00', config('app.timezone')));
        $uno = $this->socio('Uno', '30000011', 'no_requerido');
        $dos = $this->socio('Dos', '30000012', 'no_requerido');
        $tres = $this->socio('Tres', '30000013', 'no_requerido');
        Asistencia::create(['socio_id' => $uno->id, 'fecha' => '2026-12-05', 'hora_ingreso' => '08:00:00', 'fecha_salida' => '2026-12-05', 'hora_salida' => '11:50:00', 'metodo_acceso' => 'pin_terminal', 'metodo_salida' => 'qr_movil']);
        Asistencia::create(['socio_id' => $dos->id, 'fecha' => '2026-12-05', 'hora_ingreso' => '11:00:00', 'metodo_acceso' => 'pin_recepcion']);
        Asistencia::create(['socio_id' => $tres->id, 'fecha' => '2026-12-08', 'hora_ingreso' => '08:00:00', 'fecha_salida' => '2026-12-08', 'hora_salida' => '09:00:00', 'metodo_acceso' => 'pin_terminal', 'metodo_salida' => 'pin_terminal']);

        foreach ([$this->duena, $this->recepcion] as $usuario) {
            $this->actingAs($usuario);
            $filas = Livewire::test(Dashboard::class)->get('movimientosRecientes');
            $this->assertSame(['Panel, Uno', 'Panel, Dos'], array_column($filas, 'socio'));
            $this->assertSame('11:50:00 · QR', $filas[0]['salida']);
            $this->assertSame('Permanencia abierta', $filas[1]['salida']);
            $this->assertSame('11:00:00 · PIN · Recepción', $filas[1]['ingreso']);
        }
        Carbon::setTestNow();
    }

    public function test_volver_solo_acepta_rutas_internas(): void
    {
        $this->assertSame('/socios?buscar=ana&page=2', Volver::seguro('/socios?buscar=ana&page=2'));
        $this->assertSame('/dashboard#decisiones-medicas', Volver::seguro('/dashboard#decisiones-medicas'));
        foreach (['https://otro.com', '//otro.com', '/\\otro.com', '/login', '/livewire/update', 'socios', '', null, ['x']] as $malo) {
            $this->assertNull(Volver::seguro($malo));
        }
    }

    public function test_guardar_formulario_retorna_al_origen_con_filtros_solo_si_el_guardado_funciona(): void
    {
        $this->actingAs($this->duena);
        $origen = '/disciplinas?buscar=funcional&page=2';

        Livewire::withQueryParams(['volver' => $origen])
            ->test(CrearDisciplina::class)
            ->set('nombre', 'F')
            ->call('guardar')
            ->assertHasErrors(['nombre' => 'min'])
            ->assertNoRedirect()
            ->assertSet('nombre', 'F')
            ->set('nombre', 'Funcional QA')
            ->call('guardar')
            ->assertRedirect($origen);

        $this->assertDatabaseHas('disciplinas', ['nombre' => 'Funcional QA']);
        $this->assertSame("Disciplina 'Funcional QA' creada correctamente.", session('gym_confirmacion'));
    }

    public function test_pantallas_principales_tienen_volver_al_panel_y_los_formularios_vuelven_al_origen(): void
    {
        foreach ([[$this->duena, 'Volver al Panel administrativo'], [$this->recepcion, 'Volver al Panel de recepción']] as [$usuario, $texto]) {
            $this->actingAs($usuario);
            foreach (['socios.index', 'inscripciones.index', 'pagos.index', 'control-acceso', 'asistencias.index', 'grupos.index'] as $ruta) {
                $this->get(route($ruta))->assertOk()->assertSee($texto)->assertSee('data-gym-volver-panel', false);
            }
            $this->get(route('dashboard'))->assertOk()->assertDontSee('data-gym-volver-panel', false);
            $this->get(route('pagos.create-general'))->assertOk()->assertSee('data-gym-volver', false);
            $this->get(route('inscripciones.create'))->assertOk()->assertSee('data-gym-volver', false);
        }
        $socio = $this->socio('Dora', '30000021');
        $this->actingAs($this->duena)->get(route('socios.show', $socio))->assertOk()->assertSee('data-gym-volver', false)->assertSee('id="decision-medica"', false);
    }
}
