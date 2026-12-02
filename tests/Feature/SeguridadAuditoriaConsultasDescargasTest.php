<?php

namespace Tests\Feature;

use App\Livewire\ControlAcceso;
use App\Models\AptoFisico;
use App\Models\Asistencia;
use App\Models\Auditoria;
use App\Models\Membresia;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SeguridadAuditoriaConsultasDescargasTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $recepcion;

    private Socio $socio;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->admin = User::factory()->create(['rol' => 'admin']);
        $this->recepcion = User::factory()->create(['rol' => 'recepcionista']);
        $membresia = Membresia::create(['nombre' => 'Pase Libre', 'precio' => 6000, 'estado' => 'activo']);
        $this->socio = Socio::create([
            'membresia_id' => $membresia->id,
            'nombre' => 'María',
            'apellido' => 'Gómez',
            'dni' => '27654321',
            'sexo' => 'F',
            'celular' => '3704 112233',
            'token' => '27654321',
            'pin' => '482915',
            'qr_token' => str_repeat('f', 64),
            'estado_credencial' => 'activo',
            'fecha_alta' => today(),
            'fecha_vencimiento' => today()->addMonth(),
            'estado' => 'activo',
        ]);
    }

    public function test_descarga_de_certificado_medico_queda_auditada(): void
    {
        Storage::disk('local')->put('secure/aptos_fisicos/cert.pdf', '%PDF-1.4 prueba');
        $apto = AptoFisico::create([
            'socio_id' => $this->socio->id,
            'archivo' => 'secure/aptos_fisicos/cert.pdf',
            'fecha_emision' => today(),
            'fecha_vencimiento' => today()->addYear(),
            'estado' => 'vigente',
        ]);

        $this->actingAs($this->admin)->get(route('aptos-fisicos.download', $apto))->assertOk();

        $evento = Auditoria::query()->where('accion', 'certificado_descargado')->firstOrFail();
        $this->assertSame($this->admin->id, $evento->user_id);
        $this->assertSame($apto->id, $evento->auditable_id);
        $this->assertSame($this->socio->id, $evento->datos_despues['socio_id']);
    }

    public function test_descargas_de_ficha_tarjeta_y_reportes_quedan_auditadas(): void
    {
        $this->actingAs($this->admin)->get(route('reportes.ficha-socio', $this->socio))->assertOk();
        $this->actingAs($this->admin)->get(route('socios.tarjeta-pdf', $this->socio))->assertOk();
        $this->actingAs($this->admin)->get(route('reportes.asistencias'))->assertOk();
        $this->actingAs($this->admin)->get(route('reportes.pagos', ['metodo_pago' => 'efectivo']))->assertOk();

        foreach (['ficha_pdf_descargada', 'tarjeta_pdf_descargada', 'reporte_asistencias_descargado', 'reporte_pagos_descargado'] as $accion) {
            $this->assertDatabaseHas('auditorias', ['tipo_evento' => 'descarga', 'accion' => $accion, 'user_id' => $this->admin->id]);
        }
        $reporte = Auditoria::query()->where('accion', 'reporte_pagos_descargado')->firstOrFail();
        $this->assertSame('efectivo', $reporte->datos_despues['filtros']['metodo_pago']);
        $this->assertStringNotContainsString(str_repeat('f', 64), Auditoria::query()->get()->toJson());
    }

    public function test_una_consulta_de_pin_rechazada_queda_como_acceso_denegado_una_sola_vez(): void
    {
        Livewire::actingAs($this->recepcion)->test(ControlAcceso::class)
            ->set('identificador', '000111')
            ->call('consultar');

        // Igual que en el PR #12: el rechazo se audita una vez, como acceso denegado.
        $this->assertSame(1, Auditoria::query()->where('accion', 'acceso_denegado')->count());
        $this->assertSame(0, Auditoria::query()->where('accion', 'like', 'consulta_pin_%')->count());
        $this->assertSame($this->recepcion->id, Auditoria::query()->where('accion', 'acceso_denegado')->value('user_id'));
        $this->assertStringNotContainsString('000111', Auditoria::query()->get()->toJson());
        $this->assertSame(0, Asistencia::query()->count());
    }

    public function test_una_consulta_de_pin_aprobada_se_audita_como_aprobada_sin_registrar_ingreso(): void
    {
        $aprobado = ['autorizado' => true, 'codigo' => 'autorizado', 'mensaje' => 'ok', 'socio' => $this->socio, 'actividad' => ['grupo_id' => 7], 'horario' => null];
        $servicio = \Mockery::mock(\App\Services\ControlAccesoService::class, [
            app(\App\Services\PagoService::class),
            app(\App\Services\CertificadoMedicoService::class),
        ])->makePartial();
        $servicio->shouldReceive('evaluarAcceso')->andReturn($aprobado);

        $servicio->consultarPinRecepcion('482915', null, $this->recepcion->id);

        $consulta = Auditoria::query()->where('accion', 'consulta_pin_aprobada')->sole();
        $this->assertSame($this->recepcion->id, $consulta->user_id);
        $this->assertSame($this->socio->id, $consulta->auditable_id);
        $this->assertFalse($consulta->datos_despues['registra_ingreso']);
        $this->assertSame(0, Auditoria::query()->where('accion', 'acceso_denegado')->count());
        $this->assertStringNotContainsString('482915', Auditoria::query()->get()->toJson());
        $this->assertSame(0, Asistencia::query()->count());
    }

    public function test_abrir_el_qr_se_audita_como_consulta_sin_registrar_ingreso(): void
    {
        $this->get(route('terminal.scan', str_repeat('f', 64)));

        $evento = Auditoria::query()->where('accion', 'like', 'consulta_qr_%')->firstOrFail();
        $this->assertSame('acceso', $evento->tipo_evento);
        $this->assertSame('qr_movil', $evento->datos_despues['metodo']);
        $this->assertFalse($evento->datos_despues['registra_ingreso']);
        $this->assertSame(0, Asistencia::query()->count());
        $this->assertSame(0, Auditoria::query()->whereIn('accion', ['acceso_autorizado'])->count());
        $this->assertStringNotContainsString(str_repeat('f', 64), Auditoria::query()->get()->toJson());
    }
}
