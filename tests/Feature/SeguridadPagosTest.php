<?php

namespace Tests\Feature;

use App\Livewire\Pagos\CrearPago;
use App\Livewire\Pagos\ListarPagos;
use App\Models\Auditoria;
use App\Models\Disciplina;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Pago;
use App\Models\Socio;
use App\Models\User;
use App\Services\AlertasSeguridadService;
use App\Services\PagoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SeguridadPagosTest extends TestCase
{
    use RefreshDatabase;

    private User $duena;

    private User $recepcion;

    private Socio $socio;

    private Inscripcion $inscripcion;

    private PagoService $pagos;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00:00', config('app.timezone')));

        $this->duena = User::factory()->create(['rol' => 'admin']);
        $this->recepcion = User::factory()->create(['rol' => 'recepcionista']);
        $this->pagos = app(PagoService::class);
        [$this->socio, $this->inscripcion] = $this->socioInscripto(10000);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function socioInscripto(float $precio): array
    {
        $n = ++$this->n;
        $disciplina = Disciplina::create(['nombre' => "Disciplina {$n}", 'estado' => 'activa', 'precio' => $precio]);
        $grupo = Grupo::create(['disciplina_id' => $disciplina->id, 'nombre' => "Grupo {$n}", 'cupo_maximo' => 10, 'estado' => 'activo']);
        $socio = Socio::create([
            'nombre' => 'Socia', 'apellido' => "Pagos {$n}", 'dni' => (string) (35000000 + $n), 'sexo' => 'F',
            'token' => "tok-{$n}", 'estado' => 'activo', 'fecha_alta' => today(),
        ]);
        $inscripcion = Inscripcion::create([
            'socio_id' => $socio->id, 'grupo_id' => $grupo->id, 'fecha_inscripcion' => today(),
            'estado' => Inscripcion::ESTADO_APROBADA, 'aprobado_por' => $this->duena->id, 'aprobado_at' => now(),
        ]);

        return [$socio, $inscripcion];
    }

    private function cobrar(array $detalle = [], string $medio = 'transferencia', ?string $referencia = 'OP-1', ?string $fechaPago = null, ?Socio $socio = null, ?Inscripcion $inscripcion = null): Pago
    {
        $inscripcion ??= $this->inscripcion;

        return $this->pagos->registrarPago(
            socio: $socio ?? $this->socio,
            detalles: [array_merge([
                'inscripcion_id' => $inscripcion->id,
                'concepto' => 'Cuota',
                'fecha_inicio' => '2026-12-01',
                'fecha_fin' => '2026-12-31',
                'subtotal' => 10000,
            ], $detalle)],
            medioPago: $medio,
            operador: $this->duena,
            referencia: $referencia,
            fechaPago: $fechaPago,
        );
    }

    public function test_no_se_repite_el_numero_de_operacion_en_pagos_electronicos_activos(): void
    {
        $primero = $this->cobrar(referencia: 'MP-123 456');
        [$otroSocio, $otraInscripcion] = $this->socioInscripto(10000);

        try {
            $this->cobrar(referencia: 'mp-123456', socio: $otroSocio, inscripcion: $otraInscripcion);
            $this->fail('Se aceptó un número de operación repetido.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString("pago #{$primero->id}", $e->getMessage());
        }

        // Si el pago original se anula, el número vuelve a estar disponible.
        $this->pagos->anularPago($primero, $this->duena, 'Cargado al socio equivocado');
        $this->assertNotNull($this->cobrar(referencia: 'MP-123456', socio: $otroSocio, inscripcion: $otraInscripcion));
    }

    public function test_el_efectivo_puede_repetir_numero_de_recibo(): void
    {
        $this->cobrar(medio: 'efectivo', referencia: 'RECIBO-1');
        [$otroSocio, $otraInscripcion] = $this->socioInscripto(10000);

        $this->assertNotNull($this->cobrar(medio: 'efectivo', referencia: 'RECIBO-1', socio: $otroSocio, inscripcion: $otraInscripcion));
    }

    public function test_un_importe_distinto_del_precio_exige_motivo_y_queda_auditado(): void
    {
        try {
            $this->cobrar(['subtotal' => 8000]);
            $this->fail('Se aceptó un importe distinto sin motivo.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Indicá el motivo: descuento, beca u otro', $e->getMessage());
        }

        $this->expectExceptionMessage('Detallá el motivo del ajuste');
        try {
            $this->cobrar(['subtotal' => 8000, 'motivo_ajuste' => 'otro']);
        } finally {
            $pago = $this->cobrar(['subtotal' => 8000, 'motivo_ajuste' => 'beca', 'motivo_ajuste_detalle' => 'Beca deportiva 20 %'], referencia: 'OP-2');
            $detalle = $pago->detalles->sole();
            $this->assertSame('beca', $detalle->motivo_ajuste);
            $this->assertEquals(10000, $detalle->precio_referencia);
            $auditoria = Auditoria::where('accion', 'pago_con_importe_ajustado')->where('auditable_id', $pago->id)->sole();
            $this->assertSame('beca', $auditoria->datos_despues['ajustes'][0]['motivo']);
            $this->assertEquals(8000, $auditoria->datos_despues['ajustes'][0]['importe']);
        }
    }

    public function test_el_precio_de_referencia_considera_los_meses_cubiertos(): void
    {
        $pago = $this->cobrar(['fecha_inicio' => '2026-12-01', 'fecha_fin' => '2027-02-28', 'subtotal' => 30000]);

        $this->assertNull($pago->detalles->sole()->motivo_ajuste);
        $this->assertSame(0, Auditoria::where('accion', 'pago_con_importe_ajustado')->count());
    }

    public function test_la_cobertura_tiene_como_maximo_tres_meses(): void
    {
        $this->expectExceptionMessage('supera los 3 meses permitidos por pago');

        $this->cobrar(['fecha_inicio' => '2026-12-01', 'fecha_fin' => '2027-03-01', 'subtotal' => 40000]);
    }

    public function test_la_cobertura_no_empieza_mas_de_30_dias_antes_del_pago(): void
    {
        $this->assertNotNull($this->cobrar(['fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-12-01']));

        $this->expectExceptionMessage('no puede empezar más de 30 días antes de la fecha de pago');
        $this->cobrar(['fecha_inicio' => '2026-11-01', 'fecha_fin' => '2026-11-30'], referencia: 'OP-2');
    }

    public function test_el_formulario_pide_el_motivo_del_ajuste(): void
    {
        Livewire::actingAs($this->recepcion)->test(CrearPago::class, ['socio' => $this->socio])
            ->set('metodo_pago', 'transferencia')
            ->set('referencia', 'OP-FORM')
            ->set('detalles.0.inscripcion_id', $this->inscripcion->id)
            ->set('detalles.0.concepto', 'Cuota')
            ->set('detalles.0.fecha_inicio', '2026-12-01')
            ->set('detalles.0.fecha_fin', '2026-12-31')
            ->set('detalles.0.subtotal', 9000)
            ->call('guardar')
            ->assertSet('errorGeneral', fn ($error) => str_contains((string) $error, 'Indicá el motivo'))
            ->set('detalles.0.motivo_ajuste', 'descuento')
            ->call('guardar')
            ->assertRedirect(route('pagos.index'));

        $this->assertSame('descuento', $this->socio->pagos()->sole()->detalles()->sole()->motivo_ajuste);
    }

    public function test_anular_un_pago_de_mas_de_30_dias_exige_confirmacion_y_motivo_detallado(): void
    {
        $pago = $this->cobrar();
        Carbon::setTestNow(now()->addDays(31));

        $componente = Livewire::actingAs($this->duena)->test(ListarPagos::class)
            ->call('abrirModalAnular', $pago->id)
            ->assertSet('anulacionRequiereConfirmacionExtra', true)
            ->assertSee('Este pago tiene más de 30 días.')
            ->set('motivoAnulacion', 'Error de carga')
            ->call('confirmarAnulacion')
            ->assertHasErrors(['motivoAnulacion', 'confirmoAnulacionAntigua']);
        $this->assertTrue($pago->fresh()->estaActivo());

        $componente->set('motivoAnulacion', 'El banco rechazó la transferencia y la socia pagó en efectivo otro día.')
            ->set('confirmoAnulacionAntigua', true)
            ->call('confirmarAnulacion')
            ->assertHasNoErrors();

        $this->assertTrue($pago->fresh()->estaAnulado());
        $evento = Auditoria::where('accion', 'pago_anulado')->where('auditable_id', $pago->id)->sole();
        $this->assertTrue($evento->datos_despues['confirmacion_extra']);
        $this->assertSame(31, $evento->datos_despues['antiguedad_dias']);
    }

    public function test_el_servicio_tambien_exige_la_confirmacion_extra(): void
    {
        $pago = $this->cobrar();
        Carbon::setTestNow(now()->addDays(40));

        $this->expectException(\DomainException::class);
        $this->pagos->anularPago($pago, $this->duena, 'Motivo corto pero suficiente para un pago reciente');
    }

    public function test_un_pago_reciente_se_anula_sin_confirmacion_extra(): void
    {
        $pago = $this->cobrar();
        Carbon::setTestNow(now()->addDays(30));

        $this->pagos->anularPago($pago, $this->duena, 'Error de carga');

        $this->assertTrue($pago->fresh()->estaAnulado());
    }

    public function test_tres_anulaciones_en_un_dia_generan_alerta_en_el_panel(): void
    {
        $pagos = collect(range(1, 3))->map(fn ($i) => $this->cobrar(referencia: "OP-A{$i}", socio: ($par = $this->socioInscripto(10000))[0], inscripcion: $par[1]));

        $pagos->take(2)->each(fn (Pago $pago) => $this->pagos->anularPago($pago, $this->duena, 'Error de carga'));
        $this->assertSame([], app(AlertasSeguridadService::class)->anulacionesDePagos());

        $this->pagos->anularPago($pagos[2], $this->duena, 'Error de carga');
        $alertas = app(AlertasSeguridadService::class)->anulacionesDePagos();
        $this->assertCount(1, $alertas);
        $this->assertSame('Se anularon 3 pagos el 02/12', $alertas[0]['titulo']);

        $this->actingAs($this->duena)->get('/dashboard')->assertSee('Se anularon 3 pagos el 02/12');
    }
}
