<?php

namespace Tests\Feature;

use App\Livewire\TerminalAcceso;
use App\Models\IntentoCredencial;
use App\Models\Membresia;
use App\Models\Socio;
use App\Models\User;
use App\Services\ControlAccesoService;
use App\Services\MonitorCredencialesService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SeguridadCredencialesTest extends TestCase
{
    use RefreshDatabase;

    private int $secuencia = 0;

    private function socio(array $atributos = []): Socio
    {
        $n = ++$this->secuencia;

        return Socio::create(array_merge([
            'membresia_id' => Membresia::firstOrCreate(['nombre' => 'Libre'], ['precio' => 1000, 'estado' => 'activo'])->id,
            'nombre' => 'Socio',
            'apellido' => 'Prueba '.$n,
            'dni' => (string) (30000000 + $n),
            'sexo' => 'F',
            'token' => 'legacy-'.$n,
            'estado' => 'activo',
            'estado_credencial' => 'activo',
            'fecha_alta' => today(),
        ], $atributos));
    }

    public function test_el_pin_se_guarda_cifrado_con_huella_y_se_sigue_viendo_en_la_ficha(): void
    {
        $socio = $this->socio(['pin' => '481516', 'qr_token' => str_repeat('c', 64)]);

        $crudo = DB::table('socios')->where('id', $socio->id)->first();
        $this->assertNotSame('481516', $crudo->pin);
        $this->assertSame('481516', Crypt::decryptString($crudo->pin));
        $this->assertSame(hash_hmac('sha256', '481516', (string) config('app.key')), $crudo->pin_hash);
        $this->assertSame('481516', $socio->fresh()->pin);
        $this->assertArrayNotHasKey('pin_hash', $socio->fresh()->toArray());

        // Quien hoy ve el PIN en la ficha lo sigue viendo descifrado.
        $this->actingAs(User::factory()->create(['rol' => 'admin']))
            ->get(route('socios.show', $socio))
            ->assertOk()
            ->assertSee('481516');
    }

    public function test_la_unicidad_del_pin_sigue_garantizada_por_la_huella(): void
    {
        $this->socio(['pin' => '135790']);

        $this->expectException(QueryException::class);
        $this->socio(['pin' => '135790']);
    }

    public function test_revocar_o_borrar_el_pin_limpia_la_huella(): void
    {
        $socio = $this->socio(['pin' => '246802']);
        $socio->update(['pin' => null]);

        $this->assertNull(DB::table('socios')->where('id', $socio->id)->value('pin_hash'));
    }

    public function test_la_migracion_convierte_los_pin_existentes_sin_cambiar_su_valor(): void
    {
        $socio = $this->socio(['pin' => '111222']);
        // Simula un PIN guardado en texto plano antes de la migración.
        DB::table('socios')->where('id', $socio->id)->update(['pin' => '975310', 'pin_hash' => null]);

        $migracion = require database_path('migrations/2026_12_02_110000_cifrar_pin_de_socios.php');
        $migracion->down();
        $this->assertSame('975310', DB::table('socios')->where('id', $socio->id)->value('pin'));

        $migracion->up();
        $crudo = DB::table('socios')->where('id', $socio->id)->first();
        $this->assertSame('975310', Crypt::decryptString($crudo->pin));
        $this->assertSame(Socio::huellaCredencial('975310'), $crudo->pin_hash);

        // Reejecutar no vuelve a cifrar un PIN ya cifrado.
        $migracion->down();
        $this->assertSame('975310', DB::table('socios')->where('id', $socio->id)->value('pin'));
        $migracion->up();
        $this->assertSame('975310', $socio->fresh()->pin);
    }

    public function test_el_acceso_por_pin_busca_por_huella(): void
    {
        $socio = $this->socio(['pin' => '864200']);

        $resultado = app(ControlAccesoService::class)->evaluarAcceso('864200', ControlAccesoService::METODO_PIN);

        $this->assertSame($socio->id, $resultado['socio']?->id);
    }

    public function test_los_intentos_guardan_solo_la_huella(): void
    {
        Http::fake();
        Livewire::test(TerminalAcceso::class)
            ->call('seleccionarOperacion', 'ingreso')
            ->set('pin', '909090')
            ->call('procesar');

        $intento = IntentoCredencial::query()->sole();
        $this->assertSame('terminal', $intento->canal);
        $this->assertFalse($intento->exitoso);
        $this->assertSame(Socio::huellaCredencial('909090'), $intento->huella);
        $this->assertStringNotContainsString('909090', json_encode(DB::table('intentos_credencial')->get()));
    }

    public function test_una_misma_credencial_que_falla_muchas_veces_genera_alerta(): void
    {
        $monitor = app(MonitorCredencialesService::class);
        for ($i = 0; $i < 5; $i++) {
            $this->travel(1)->minutes();
            $monitor->registrarIntento('777777', 'pin', 'terminal', ['codigo' => 'credencial_invalida']);
        }

        $alertas = $monitor->alertas();
        $this->assertSame(['credencial_fallida'], array_column($alertas, 'tipo'));
        $this->assertSame('Una misma credencial falló 5 veces', $alertas[0]['titulo']);
        $this->assertStringNotContainsString('777777', json_encode(array_column($alertas, 'detalle')));
    }

    public function test_fallos_espaciados_no_generan_alerta(): void
    {
        $monitor = app(MonitorCredencialesService::class);
        for ($i = 0; $i < 5; $i++) {
            $this->travel(11)->minutes();
            $monitor->registrarIntento('777777', 'pin', 'terminal', ['codigo' => 'credencial_invalida']);
        }

        $this->assertSame([], $monitor->alertas());
    }

    public function test_probar_muchos_pin_distintos_en_poco_tiempo_genera_alerta(): void
    {
        $monitor = app(MonitorCredencialesService::class);
        foreach (range(1, 8) as $i) {
            $this->travel(30)->seconds();
            $monitor->registrarIntento(sprintf('%06d', 100000 + $i), 'pin', $i % 2 ? 'terminal' : 'recepcion', ['codigo' => 'credencial_invalida']);
        }

        $alertas = $monitor->alertas();
        $this->assertSame(['prueba_de_pins'], array_column($alertas, 'tipo'));
        $this->assertSame('Se probaron 8 PIN distintos', $alertas[0]['titulo']);

        $this->actingAs(User::factory()->create(['rol' => 'admin']))
            ->get('/dashboard')
            ->assertSee('Alertas de seguridad')
            ->assertSee('Se probaron 8 PIN distintos');
    }

    public function test_los_pin_validos_no_cuentan_como_fallos(): void
    {
        $monitor = app(MonitorCredencialesService::class);
        foreach (range(1, 10) as $i) {
            $monitor->registrarIntento(sprintf('%06d', 200000 + $i), 'pin', 'terminal', ['codigo' => 'cuota_vencida']);
        }

        $this->assertSame([], $monitor->alertas());
    }
}
