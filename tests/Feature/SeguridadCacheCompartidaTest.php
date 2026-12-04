<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\User;
use App\Support\CacheCompartida;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Regresión de QA: con CACHE_STORE=array (como en el .env local) el control de
 * inactividad del servidor nunca vencía, porque la última interacción se perdía
 * al terminar cada petición. Los controles de seguridad usan ahora una caché
 * compartida (gymcontrol.cache_store, por defecto «file»).
 *
 * En los tests HTTP todas las peticiones comparten la misma instancia de la
 * aplicación, así que una caché «array» sobrevive entre ellas y oculta el
 * problema. Acá se descarta la caché en memoria después de cada petición para
 * simular procesos independientes, como en producción.
 */
class SeguridadCacheCompartidaTest extends TestCase
{
    use RefreshDatabase;

    private string $directorio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directorio = storage_path('framework/testing/cache-compartida-'.uniqid());
        config([
            'cache.default' => 'array',
            'gymcontrol.cache_store' => 'file',
            'cache.stores.file.path' => $this->directorio,
            'cache.stores.file.lock_path' => $this->directorio,
        ]);
        $this->app['cache']->forgetDriver(['array', 'file']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directorio);
        parent::tearDown();
    }

    /**
     * Hace una petición desde «el mismo navegador» y al terminar descarta la
     * caché en memoria, como pasa cuando cada petición es un proceso nuevo.
     */
    private function peticion(string $metodo, string $uri, array $headers = [])
    {
        $navegador = $this->withCredentials()
            ->withCookie(config('session.cookie'), $this->app['session']->getId())
            ->withHeaders($headers);
        $respuesta = $metodo === 'POST' ? $navegador->post($uri) : $navegador->get($uri);
        $this->app['cache']->forgetDriver('array');

        return $respuesta;
    }

    public function test_por_defecto_los_controles_usan_el_store_file(): void
    {
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('file', config('gymcontrol.cache_store'));
        $this->assertSame('file', CacheCompartida::store()->getName());
    }

    public function test_con_cache_store_array_el_servidor_igual_cierra_la_sesion_a_los_3_minutos(): void
    {
        $recepcion = User::factory()->create(['rol' => 'recepcionista']);
        $this->actingAs($recepcion);

        $this->peticion('GET', '/dashboard')->assertOk();
        $sesion = $this->app['session']->getId();
        $this->travel(100)->seconds();
        // Las actualizaciones en vivo no renuevan la sesión.
        $this->peticion('POST', '/broadcasting/auth', ['X-Gym-Segundo-Plano' => '1']);
        $this->travel(81)->seconds();
        $this->assertSame($sesion, $this->app['session']->getId(), 'Las peticiones tienen que ser del mismo navegador.');

        $this->peticion('GET', '/socios')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseHas('auditorias', ['accion' => 'cierre_por_inactividad', 'user_id' => $recepcion->id]);
    }

    public function test_la_interaccion_real_se_recuerda_entre_peticiones_independientes(): void
    {
        $this->actingAs(User::factory()->create(['rol' => 'admin']));

        $this->peticion('GET', '/dashboard')->assertOk();
        $this->travel(150)->seconds();
        $this->peticion('GET', '/socios')->assertOk();
        $sesion = $this->app['session']->getId();
        $this->travel(150)->seconds();

        $this->peticion('GET', '/dashboard')->assertOk();
        $this->assertSame($sesion, $this->app['session']->getId());
        $this->assertAuthenticated();
    }

    public function test_si_la_caché_compartida_fuera_array_el_servidor_no_podría_cerrar_la_sesion(): void
    {
        // Documenta la causa del fallo de QA: no usar «array» como gymcontrol.cache_store.
        config(['gymcontrol.cache_store' => 'array']);
        $this->actingAs(User::factory()->create(['rol' => 'recepcionista']));

        $this->peticion('GET', '/dashboard')->assertOk();
        $this->travel(4)->minutes();

        $this->peticion('GET', '/socios')->assertOk();
    }

    public function test_el_agrupado_de_403_se_mantiene_entre_peticiones_independientes(): void
    {
        $this->actingAs(User::factory()->create(['rol' => 'recepcionista']));

        $this->peticion('GET', '/operadores')->assertForbidden();
        $this->peticion('GET', '/operadores')->assertForbidden();

        $this->assertSame(1, Auditoria::query()->where('accion', 'acceso_prohibido')->count());
    }

    public function test_el_candado_de_referencias_es_compartido_entre_procesos(): void
    {
        $clave = 'gym:pago:referencia:'.sha1('QA-123');
        $candado = CacheCompartida::store()->lock($clave, 15);
        $this->assertTrue($candado->get());

        // Otro proceso usa su propia instancia de la caché sobre el mismo almacenamiento.
        $this->app['cache']->forgetDriver('file');
        $this->assertFalse(CacheCompartida::store()->lock($clave, 15)->get());

        $candado->release();
        $this->assertTrue(CacheCompartida::store()->lock($clave, 15)->get());
    }
}
