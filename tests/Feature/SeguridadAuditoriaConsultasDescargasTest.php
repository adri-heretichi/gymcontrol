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

    public function test_consultas_de_pin_de_recepcion_quedan_auditadas_aprobadas_o_no(): void
    {
        Livewire::actingAs($this->recepcion)->test(ControlAcceso::class)
            ->set('identificador', '482915')
            ->call('consultar');
        Livewire::actingAs($this->recepcion)->test(ControlAcceso::class)
            ->set('identificador', '000111')
            ->call('consultar');

        $consultas = Auditoria::query()->where('accion', 'like', 'consulta_pin_%')->orderBy('id')->get();
        $this->assertCount(2, $consultas);
        $this->assertSame($this->recepcion->id, $consultas[0]->user_id);
        $this->assertSame($this->socio->id, $consultas[0]->auditable_id);
        $this->assertFalse($consultas[0]->datos_despues['registra_ingreso']);
        $this->assertSame('consulta_pin_rechazada', $consultas[1]->accion);
        $this->assertStringNotContainsString('482915', Auditoria::query()->get()->toJson());
        $this->assertSame(0, Asistencia::query()->count());
    }

    public function test_una_consulta_de_pin_aprobada_se_audita_como_aprobada(): void
    {
        $resultado = ['autorizado' => true, 'codigo' => 'autorizado', 'mensaje' => 'ok', 'socio' => $this->socio, 'actividad' => ['grupo_id' => 7], 'horario' => null];
        app(\App\Services\ControlAccesoService::class)->auditarConsulta($resultado, 'pin_recepcion', $this->recepcion->id);

        $this->assertDatabaseHas('auditorias', ['accion' => 'consulta_pin_aprobada', 'auditable_id' => $this->socio->id, 'user_id' => $this->recepcion->id]);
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
