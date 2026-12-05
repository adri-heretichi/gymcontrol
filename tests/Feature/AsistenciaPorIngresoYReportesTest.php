<?php

namespace Tests\Feature;

use App\Livewire\Asistencias\ListarAsistencias;
use App\Models\Asistencia;
use App\Models\AsistenciaClase;
use App\Models\Grupo;
use App\Models\ListaEspera;
use App\Models\Socio;
use App\Models\User;
use App\Services\AsistenciaClaseService;
use App\Services\CertificadoMedicoService;
use App\Services\CierrePermanenciasService;
use App\Services\ControlAccesoService;
use App\Services\CredencialService;
use App\Services\InscripcionService;
use App\Services\PagoService;
use App\Support\FiltroAsistencias;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\GrupoLlenoEnsayoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class AsistenciaPorIngresoYReportesTest extends TestCase
{
    use RefreshDatabase;

    private Grupo $grupoLleno;

    private Carbon $historia;

    private User $duena;

    private User $recepcion;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $defensa = Carbon::now(config('app.timezone'))->next(Carbon::WEDNESDAY)->startOfDay();
        config(['gymcontrol-demo.fecha_defensa' => $defensa->toDateString()]);
        $this->seed(DatabaseSeeder::class);
        $this->seed(GrupoLlenoEnsayoSeeder::class);
        $this->historia = $defensa->copy()->subDay();
        $this->grupoLleno = Grupo::where('nombre', GrupoLlenoEnsayoSeeder::GRUPO)
            ->whereHas('disciplina', fn ($q) => $q->where('nombre', GrupoLlenoEnsayoSeeder::DISCIPLINA))->sole();
        $this->duena = User::where('email', 'admin@gymcontrol.com')->sole();
        $this->recepcion = User::where('email', 'recep@gymcontrol.com')->sole();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow(null);
        parent::tearDown();
    }

    /** Alta habilitada (inscripción, pago, decisión médica y credenciales), por los servicios reales. */
    private function socioHabilitado(string $nombre, string $dni, Grupo $grupo): Socio
    {
        $socio = Socio::create(['nombre' => $nombre, 'apellido' => 'Prueba', 'dni' => $dni, 'sexo' => 'F',
            'token' => 'asistencia-'.$dni, 'fecha_alta' => today()->toDateString(), 'decision_medica' => 'pendiente',
            'estado_credencial' => CredencialService::ESTADO_SIN_EMITIR, 'estado' => 'activo']);
        $inscripcion = app(InscripcionService::class)->solicitarInscripcion($socio, $grupo, $this->recepcion)['modelo'];
        $this->assertTrue($inscripcion->estaAprobada());
        $inicio = Carbon::now()->startOfDay();
        app(PagoService::class)->registrarPago(
            socio: $socio,
            detalles: [[
                'inscripcion_id' => $inscripcion->id,
                'concepto' => 'Cuota',
                'fecha_inicio' => $inicio->toDateString(),
                'fecha_fin' => $inicio->copy()->addMonthNoOverflow()->subDay()->toDateString(),
                'subtotal' => $grupo->disciplina->precio,
            ]],
            medioPago: 'transferencia',
            operador: $this->recepcion,
            referencia: 'PRUEBA-'.$dni,
            fechaPago: $inicio->toDateString(),
        );
        app(CertificadoMedicoService::class)->definirDecision($socio, CertificadoMedicoService::ESTADO_NO_REQUERIDO, $this->duena);
        app(CredencialService::class)->emitirPrimeraVez($socio->refresh(), $this->duena);

        return $socio->refresh();
    }

    private function grupoDeLaTarde(): Grupo
    {
        return Grupo::with(['disciplina', 'horarios'])->where('nombre', 'Ensayo Fénix Funcional 15:00')->sole();
    }

    private function proximo(int $diaIso, string $hora): Carbon
    {
        $dia = Carbon::now(config('app.timezone'))->startOfDay();
        while ($dia->dayOfWeekIso !== $diaIso) {
            $dia->addDay();
        }

        return $dia->setTimeFromTimeString($hora);
    }

    public function test_el_ingreso_por_qr_registra_entrada_y_asistencia_juntas_y_abrir_el_qr_no_cuenta(): void
    {
        $grupo = $this->grupoDeLaTarde();
        $socio = $this->socioHabilitado('Ana', '30111222', $grupo);
        Carbon::setTestNow($this->proximo(1, '14:58:00'));

        $this->get(route('terminal.scan', $socio->qr_token))->assertOk();
        $this->assertSame(0, Asistencia::where('socio_id', $socio->id)->count());
        $this->assertSame(0, AsistenciaClase::where('socio_id', $socio->id)->count());

        $this->post(route('terminal.scan.ingreso'), ['identificador' => $socio->qr_token])->assertOk();
        $permanencia = Asistencia::where('socio_id', $socio->id)->sole();
        $clase = AsistenciaClase::where('socio_id', $socio->id)->sole();
        $this->assertSame($permanencia->id, $clase->asistencia_id);
        $this->assertSame($grupo->id, $clase->grupo_id);
        $this->assertSame('15:00:00', $clase->hora_inicio_programada);
        $this->assertSame('16:00:00', $clase->hora_fin_programada);
        $this->assertSame(AsistenciaClase::ESTADO_PUNTUAL, $clase->estado);
        $this->assertSame('qr_movil', $clase->origen_registro);

        // Un reintento con la permanencia abierta se rechaza y no duplica la marca.
        $this->post(route('terminal.scan.ingreso'), ['identificador' => $socio->qr_token])->assertForbidden();
        $this->assertSame(1, AsistenciaClase::where('socio_id', $socio->id)->count());

        // La salida por QR cierra con hora y duración, sin sumar asistencia.
        Carbon::setTestNow($this->proximo(1, '16:05:00'));
        $this->post(route('terminal.scan.salida'), ['identificador' => $socio->qr_token])->assertOk();
        $this->assertSame('16:05:00', $permanencia->fresh()->hora_salida);
        $this->assertSame('1h 7m', $permanencia->fresh()->permanencia_formateada);
        $this->assertSame(1, AsistenciaClase::where('socio_id', $socio->id)->count());
    }

    public function test_ventana_de_ingreso_de_la_clase_de_15_a_16_con_reloj_de_prueba(): void
    {
        $grupo = $this->grupoDeLaTarde();
        $socio = $this->socioHabilitado('Bea', '30111333', $grupo);
        $acceso = app(ControlAccesoService::class);

        foreach ([
            '14:54:59' => 'llegada_anticipada',
            '14:55:00' => null,
            '15:30:00' => null,
            '15:30:01' => 'tardanza',
            '16:00:00' => 'clase_finalizada',
        ] as $hora => $rechazo) {
            $momento = $this->proximo(2, $hora);
            Carbon::setTestNow($momento);
            $resultado = $acceso->registrarIngreso($socio->pin, ControlAccesoService::METODO_PIN);
            $this->assertSame($rechazo === null, $resultado['autorizado'], $hora);
            if ($rechazo !== null) {
                $this->assertSame($rechazo, $resultado['codigo'], $hora);
                $this->assertSame(0, AsistenciaClase::where('socio_id', $socio->id)->count(), $hora);

                continue;
            }
            $clase = $resultado['asistencia_clase'];
            $this->assertSame($resultado['asistencia']->id, $clase->asistencia_id);
            $this->assertSame($hora, $clase->hora_marcado);
            // La clasificación de la marca conserva la regla del servidor (tolerancia guardada o pendiente).
            $this->assertSame($hora === '14:55:00' ? AsistenciaClase::ESTADO_PUNTUAL : AsistenciaClase::ESTADO_PENDIENTE, $clase->estado);
            AsistenciaClase::query()->where('socio_id', $socio->id)->delete();
            Asistencia::query()->where('socio_id', $socio->id)->delete();
        }
    }

    public function test_entrada_y_asistencia_se_guardan_en_la_misma_transaccion(): void
    {
        $grupo = $this->grupoDeLaTarde();
        $socio = $this->socioHabilitado('Caro', '30111444', $grupo);
        Carbon::setTestNow($this->proximo(3, '15:00:00'));
        $falla = Mockery::mock(AsistenciaClaseService::class);
        $falla->shouldReceive('registrarDesdeIngreso')->andThrow(new RuntimeException('Falla simulada'));
        $this->app->instance(AsistenciaClaseService::class, $falla);

        try {
            app(ControlAccesoService::class)->registrarIngreso($socio->pin, ControlAccesoService::METODO_PIN);
            $this->fail('El ingreso debía fallar junto con la asistencia.');
        } catch (RuntimeException) {
            $this->assertSame(0, Asistencia::where('socio_id', $socio->id)->count());
            $this->assertSame(0, AsistenciaClase::where('socio_id', $socio->id)->count());
        }
    }

    public function test_un_inscripto_del_grupo_lleno_asiste_y_quien_esta_solo_en_espera_no(): void
    {
        $this->assertSame(0, $this->grupoLleno->vacantesDisponibles());
        // Tiene credencial por otro grupo, pero en esta clase está solo en lista de espera.
        $enEspera = $this->socioHabilitado('Diego', '30111555', $this->grupoDeLaTarde());
        app(InscripcionService::class)->registrarEnListaEspera($enEspera, $this->grupoLleno, $this->recepcion);
        $inscripto = Socio::where('nombre', 'Camila')->where('apellido', GrupoLlenoEnsayoSeeder::APELLIDO)->sole();
        $martes = $this->historia->copy()->addWeek()->setTime(8, 0);
        Carbon::setTestNow($martes);
        $acceso = app(ControlAccesoService::class);

        $rechazo = $acceso->registrarIngreso($enEspera->pin, ControlAccesoService::METODO_PIN, $this->grupoLleno->id);
        $this->assertFalse($rechazo['autorizado']);
        $this->assertSame(0, Asistencia::where('socio_id', $enEspera->id)->count());
        $this->assertSame(0, AsistenciaClase::where('socio_id', $enEspera->id)->count());

        $ingreso = $acceso->registrarIngreso($inscripto->pin, ControlAccesoService::METODO_PIN);
        $this->assertTrue($ingreso['autorizado']);
        $this->assertSame($this->grupoLleno->id, $ingreso['asistencia_clase']->grupo_id);
        $this->assertSame(0, $this->grupoLleno->fresh()->vacantesDisponibles());
        $this->assertSame(1, ListaEspera::count());

        // Sin salida marcada: el cierre automático conserva la asistencia y deja la salida como desconocida.
        Carbon::setTestNow($martes->copy()->addDay()->startOfDay());
        app(CierrePermanenciasService::class)->cerrarPendientes();
        $permanencia = $ingreso['asistencia']->fresh();
        $this->assertNotNull($permanencia->cierre_automatico_at);
        $this->assertSame('Desconocida', $permanencia->permanencia_formateada);
        $this->assertSame(AsistenciaClase::ESTADO_PUNTUAL, $ingreso['asistencia_clase']->fresh()->estado);
    }

    public function test_filtros_de_dia_grupo_y_horario_muestran_los_15_presentes_y_el_cupo_aparte(): void
    {
        $this->actingAs($this->duena);
        $franja = '2|08:00:00';
        $this->assertSame(['2|08:00:00' => 'martes 08:00–09:00'], (new FiltroAsistencias(grupo: (string) $this->grupoLleno->id))->opcionesFranja());

        $pantalla = Livewire::test(ListarAsistencias::class)
            ->set('dia', $this->historia->toDateString())
            ->set('disciplina', (string) $this->grupoLleno->disciplina_id)
            ->set('grupo', (string) $this->grupoLleno->id)
            ->set('franja', $franja)
            ->assertSet('periodo', 'dia')
            ->assertViewHas('asistencias', fn ($p) => $p->total() === 15)
            ->assertViewHas('asistenciasClases', fn ($p) => $p->total() === 15)
            ->assertViewHas('resumen', fn ($r) => $r['total'] === ['asistencias' => 15, 'socios' => 15]
                && $r['cupo']['inscriptos'] === 15 && $r['cupo']['cupo'] === 15
                && $r['cupo']['presentes'] === 15 && $r['cupo']['clases'] === 1)
            ->assertSee('martes 08:00–09:00')
            ->assertDontSee('Configuración de tardanzas')
            ->assertDontSee('Guardar configuración');

        $parametros = $pantalla->instance()->filtro()->aParametros();
        $this->assertSame(['periodo' => 'dia', 'dia' => $this->historia->toDateString(), 'disciplina' => (string) $this->grupoLleno->disciplina_id,
            'grupo' => (string) $this->grupoLleno->id, 'franja' => $franja], $parametros);

        // Al filtrar por un socio, solo se ve su registro.
        $pantalla->set('search', 'Sofía')
            ->assertViewHas('asistencias', fn ($p) => $p->total() === 1 && $p->first()->socio->nombre === 'Sofía')
            ->assertViewHas('asistenciasClases', fn ($p) => $p->total() === 1);
    }

    public function test_el_pdf_coincide_con_los_filtros_exporta_todas_las_filas_y_no_incluye_la_interfaz(): void
    {
        $this->actingAs($this->duena);
        $capturado = null;
        Pdf::shouldReceive('loadView')->once()
            ->with('reportes.asistencias', Mockery::on(function ($datos) use (&$capturado) {
                $capturado = $datos;

                return true;
            }))->andReturnSelf();
        Pdf::shouldReceive('stream')->once()->andReturn(response('PDF', 200, ['Content-Type' => 'application/pdf']));

        $this->get(route('reportes.asistencias', [
            'periodo' => 'mes', 'mes' => $this->historia->format('Y-m'),
            'disciplina' => $this->grupoLleno->disciplina_id,
        ]))->assertOk();

        // Las 15 filas, aunque la pantalla pagina de a 10.
        $this->assertCount(15, $capturado['asistencias']);
        $desglose = $capturado['resumen']['desglose'][GrupoLlenoEnsayoSeeder::DISCIPLINA];
        $this->assertSame(['asistencias' => 15, 'socios' => 15], $desglose['total']);
        $this->assertSame([['grupo' => GrupoLlenoEnsayoSeeder::GRUPO, 'horario' => 'martes 08:00–09:00', 'asistencias' => 15, 'socios' => 15]], $desglose['grupos']);
        $this->assertCount(1, $capturado['resumen']['por_mes']);

        $html = view('reportes.asistencias', $capturado)->render();
        $this->assertStringContainsString('Mes de', $html);
        $this->assertStringContainsString('Sofía', $html);
        $this->assertStringContainsString('Catalina', $html);
        $this->assertStringContainsString('Cierre automático · salida no registrada', $html);
        foreach (['<nav', '<form', '<button', 'Clima', 'wire:'] as $interfaz) {
            $this->assertStringNotContainsString($interfaz, $html);
        }
        $this->assertDatabaseHas('auditorias', ['accion' => 'reporte_asistencias_descargado']);
    }

    public function test_el_pdf_real_se_genera_y_un_ingreso_sin_clase_figura_como_grupo_no_registrado(): void
    {
        $this->actingAs($this->duena);
        $socio = Socio::where('nombre', 'Emma')->sole();
        Asistencia::create(['socio_id' => $socio->id, 'fecha' => $this->historia->copy()->subDay()->toDateString(), 'hora_ingreso' => '10:00:00']);

        Livewire::test(ListarAsistencias::class)
            ->set('dia', $this->historia->copy()->subDay()->toDateString())
            ->assertViewHas('asistencias', fn ($p) => $p->total() === 1)
            ->assertSee('Grupo no registrado');

        $respuesta = $this->get(route('reportes.asistencias', ['periodo' => 'mes', 'mes' => $this->historia->format('Y-m')]));
        $respuesta->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $respuesta->getContent());
    }

    public function test_el_listado_filtrado_y_su_pdf_no_ofrecen_correcciones_en_ningun_rol(): void
    {
        $clase = AsistenciaClase::whereHas('socio', fn ($query) => $query->where('nombre', 'Benjamín'))->sole();
        $fisica = $clase->asistenciaFisica;
        app(AsistenciaClaseService::class)->corregirAsistencia(
            $clase, 'tarde', '08:20:00', $this->duena, 'Llegó tarde y se marcó como puntual.'
        );

        $filtros = [
            'periodo' => 'dia',
            'dia' => $this->historia->toDateString(),
            'grupo' => (string) $this->grupoLleno->id,
            'search' => 'Benjamín',
        ];

        foreach ([$this->duena, $this->recepcion] as $usuario) {
            $this->actingAs($usuario);
            $pagina = $this->get(route('asistencias.index', $filtros))
                ->assertOk()
                ->assertDontSee('Corregir')
                ->assertDontSee('Solicitar corrección')
                ->assertDontSee('Acciones');

            $documento = new \DOMDocument;
            @$documento->loadHTML('<?xml encoding="UTF-8">'.$pagina->getContent(), LIBXML_NONET);
            $xpath = new \DOMXPath($documento);

            foreach (['tabla-asistencias-clase' => 7, 'tabla-historial' => 6] as $tabla => $columnas) {
                $this->assertSame($columnas, $xpath->query("//table[@id='$tabla']/thead//th")->length);
                $filas = $xpath->query("//table[@id='$tabla']/tbody/tr");
                $this->assertSame(1, $filas->length);
                $this->assertStringContainsString('Benjamín Grupo Lleno', $filas->item(0)->textContent);
                $this->assertStringNotContainsString('Sofía', $filas->item(0)->textContent);
                $this->assertStringContainsString('Presente · tarde', $filas->item(0)->textContent);
            }

            $enlace = $xpath->query('//a[contains(normalize-space(.), "Exportar PDF")]')->item(0);
            $this->assertNotNull($enlace);
            $url = $enlace->getAttribute('href');
            parse_str(parse_url($url, PHP_URL_QUERY), $parametros);
            foreach ($filtros as $nombre => $valor) {
                $this->assertSame($valor, $parametros[$nombre] ?? null);
            }
            $pdf = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
        }

        $this->assertSame('08:20:00', $clase->fresh()->hora_marcado);
        $this->assertSame([$fisica->hora_ingreso, $fisica->hora_salida], [$fisica->fresh()->hora_ingreso, $fisica->fresh()->hora_salida]);
        $this->assertDatabaseHas('auditorias', ['accion' => 'asistencia_clase_corregida', 'auditable_id' => $clase->id, 'user_id' => $this->duena->id]);
    }
}
