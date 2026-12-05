<?php

namespace Tests\Feature;

use App\Livewire\Asistencias\ListarAsistencias;
use App\Livewire\Auditoria\PanelAuditoria;
use App\Livewire\Inscripciones\CrearInscripcion;
use App\Livewire\Socios\ListarSocios;
use App\Livewire\Socios\VerSocio;
use App\Livewire\Solicitudes\GestionarSolicitudes;
use App\Models\AptoFisico;
use App\Models\Asistencia;
use App\Models\AsistenciaClase;
use App\Models\Auditoria;
use App\Models\Grupo;
use App\Models\ListaEspera;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Models\User;
use App\Services\AccessActivityService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\GrupoLlenoEnsayoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class CargasEnsayoYPanelesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function cargarEnsayo(): array
    {
        $defensa = Carbon::now(config('app.timezone'))->next(Carbon::WEDNESDAY)->startOfDay();
        config(['gymcontrol-demo.fecha_defensa' => $defensa->toDateString()]);
        $this->seed(DatabaseSeeder::class);
        $this->seed(GrupoLlenoEnsayoSeeder::class);
        $grupo = Grupo::where('nombre', GrupoLlenoEnsayoSeeder::GRUPO)
            ->whereHas('disciplina', fn ($q) => $q->where('nombre', GrupoLlenoEnsayoSeeder::DISCIPLINA))->sole();

        return [$grupo, $defensa->copy()->subDay(), $defensa];
    }

    private function socio(string $nombre, string $apellido, string $dni, string $alta): Socio
    {
        return Socio::create(['nombre' => $nombre, 'apellido' => $apellido, 'dni' => $dni, 'sexo' => 'F',
            'token' => 'cargas-'.$dni, 'fecha_alta' => $alta, 'decision_medica' => 'pendiente',
            'estado_credencial' => 'sin_emitir', 'estado' => 'activo']);
    }

    public function test_grupo_lleno_con_historial_del_dia_anterior_por_el_flujo_real(): void
    {
        [$grupo, $historia, $defensa] = $this->cargarEnsayo();

        $this->assertSame(15, Socio::count());
        $this->assertSame(15, Socio::where('apellido', 'Grupo Lleno')->count());
        $this->assertSame(0, $grupo->fresh()->vacantesDisponibles());
        $this->assertSame(0, ListaEspera::count());
        $this->assertSame(['martes 08:00:00-09:00:00'], $grupo->horarios->map(fn ($h) => "{$h->dia_semana} {$h->hora_inicio}-{$h->hora_fin}")->all());

        $cierres = Asistencia::with('socio')->whereNotNull('cierre_automatico_at')->orderBy('id')->get();
        $this->assertSame(GrupoLlenoEnsayoSeeder::CIERRE_AUTOMATICO, $cierres->pluck('socio.nombre')->all());
        foreach ($cierres as $cierre) {
            $this->assertSame($historia->toDateString(), $cierre->fecha->toDateString());
            $this->assertNull($cierre->hora_salida);
            $this->assertSame('Desconocida', $cierre->permanencia_formateada);
            $this->assertTrue($cierre->cierre_automatico_at->eq($defensa));
        }
        // Los 15 inscriptos asistieron: cada ingreso por QR o PIN registró su asistencia a la clase.
        $this->assertSame(15, Asistencia::whereDate('fecha', $historia)->count());
        $clases = AsistenciaClase::with('asistenciaFisica')->where('grupo_id', $grupo->id)->whereDate('fecha', $historia)->get();
        $this->assertCount(15, $clases);
        $this->assertTrue($clases->every(fn ($c) => $c->hora_inicio_programada === '08:00:00'
            && $c->estado === AsistenciaClase::ESTADO_PUNTUAL && $c->asistenciaFisica !== null));
        $this->assertSame(['pin_terminal', 'qr_movil'], $clases->pluck('origen_registro')->unique()->sort()->values()->all());

        $salidas = Asistencia::with('socio')->whereNotNull('hora_salida')->get();
        $this->assertCount(12, $salidas);
        $salida = $salidas->firstWhere('socio.nombre', GrupoLlenoEnsayoSeeder::SALIDA_REAL);
        $this->assertSame('09:12:00', $salida->hora_salida);
        $this->assertSame('1h 14m', $salida->permanencia_formateada);
        // Los cierres automáticos conservan la asistencia a la clase.
        $this->assertSame(3, AsistenciaClase::whereIn('socio_id', $cierres->pluck('socio_id'))->count());

        $eventos = Auditoria::where('accion', 'permanencia_cerrada_automaticamente')->get();
        $this->assertCount(3, $eventos);
        $this->assertTrue($eventos->every(fn ($e) => $e->user_id === null && $e->tipo_evento === 'asistencia_fisica'
            && $e->datos_despues['motivo'] === Asistencia::MOTIVO_CIERRE_AUTOMATICO));

        // Repetir la carga no duplica datos ni revierte avances.
        Asistencia::query()->update(['updated_at' => now()]);
        $this->seed(GrupoLlenoEnsayoSeeder::class);
        $this->assertSame(15, Socio::count());
        $this->assertSame(15, Asistencia::count());
        $this->assertSame(15, AsistenciaClase::count());
        $this->assertSame(1, Auditoria::where('accion', GrupoLlenoEnsayoSeeder::MARCA)->count());
        $this->assertSame(1, Auditoria::where('accion', GrupoLlenoEnsayoSeeder::MARCA_HISTORIAL)->count());
    }

    public function test_una_carga_anterior_con_cuatro_presentes_se_completa_sin_duplicar(): void
    {
        [$grupo, $historia] = $this->cargarEnsayo();
        $cuatro = [...GrupoLlenoEnsayoSeeder::CIERRE_AUTOMATICO, GrupoLlenoEnsayoSeeder::SALIDA_REAL];
        $previas = Asistencia::whereHas('socio', fn ($q) => $q->whereIn('nombre', $cuatro))->orderBy('id')->get();
        // Estado de la carga anterior: solo los cuatro primeros casos y sin la segunda marca.
        $resto = Asistencia::whereNotIn('id', $previas->pluck('id'))->pluck('id');
        AsistenciaClase::whereHas('asistenciaFisica', fn ($q) => $q->whereIn('asistencias.id', $resto))->delete();
        Asistencia::whereIn('id', $resto)->delete();
        Auditoria::where('accion', GrupoLlenoEnsayoSeeder::MARCA_HISTORIAL)->delete();
        $this->assertSame(4, Asistencia::count());

        $this->seed(GrupoLlenoEnsayoSeeder::class);

        $this->assertSame(15, Socio::count());
        $this->assertSame(15, Asistencia::whereDate('fecha', $historia)->count());
        $this->assertSame(15, AsistenciaClase::where('grupo_id', $grupo->id)->whereDate('fecha', $historia)->count());
        $this->assertSame(12, Asistencia::whereNotNull('hora_salida')->count());
        $this->assertSame(3, Asistencia::whereNotNull('cierre_automatico_at')->count());
        $this->assertSame(3, Auditoria::where('accion', 'permanencia_cerrada_automaticamente')->count());
        foreach ($previas as $previa) {
            $actual = $previa->fresh();
            $this->assertSame($previa->hora_salida, $actual->hora_salida);
            $this->assertEquals($previa->cierre_automatico_at, $actual->cierre_automatico_at);
        }
        $this->assertSame(0, ListaEspera::count());
        $this->assertSame(0, $grupo->fresh()->vacantesDisponibles());

        $this->seed(GrupoLlenoEnsayoSeeder::class);
        $this->assertSame(15, Asistencia::count());
    }

    public function test_el_socio_nuevo_queda_primero_en_espera_desde_su_ficha_y_el_cupo_sigue_completo(): void
    {
        [$grupo] = $this->cargarEnsayo();
        $this->actingAs(User::where('email', 'recep@gymcontrol.com')->sole());
        $nuevo = $this->socio('Lucas', 'Defensa En Vivo', '45123456', today()->toDateString());

        Livewire::test(VerSocio::class, ['socio' => $nuevo])
            ->assertSee('Inscribir socio')
            ->assertSee(route('inscripciones.create', ['socio_id' => $nuevo->id]), false);
        Livewire::withQueryParams(['socio_id' => $nuevo->id])->test(CrearInscripcion::class)
            ->assertSet('socio_id', $nuevo->id)
            ->set('disciplina_id', $grupo->disciplina_id)
            ->set('grupo_id', $grupo->id)
            ->call('registrarEspera')
            ->assertHasNoErrors();

        $espera = ListaEspera::sole();
        $this->assertSame($nuevo->id, $espera->socio_id);
        $this->assertSame(1, ListaEspera::where('grupo_id', $grupo->id)->where('id', '<=', $espera->id)->count());
        $this->assertSame(0, $grupo->fresh()->vacantesDisponibles());
    }

    public function test_paneles_muestran_persona_grupo_fecha_y_cierre_del_sistema(): void
    {
        [$grupo, $historia] = $this->cargarEnsayo();
        $etiquetaGrupo = 'Kapap Krav Maga · DEMO FENIX - Grupo A';

        foreach (['admin@gymcontrol.com', 'recep@gymcontrol.com'] as $correo) {
            $this->actingAs(User::where('email', $correo)->sole());
            Livewire::test(ListarAsistencias::class)
                ->set('fechaDesde', $historia->toDateString())->set('fechaHasta', $historia->toDateString())
                ->assertSee('Sofía Grupo Lleno')->assertSee('Benjamín Grupo Lleno')
                ->assertSee($etiquetaGrupo)->assertSee($historia->format('d/m/Y'))
                ->assertSee('Cierre automático · salida no registrada')->assertSee('1h 14m');
        }

        // El historial del ensayo está fechado antes de la defensa: antes de ocurrir no aparece en el feed.
        $this->assertFalse(app(AccessActivityService::class)->recent()->contains(fn ($e) => $e['socio'] === 'Benjamín Grupo Lleno'));
        $this->travelTo($historia->copy()->setTime(9, 30));
        $monitor = app(AccessActivityService::class)->recent(40);
        $this->assertTrue($monitor->contains(fn ($e) => $e['grupo'] === $etiquetaGrupo && $e['socio'] === 'Benjamín Grupo Lleno'
            && $e['operacion'] === 'Salida' && in_array($e['metodo'], ['PIN · Terminal', 'QR'], true)));
        $this->assertFalse($monitor->contains(fn ($e) => $e['metodo'] === 'Salida'));
        $this->assertSame($monitor->pluck('momento')->sortDesc()->values()->all(), $monitor->pluck('momento')->values()->all());
        $this->travelBack();

        $this->actingAs(User::where('email', 'admin@gymcontrol.com')->sole());
        Livewire::test(PanelAuditoria::class)
            ->set('accion', 'permanencia_cerrada_automaticamente')
            ->assertSee('Cierre automático · salida no registrada')
            ->assertSee('Salida real: desconocida · Duración: desconocida')
            ->assertSee('Sistema')
            ->assertSee('Valentina Grupo Lleno');
    }

    public function test_solicitudes_pendientes_primero_con_aptos_por_revisar_y_cierre_desde_la_ficha(): void
    {
        $this->seed(DatabaseSeeder::class);
        $duena = User::where('email', 'admin@gymcontrol.com')->sole();
        $recepcion = User::where('email', 'recep@gymcontrol.com')->sole();
        $antigua = $this->socio('Ana', 'Antigua', '40000001', '2026-11-01');
        $reciente = $this->socio('Bruno', 'Reciente', '40000002', '2026-11-02');
        $resuelta = $this->socio('Carla', 'Resuelta', '40000003', '2026-11-03');
        $crear = fn (Socio $socio, string $estado, string $fecha) => Solicitud::forceCreate([
            'socio_id' => $socio->id, 'solicitante_id' => $recepcion->id, 'tipo' => Solicitud::TIPO_EXCEPCION_MEDICA,
            'descripcion' => 'Revisión administrativa solicitada a la dueña.', 'estado' => $estado,
            'revisado_por' => $estado === 'pendiente' ? null : $duena->id,
            'fecha_decision' => $estado === 'pendiente' ? null : $fecha, 'created_at' => $fecha, 'updated_at' => $fecha]);
        $crear($resuelta, Solicitud::ESTADO_APROBADA, '2026-11-20 10:00:00');
        $nueva = $crear($reciente, Solicitud::ESTADO_PENDIENTE, '2026-11-15 10:00:00');
        $vieja = $crear($antigua, Solicitud::ESTADO_PENDIENTE, '2026-11-10 10:00:00');
        $certificado = $this->socio('Dora', 'Certificado', '40000004', '2026-11-04');
        $apto = AptoFisico::create(['socio_id' => $certificado->id, 'fecha_emision' => '2026-11-01',
            'fecha_vencimiento' => '2027-11-01', 'estado' => AptoFisico::ESTADO_PENDIENTE_REVISION]);

        $this->actingAs($duena);
        Livewire::test(GestionarSolicitudes::class, ['integrado' => true])
            ->assertSeeInOrder(['Ana Antigua', 'Bruno Reciente', 'Carla Resuelta'])
            ->assertSee('Certificados por revisar')
            ->assertSee(route('aptos-fisicos.edit', $apto), false);

        // La observación de la decisión médica es opcional.
        Livewire::test(GestionarSolicitudes::class, ['integrado' => true])
            ->call('abrirResolucion', $vieja->id)->set('decisionMedica', 'no_requerido')
            ->call('resolver', 'aprobada')->assertHasNoErrors();
        $this->assertSame('aprobada', $vieja->fresh()->estado);
        $this->assertNull($vieja->fresh()->respuesta_duena);
        $this->assertSame('no_requerido', $antigua->fresh()->decision_medica);
        $this->assertSame(1, Auditoria::where('auditable_id', $vieja->id)->where('accion', 'solicitud_aprobada')->count());

        // Resolver el mismo asunto desde la ficha saca la solicitud de Pendientes y la deja en el historial.
        Livewire::test(VerSocio::class, ['socio' => $reciente])
            ->set('decision_medica_seleccionada', 'requerido')
            ->call('actualizarDecisionMedica')->assertHasNoErrors();
        $this->assertSame('aprobada', $nueva->fresh()->estado);
        $this->assertSame('requerido', $nueva->fresh()->datos_solicitud['decision_medica']);
        Livewire::test(GestionarSolicitudes::class, ['integrado' => true])
            ->set('estadoFiltro', 'pendiente')->assertDontSee('Bruno Reciente')
            ->set('estadoFiltro', 'aprobada')->assertSee('Bruno Reciente');
    }

    public function test_inscripcion_encuentra_al_socio_nuevo_y_socios_ordena_por_alta_o_apellido(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'recep@gymcontrol.com')->sole());
        for ($i = 1; $i <= 10; $i++) {
            $this->socio('Lucas', 'Anterior'.$i, (string) (30000000 + $i), '2026-10-01');
        }
        $this->socio('Zoe', 'Alvarez', '30000100', '2026-10-15');
        $nuevo = $this->socio('Lucas', 'Martínez', '45123456', '2026-12-01');

        foreach (['Lucas Martínez', 'martínez', '45.123.456', 'Lucas'] as $busqueda) {
            Livewire::test(CrearInscripcion::class)->set('buscarSocio', $busqueda)
                ->assertSee('seleccionarSocio('.$nuevo->id.')', false);
        }

        Livewire::test(ListarSocios::class)
            ->assertSeeInOrder(['Martínez, Lucas', 'Alvarez, Zoe'])
            ->set('orden', 'alfabetico')
            ->assertSeeInOrder(['Alvarez, Zoe', 'Anterior1, Lucas']);
    }
}
