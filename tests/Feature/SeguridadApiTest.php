<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PermisosApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class SeguridadApiTest extends TestCase
{
    use RefreshDatabase;

    private function login(User $user): array
    {
        return $this->postJson(route('api.login'), ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->json('data');
    }

    public function test_todas_las_rutas_de_la_api_tienen_throttle(): void
    {
        $rutasApi = collect(Route::getRoutes()->getRoutes())->filter(fn ($ruta) => str_starts_with($ruta->uri(), 'api/'));

        $this->assertNotEmpty($rutasApi);
        foreach ($rutasApi as $ruta) {
            $this->assertContains('throttle:api', $ruta->gatherMiddleware(), $ruta->uri());
        }
    }

    public function test_el_limite_es_de_60_peticiones_por_minuto_por_usuario(): void
    {
        $recepcion = User::factory()->create(['rol' => 'recepcionista']);
        $token = $recepcion->createToken('api', PermisosApi::paraUsuario($recepcion))->plainTextToken;

        for ($i = 0; $i < 60; $i++) {
            $this->withToken($token)->getJson(route('api.me'))->assertOk();
        }
        $this->withToken($token)->getJson(route('api.me'))->assertStatus(429);

        // Otro usuario tiene su propio cupo.
        $otro = User::factory()->create(['rol' => 'recepcionista']);
        $this->app['auth']->forgetGuards(); // En los tests el guard queda cacheado entre peticiones.
        $this->withToken($otro->createToken('api')->plainTextToken)->getJson(route('api.me'))->assertOk();
    }

    public function test_el_token_vence_a_las_8_horas(): void
    {
        $admin = User::factory()->create(['rol' => 'admin']);
        $datos = $this->login($admin);

        $this->assertSame(now()->addHours(8)->toIso8601String(), $datos['expires_at']);
        $this->withToken($datos['token'])->getJson(route('api.me'))->assertOk();

        $this->travel(8)->hours();
        $this->travel(1)->minutes();
        $this->app['auth']->forgetGuards();
        $this->withToken($datos['token'])->getJson(route('api.me'))->assertUnauthorized();
    }

    public function test_los_permisos_del_token_dependen_del_rol(): void
    {
        $recepcion = User::factory()->create(['rol' => 'recepcionista']);
        $admin = User::factory()->create(['rol' => 'admin']);

        $datosRecepcion = $this->login($recepcion);
        $datosAdmin = $this->login($admin);

        $this->assertSame(PermisosApi::RECEPCION, $datosRecepcion['abilities']);
        $this->assertNotContains('*', $datosAdmin['abilities']);
        $this->assertContains('pagos:recaudacion', $datosAdmin['abilities']);
        $this->assertNotContains('pagos:recaudacion', $datosRecepcion['abilities']);
        $this->assertSame($datosRecepcion['abilities'], PersonalAccessToken::findToken($datosRecepcion['token'])->abilities);
    }

    public function test_un_token_sin_el_permiso_no_puede_usar_la_ruta_aunque_el_rol_lo_permita(): void
    {
        $admin = User::factory()->create(['rol' => 'admin']);
        $soloLectura = $admin->createToken('lectura', ['socios:leer'])->plainTextToken;

        $this->withToken($soloLectura)->getJson(route('api.socios.index'))->assertOk();
        $this->withToken($soloLectura)->getJson(route('api.pagos.recaudacion'))->assertForbidden();
    }

    public function test_una_cuenta_desactivada_no_obtiene_token_y_el_login_queda_auditado(): void
    {
        $recepcion = User::factory()->create(['rol' => 'recepcionista', 'activo' => false]);

        $this->postJson(route('api.login'), ['email' => $recepcion->email, 'password' => 'password'])
            ->assertForbidden()
            ->assertJson(['message' => 'Tu cuenta está desactivada.']);
        $this->postJson(route('api.login'), ['email' => $recepcion->email, 'password' => 'otra'])->assertUnauthorized();

        $this->assertSame(0, $recepcion->tokens()->count());
        $this->assertDatabaseHas('auditorias', ['accion' => 'login_api_rechazado_cuenta_desactivada']);
        $this->assertDatabaseHas('auditorias', ['accion' => 'login_api_fallido']);

        $activa = User::factory()->create(['rol' => 'recepcionista']);
        $this->login($activa);
        $this->assertDatabaseHas('auditorias', ['accion' => 'login_api_exitoso', 'user_id' => $activa->id]);
    }
}
