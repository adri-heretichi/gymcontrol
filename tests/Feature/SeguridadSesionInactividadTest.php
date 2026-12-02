<?php

namespace Tests\Feature;

use App\Http\Middleware\ControlarSesionOperador;
use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class SeguridadSesionInactividadTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Las pruebas HTTP no conservan cookies entre peticiones: se reenvía la cookie
     * de sesión para simular el mismo navegador.
     */
    protected function mismoNavegador(): static
    {
        return $this->withCredentials()->withCookie(config('session.cookie'), $this->app['session']->getId());
    }

    private function admin(): User
    {
        return User::factory()->create(['rol' => 'admin']);
    }

    private function livewireSync(): array
    {
        return [
            'components' => [[
                'snapshot' => json_encode(['memo' => ['name' => 'dashboard']]),
                'updates' => [],
                'calls' => [['path' => '', 'method' => 'syncGymState', 'params' => [['members']]]],
            ]],
        ];
    }

    public function test_el_limite_por_defecto_es_de_tres_minutos_y_se_puede_configurar(): void
    {
        $this->assertSame(3.0, (float) config('gymcontrol.inactividad_minutos'));

        $this->actingAs($this->admin())->get('/dashboard')
            ->assertOk()
            ->assertSee('data-limite="180"', false)
            ->assertSee('Tu sesión se va a cerrar por inactividad')
            ->assertSee('Seguir conectado');
    }

    public function test_tres_minutos_sin_interaccion_cierran_la_sesion_y_quedan_auditados(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/dashboard')->assertOk();

        $this->travel(3)->minutes();
        $this->travel(1)->seconds();

        $this->mismoNavegador()->get('/socios')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->mismoNavegador()->get('/login')->assertSee('Tu sesión se cerró por inactividad.');
        $this->assertDatabaseHas('auditorias', [
            'tipo_evento' => 'seguridad',
            'accion' => 'cierre_por_inactividad',
            'user_id' => $admin->id,
        ]);
        $this->assertDatabaseMissing('auditorias', ['accion' => 'logout']);
    }

    public function test_la_interaccion_real_renueva_el_contador(): void
    {
        $this->actingAs($this->admin())->get('/dashboard')->assertOk();

        $this->travel(150)->seconds();
        $this->mismoNavegador()->get('/socios')->assertOk();
        $this->travel(150)->seconds();

        $this->mismoNavegador()->get('/dashboard')->assertOk();
        $this->assertAuthenticated();
    }

    public function test_las_actualizaciones_en_vivo_no_cuentan_como_actividad(): void
    {
        $this->actingAs($this->admin())->get('/dashboard')->assertOk();

        // Echo y syncGymState siguen funcionando, pero no renuevan la sesión.
        $this->travel(100)->seconds();
        $this->mismoNavegador()->withHeaders(['X-Livewire' => '1'])->post('/livewire/update', $this->livewireSync());
        $this->travel(60)->seconds();
        $this->mismoNavegador()->post('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-gym.admin']);
        $this->travel(21)->seconds();

        $this->mismoNavegador()->withHeaders(['X-Livewire' => '1'])
            ->postJson('/livewire/update', $this->livewireSync())
            ->assertStatus(401)
            ->assertJson(['message' => 'Tu sesión se cerró por inactividad.', 'redirect' => route('login')]);
        $this->assertGuest();
    }

    public function test_seguir_conectado_renueva_la_sesion(): void
    {
        $this->actingAs($this->admin())->get('/dashboard')->assertOk();
        $this->travel(150)->seconds();

        $this->mismoNavegador()->postJson(route('sesion.actividad'))->assertOk()->assertJson(['segundos_restantes' => 180]);

        $this->travel(170)->seconds();
        $this->mismoNavegador()->get('/dashboard')->assertOk();
    }

    public function test_el_temporizador_del_navegador_cierra_y_audita_la_sesion(): void
    {
        $recepcion = User::factory()->create(['rol' => 'recepcionista']);
        $this->actingAs($recepcion)->get('/dashboard')->assertOk();

        $this->mismoNavegador()->postJson(route('sesion.inactividad'))
            ->assertOk()
            ->assertJson(['message' => 'Tu sesión se cerró por inactividad.', 'redirect' => route('login')]);

        $this->assertGuest();
        $this->assertDatabaseHas('auditorias', ['accion' => 'cierre_por_inactividad', 'user_id' => $recepcion->id]);
    }

    public function test_el_valor_configurable_cambia_el_limite(): void
    {
        config(['gymcontrol.inactividad_minutos' => 1]);
        $this->actingAs($this->admin())->get('/dashboard')->assertOk();

        $this->travel(61)->seconds();

        $this->mismoNavegador()->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_la_terminal_publica_no_participa_del_control(): void
    {
        $this->actingAs($this->admin())->get('/dashboard')->assertOk();
        $this->travel(10)->minutes();

        $this->mismoNavegador()->get('/terminal');
        $this->assertSame(0, Auditoria::query()->where('accion', 'cierre_por_inactividad')->count());
    }

    public function test_clasificacion_de_peticiones_de_segundo_plano(): void
    {
        $sync = Request::create('/livewire/update', 'POST', $this->livewireSync());
        $sync->headers->set('X-Livewire', '1');
        $this->assertFalse(ControlarSesionOperador::esInteraccionReal($sync));

        $click = Request::create('/livewire/update', 'POST', ['components' => [[
            'snapshot' => '{}', 'updates' => [], 'calls' => [['method' => 'guardar']],
        ]]]);
        $click->headers->set('X-Livewire', '1');
        $this->assertTrue(ControlarSesionOperador::esInteraccionReal($click));

        $tipeo = Request::create('/livewire/update', 'POST', ['components' => [[
            'snapshot' => '{}', 'updates' => ['buscar' => 'ana'], 'calls' => [],
        ]]]);
        $tipeo->headers->set('X-Livewire', '1');
        $this->assertTrue(ControlarSesionOperador::esInteraccionReal($tipeo));

        $this->assertFalse(ControlarSesionOperador::esInteraccionReal(Request::create('/broadcasting/auth', 'POST')));
        $marcada = Request::create('/socios', 'GET');
        $marcada->headers->set('X-Gym-Segundo-Plano', '1');
        $this->assertFalse(ControlarSesionOperador::esInteraccionReal($marcada));
        $this->assertTrue(ControlarSesionOperador::esInteraccionReal(Request::create('/socios', 'GET')));
    }
}
