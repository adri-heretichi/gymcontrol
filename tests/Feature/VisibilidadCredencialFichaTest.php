<?php

namespace Tests\Feature;

use App\Livewire\Socios\VerSocio;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class VisibilidadCredencialFichaTest extends TestCase
{
    use RefreshDatabase;

    private const PIN = '583014';

    private Socio $socio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->socio = Socio::create([
            'nombre' => 'Paula', 'apellido' => 'Ríos', 'dni' => '31234567', 'sexo' => 'F',
            'token' => 'tok-ficha', 'estado' => 'activo', 'fecha_alta' => today(),
            'pin' => self::PIN, 'qr_token' => str_repeat('d', 64), 'estado_credencial' => 'activo',
        ]);
    }

    public static function rolesQueVenLaCredencial(): array
    {
        return [
            'dueña' => ['admin'],
            'recepción' => ['recepcionista'],
        ];
    }

    /**
     * @dataProvider rolesQueVenLaCredencial
     */
    public function test_la_duena_y_recepcion_ven_el_pin_y_el_qr_en_la_ficha(string $rol): void
    {
        $this->actingAs(User::factory()->create(['rol' => $rol]));

        $this->get(route('socios.show', $this->socio))
            ->assertOk()
            ->assertSee('data-credential-pin', false)
            ->assertSee(self::PIN)
            ->assertSee('data-credential-qr', false)
            ->assertSee(route('socios.qr', $this->socio), false);

        $this->get(route('socios.qr', $this->socio))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');
    }

    public function test_el_pin_sigue_guardado_cifrado(): void
    {
        $guardado = DB::table('socios')->where('id', $this->socio->id)->value('pin');

        $this->assertNotSame(self::PIN, $guardado);
        $this->assertStringNotContainsString(self::PIN, $guardado);
    }

    public function test_un_usuario_sin_rol_no_ve_el_pin_ni_el_qr(): void
    {
        $this->actingAs(User::factory()->create(['rol' => 'visitante']));

        $this->get(route('socios.show', $this->socio))
            ->assertForbidden()
            ->assertDontSee(self::PIN);
        $this->get(route('socios.qr', $this->socio))->assertForbidden();
        Livewire::test(VerSocio::class, ['socio' => $this->socio])->assertForbidden();
    }

    public function test_recepcion_ve_la_credencial_pero_no_la_gestiona(): void
    {
        $recepcion = User::factory()->create(['rol' => 'recepcionista']);

        Livewire::actingAs($recepcion)->test(VerSocio::class, ['socio' => $this->socio])
            ->assertSee(self::PIN)
            ->assertDontSee('Reponer credenciales')
            ->assertDontSee('Revocar credenciales')
            ->call('revocarCredenciales')
            ->assertForbidden();

        $this->assertSame('activo', $this->socio->fresh()->estado_credencial);
        $this->assertSame(self::PIN, $this->socio->fresh()->pin);
    }
}
