<?php

namespace Tests\Feature;

use App\Livewire\Operadores\CrearOperador;
use App\Livewire\Operadores\EditarOperador;
use App\Livewire\Operadores\ListarOperadores;
use App\Models\Auditoria;
use App\Models\User;
use App\Services\SesionOperadorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SeguridadCuentasOperadoresTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $recepcion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['rol' => 'admin']);
        $this->recepcion = User::factory()->create(['rol' => 'recepcionista']);
    }

    protected function mismoNavegador(): static
    {
        return $this->withCredentials()->withCookie(config('session.cookie'), $this->app['session']->getId());
    }

    public function test_desactivar_cierra_sesiones_revoca_tokens_y_queda_auditado(): void
    {
        $this->recepcion->createToken('api');
        $this->actingAs($this->recepcion)->get('/dashboard')->assertOk();

        Livewire::actingAs($this->admin)->test(ListarOperadores::class)
            ->call('cambiarEstado', $this->recepcion->id, false)
            ->assertSee('Desactivada');

        $this->recepcion->refresh();
        $this->assertFalse($this->recepcion->activo);
        $this->assertNotNull($this->recepcion->desactivado_at);
        $this->assertSame(0, $this->recepcion->tokens()->count());
        $this->assertDatabaseHas('auditorias', [
            'accion' => 'operador_desactivado',
            'auditable_id' => $this->recepcion->id,
            'user_id' => $this->admin->id,
        ]);

        // La sesión abierta de la recepcionista se cierra en su próxima petición.
        $this->actingAs($this->recepcion);
        $this->mismoNavegador()->get('/socios')->assertRedirect(route('login'));
        $this->mismoNavegador()->get('/login')->assertSee('Tu cuenta está desactivada.');
        $this->assertDatabaseHas('auditorias', ['accion' => 'cierre_por_cuenta_desactivada', 'user_id' => $this->recepcion->id]);
    }

    public function test_una_cuenta_desactivada_no_puede_iniciar_sesion(): void
    {
        $this->recepcion->forceFill(['activo' => false])->save();

        Volt::test('pages.auth.login')
            ->set('form.email', $this->recepcion->email)
            ->set('form.password', 'password')
            ->call('login')
            ->assertHasErrors('form.email')
            ->assertSee('Tu cuenta está desactivada.');

        $this->assertGuest();
        $this->assertDatabaseHas('auditorias', ['accion' => 'login_rechazado_cuenta_desactivada', 'user_id' => $this->recepcion->id]);
    }

    public function test_activar_vuelve_a_habilitar_la_cuenta(): void
    {
        $this->recepcion->forceFill(['activo' => false])->save();

        Livewire::actingAs($this->admin)->test(ListarOperadores::class)
            ->call('cambiarEstado', $this->recepcion->id, true);

        $this->assertTrue($this->recepcion->fresh()->activo);
        $this->assertDatabaseHas('auditorias', ['accion' => 'operador_activado', 'auditable_id' => $this->recepcion->id]);
    }

    public function test_solo_administracion_ve_y_usa_activar_desactivar(): void
    {
        Livewire::actingAs($this->admin)->test(ListarOperadores::class)
            ->assertSee('Desactivar');

        $this->actingAs($this->recepcion)->get('/operadores')->assertForbidden();
        Livewire::actingAs($this->recepcion)->test(ListarOperadores::class)->assertForbidden();
    }

    public function test_el_ultimo_admin_activo_no_se_puede_desactivar_ni_cambiar_de_rol(): void
    {
        $otroAdmin = User::factory()->create(['rol' => 'admin']);
        Livewire::actingAs($this->admin)->test(ListarOperadores::class)
            ->call('cambiarEstado', $otroAdmin->id, false);
        $this->assertFalse($otroAdmin->fresh()->activo);

        // Ahora $this->admin es el único administrador activo.
        Livewire::actingAs($this->admin)->test(EditarOperador::class, ['user' => $this->admin])
            ->set('rol', 'recepcionista')
            ->call('actualizar')
            ->assertHasErrors(['rol']);
        $this->assertSame('admin', $this->admin->fresh()->rol);

        Livewire::actingAs($this->admin)->test(ListarOperadores::class)
            ->call('cambiarEstado', $this->admin->id, false)
            ->assertSee('No podés desactivar tu propia cuenta.');
        $this->assertTrue($this->admin->fresh()->activo);

        Volt::actingAs($this->admin)->test('profile.delete-user-form')
            ->set('password', 'password')
            ->call('deleteUser')
            ->assertHasErrors('password');
        $this->assertModelExists($this->admin);
    }

    public function test_con_otro_admin_activo_se_puede_cambiar_el_rol(): void
    {
        $otroAdmin = User::factory()->create(['rol' => 'admin']);

        Livewire::actingAs($this->admin)->test(EditarOperador::class, ['user' => $otroAdmin])
            ->set('rol', 'recepcionista')
            ->call('actualizar')
            ->assertHasNoErrors();

        $this->assertSame('recepcionista', $otroAdmin->fresh()->rol);
    }

    public function test_cambiar_rol_correo_o_contrasena_invalida_las_sesiones_abiertas(): void
    {
        foreach ([
            ['rol' => 'admin'],
            ['email' => 'nuevo-correo@example.com'],
            ['password' => 'OtraClave2026'],
        ] as $cambio) {
            $operador = User::factory()->create(['rol' => 'recepcionista']);
            $operador->createToken('api');
            $this->actingAs($operador);
            $this->mismoNavegador()->get('/dashboard')->assertOk();

            $editor = Livewire::actingAs($this->admin)->test(EditarOperador::class, ['user' => $operador]);
            foreach ($cambio as $campo => $valor) {
                $editor->set($campo, $valor);
            }
            $editor->call('actualizar')->assertHasNoErrors();

            $this->assertSame(1, $operador->fresh()->sesion_version, json_encode($cambio));
            $this->assertSame(0, $operador->tokens()->count());

            $this->actingAs($operador);
            $this->mismoNavegador()->get('/dashboard')->assertRedirect(route('login'));
            $this->assertDatabaseHas('auditorias', ['accion' => 'cierre_por_cambio_de_cuenta', 'user_id' => $operador->id]);
            $this->app['auth']->forgetGuards();
        }
    }

    public function test_cambiar_solo_el_nombre_no_cierra_sesiones(): void
    {
        Livewire::actingAs($this->admin)->test(EditarOperador::class, ['user' => $this->recepcion])
            ->set('name', 'Nombre Nuevo')
            ->call('actualizar');

        $this->assertSame(0, $this->recepcion->fresh()->sesion_version);
    }

    public function test_contrasenas_debiles_se_rechazan_en_alta_edicion_y_perfil(): void
    {
        foreach (['corta1A', 'sinmayusculas123', 'SINMINUSCULAS123', 'SinNumerosNunca'] as $debil) {
            Livewire::actingAs($this->admin)->test(CrearOperador::class)
                ->set('name', 'Operador')
                ->set('email', 'op'.md5($debil).'@example.com')
                ->set('password', $debil)
                ->call('guardar')
                ->assertHasErrors('password');

            Livewire::actingAs($this->admin)->test(EditarOperador::class, ['user' => $this->recepcion])
                ->set('password', $debil)
                ->call('actualizar')
                ->assertHasErrors('password');

            Volt::actingAs($this->recepcion)->test('profile.update-password-form')
                ->set('current_password', 'password')
                ->set('password', $debil)
                ->set('password_confirmation', $debil)
                ->call('updatePassword')
                ->assertHasErrors('password');
        }

        Livewire::actingAs($this->admin)->test(CrearOperador::class)
            ->set('name', 'Operador')
            ->set('email', 'fuerte@example.com')
            ->set('password', 'ClaveFuerte2026')
            ->call('guardar')
            ->assertHasNoErrors();
    }

    public function test_cambio_de_contrasena_en_perfil_cierra_otras_sesiones_pero_no_la_actual(): void
    {
        $this->recepcion->createToken('api');
        $this->actingAs($this->recepcion);
        $this->mismoNavegador()->get('/profile')->assertOk();

        Volt::test('profile.update-password-form')
            ->set('current_password', 'password')
            ->set('password', 'NuevaClave2026')
            ->set('password_confirmation', 'NuevaClave2026')
            ->call('updatePassword')
            ->assertHasNoErrors();

        $this->assertSame(1, $this->recepcion->fresh()->sesion_version);
        $this->assertSame(0, $this->recepcion->tokens()->count());

        // La sesión desde la que se hizo el cambio adopta la nueva versión y sigue abierta.
        $request = Request::create('/profile');
        $request->setLaravelSession($sesion = $this->app['session']->driver());
        $sesion->put(SesionOperadorService::CLAVE_VERSION, 0);
        app(SesionOperadorService::class)->sincronizarSesionActual($request, $this->recepcion);
        $this->assertTrue(app(SesionOperadorService::class)->versionVigente($request, $this->recepcion->fresh()));
        $this->assertDatabaseHas('auditorias', ['accion' => 'contrasena_cambiada', 'user_id' => $this->recepcion->id]);
        $this->assertStringNotContainsString('NuevaClave2026', Auditoria::query()->get()->toJson());
    }

    public function test_cambio_de_perfil_queda_auditado(): void
    {
        Volt::actingAs($this->recepcion)->test('profile.update-profile-information-form')
            ->set('name', 'Recepción Turno Tarde')
            ->set('email', 'turno.tarde@example.com')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $evento = Auditoria::query()->where('accion', 'perfil_actualizado')->firstOrFail();
        $this->assertSame($this->recepcion->id, $evento->user_id);
        $this->assertSame('turno.tarde@example.com', $evento->datos_despues['email']);
        $this->assertSame('Recepción Turno Tarde', $evento->datos_despues['name']);
    }

    public function test_vistas_y_componentes_no_comparan_el_rol_a_mano(): void
    {
        $archivos = collect(File::allFiles(app_path('Livewire')))
            ->merge(File::allFiles(resource_path('views')))
            ->merge(File::allFiles(app_path('Http/Controllers')));

        foreach ($archivos as $archivo) {
            $this->assertDoesNotMatchRegularExpression(
                "/->rol\s*(===|!==|==|!=)\s*'admin'/",
                $archivo->getContents(),
                $archivo->getRelativePathname()
            );
        }
    }
}
