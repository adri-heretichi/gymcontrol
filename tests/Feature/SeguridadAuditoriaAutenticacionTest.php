<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SeguridadAuditoriaAutenticacionTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_exitoso_queda_auditado_sin_la_contrasena(): void
    {
        $user = User::factory()->create(['rol' => 'recepcionista']);

        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', 'password')
            ->call('login')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
        $evento = Auditoria::query()->where('accion', 'login_exitoso')->firstOrFail();
        $this->assertSame('seguridad', $evento->tipo_evento);
        $this->assertSame($user->id, $evento->user_id);
        $this->assertStringNotContainsString('"password"', Auditoria::query()->get()->toJson());
    }

    public function test_login_fallido_y_bloqueo_por_intentos_quedan_auditados(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 6; $i++) {
            Volt::test('pages.auth.login')
                ->set('form.email', $user->email)
                ->set('form.password', 'clave-equivocada-'.$i)
                ->call('login');
        }

        $this->assertSame(5, Auditoria::query()->where('accion', 'login_fallido')->count());
        $this->assertSame(1, Auditoria::query()->where('accion', 'login_bloqueado_por_intentos')->count());
        $fallido = Auditoria::query()->where('accion', 'login_fallido')->first();
        $this->assertSame($user->email, $fallido->datos_despues['correo']);
        $this->assertStringNotContainsString('clave-equivocada', Auditoria::query()->get()->toJson());
    }

    public function test_login_fallido_con_correo_inexistente_se_audita_sin_usuario(): void
    {
        Volt::test('pages.auth.login')
            ->set('form.email', 'nadie@example.com')
            ->set('form.password', 'loquesea')
            ->call('login');

        $this->assertDatabaseHas('auditorias', ['accion' => 'login_fallido', 'user_id' => null]);
    }

    public function test_logout_queda_auditado(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('layout.navigation')->call('logout');

        $this->assertGuest();
        $this->assertDatabaseHas('auditorias', ['accion' => 'logout', 'user_id' => $user->id]);
    }

    public function test_los_accesos_prohibidos_de_usuarios_logueados_quedan_auditados(): void
    {
        $recepcion = User::factory()->create(['rol' => 'recepcionista']);

        $this->actingAs($recepcion)->get('/operadores')->assertForbidden();
        $this->actingAs($recepcion)->get('/operadores')->assertForbidden();

        $eventos = Auditoria::query()->where('accion', 'acceso_prohibido')->get();
        $this->assertCount(1, $eventos, 'Los intentos repetidos en el mismo minuto se agrupan.');
        $this->assertSame($recepcion->id, $eventos[0]->user_id);
        $this->assertSame('/operadores', $eventos[0]->datos_despues['ruta']);

        $this->get('/auditoria')->assertForbidden();
        $this->assertSame(2, Auditoria::query()->where('accion', 'acceso_prohibido')->count());
    }

    public function test_un_visitante_sin_sesion_no_genera_auditoria_de_403(): void
    {
        $this->get('/operadores')->assertRedirect(route('login'));
        $this->assertSame(0, Auditoria::query()->where('accion', 'acceso_prohibido')->count());
    }
}
