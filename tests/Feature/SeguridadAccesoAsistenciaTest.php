<?php

namespace Tests\Feature;

use App\Livewire\ControlAcceso;
use App\Models\Asistencia;
use App\Models\Auditoria;
use App\Models\Socio;
use App\Models\User;
use App\Services\ControlAccesoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SeguridadAccesoAsistenciaTest extends TestCase
{
    use RefreshDatabase;

    private User $duena;

    private User $recepcion;

    private Socio $socio;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-02 18:00:00', config('app.timezone')));
        $this->duena = User::factory()->create(['rol' => 'admin']);
        $this->recepcion = User::factory()->create(['rol' => 'recepcionista']);
        $this->socio = Socio::create([
            'nombre' => 'Martina', 'apellido' => 'Sosa', 'dni' => '33123456', 'sexo' => 'F',
            'token' => 'tok-1', 'estado' => 'activo', 'fecha_alta' => today(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function permanencia(string $fecha, string $ingreso = '17:00:00', ?string $salida = null): Asistencia
    {
        return Asistencia::create([
            'socio_id' => $this->socio->id, 'fecha' => $fecha, 'hora_ingreso' => $ingreso,
            'fecha_salida' => $salida ? $fecha : null, 'hora_salida' => $salida,
        ]);
    }

    public function test_la_salida_manual_de_recepcion_pide_confirmacion(): void
    {
        $entrada = $this->permanencia('2026-12-02');

        $componente = Livewire::actingAs($this->recepcion)->test(ControlAcceso::class)
            ->call('registrarSalidaManual', $entrada->id)
            ->assertSet('salidaPorConfirmarId', $entrada->id)
            ->assertSee('¿Registrar la salida de Martina Sosa?');
        $this->assertNull($entrada->fresh()->hora_salida, 'Sin confirmar no se registra la salida.');

        $componente->call('cancelarSalidaManual')->assertSet('salidaPorConfirmarId', null);
        $this->assertNull($entrada->fresh()->hora_salida);

        $componente->call('registrarSalidaManual', $entrada->id)->call('confirmarSalidaManual')
            ->assertSet('estadoAcceso', 'salida');
        $this->assertNotNull($entrada->fresh()->hora_salida);
    }

    public function test_confirmar_sin_haber_elegido_una_salida_no_hace_nada(): void
    {
        Livewire::actingAs($this->recepcion)->test(ControlAcceso::class)
            ->call('confirmarSalidaManual')
            ->assertStatus(422);
    }

    public function test_la_correccion_directa_de_permanencia_exige_motivo_y_lo_audita(): void
    {
        $entrada = $this->permanencia('2026-12-02');

        $this->withToken($this->duena->createToken('correction')->plainTextToken);
        $url = route('api.asistencias.update', $entrada->id);
        $salida = ['fecha_salida' => '2026-12-02', 'hora_salida' => '18:00:00'];
        $this->putJson($url, $salida)->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $this->putJson($url, $salida + ['motivo' => 'corto'])->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $this->putJson($url, $salida + ['motivo' => 'La socia olvidó marcar la salida'])->assertOk();

        $this->assertSame('18:00:00', $entrada->fresh()->hora_salida);
        $evento = Auditoria::where('accion', 'permanencia_corregida')->sole();
        $this->assertSame('La socia olvidó marcar la salida', $evento->datos_despues['motivo']);
    }

    public function test_corregir_un_registro_de_mas_de_30_dias_pide_confirmacion_extra(): void
    {
        $vieja = $this->permanencia('2026-10-20', '17:00:00', '18:00:00');

        $this->withToken($this->duena->createToken('correction')->plainTextToken);
        $url = route('api.asistencias.update', $vieja->id);
        $datos = [
            'fecha_salida' => '2026-10-20',
            'hora_salida' => '19:00:00',
            'motivo' => 'Se cargó mal la hora de salida',
        ];
        $this->putJson($url, $datos)->assertUnprocessable()->assertJsonValidationErrors('confirmacion');
        $this->assertSame('18:00:00', $vieja->fresh()->hora_salida);

        $this->putJson($url, $datos + ['confirmacion_extra' => true])->assertOk();
        $this->assertSame('19:00:00', $vieja->fresh()->hora_salida);
        $evento = Auditoria::where('accion', 'permanencia_corregida')->sole();
        $this->assertTrue($evento->datos_despues['confirmacion_extra']);
        $this->assertSame(43, $evento->datos_despues['antiguedad_dias']);
    }

    public function test_un_registro_de_30_dias_no_necesita_confirmacion_extra(): void
    {
        $registro = $this->permanencia('2026-11-02', '17:00:00', '18:00:00');

        app(ControlAccesoService::class)->corregirPermanencia($registro, '2026-11-02', '17:00:00', '2026-11-02', '18:30:00', $this->duena, 'Ajuste de hora informado por la socia');

        $this->assertSame('18:30:00', $registro->fresh()->hora_salida);
    }

    public function test_el_servicio_exige_motivo_aunque_no_se_use_la_pantalla(): void
    {
        $registro = $this->permanencia('2026-12-02');

        $this->expectException(ValidationException::class);
        app(ControlAccesoService::class)->corregirPermanencia($registro, '2026-12-02', '17:00:00', '2026-12-02', '18:00:00', $this->duena);
    }

    public function test_la_api_exige_motivo_para_corregir(): void
    {
        $registro = $this->permanencia('2026-12-02');
        $token = $this->duena->createToken('api')->plainTextToken;

        $this->withToken($token)->putJson(route('api.asistencias.update', $registro->id), [
            'hora_salida' => '18:00:00', 'fecha_salida' => '2026-12-02',
        ])->assertStatus(422)->assertJsonValidationErrors('motivo');
    }
}
