<?php

namespace App\Providers;

use App\Models\AptoFisico;
use App\Models\Asistencia;
use App\Models\AsistenciaClase;
use App\Models\Auditoria;
use App\Models\ConfiguracionGimnasio;
use App\Models\Disciplina;
use App\Models\Grupo;
use App\Models\GrupoHorario;
use App\Models\Inscripcion;
use App\Models\ListaEspera;
use App\Models\Membresia;
use App\Models\Pago;
use App\Models\PagoDetalle;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Models\User;
use App\Observers\GymStateObserver;
use App\Policies\AptoFisicoPolicy;
use App\Policies\AuditoriaPolicy;
use App\Policies\DisciplinaPolicy;
use App\Policies\GrupoPolicy;
use App\Policies\InscripcionPolicy;
use App\Policies\MembresiaPolicy;
use App\Policies\PagoPolicy;
use App\Policies\SocioPolicy;
use App\Policies\SolicitudPolicy;
use App\Policies\UserPolicy;
use App\Services\AuditoriaAutenticacion;
use App\Services\RealtimeChanges;
use Carbon\Carbon;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Mapeo explícito de Policies del Núcleo Funcional.
     */
    protected array $policies = [
        Socio::class => SocioPolicy::class,
        Disciplina::class => DisciplinaPolicy::class,
        Grupo::class => GrupoPolicy::class,
        Inscripcion::class => InscripcionPolicy::class,
        Solicitud::class => SolicitudPolicy::class,
        Auditoria::class => AuditoriaPolicy::class,
        Membresia::class => MembresiaPolicy::class,
        Pago::class => PagoPolicy::class,
        User::class => UserPolicy::class,
        AptoFisico::class => AptoFisicoPolicy::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(RealtimeChanges::class);
    }

    public function boot(): void
    {
        foreach ([Socio::class, Disciplina::class, Grupo::class, GrupoHorario::class, Inscripcion::class, ListaEspera::class, Pago::class, PagoDetalle::class, AptoFisico::class, Asistencia::class, AsistenciaClase::class, Solicitud::class, User::class, Membresia::class, ConfiguracionGimnasio::class, Auditoria::class] as $model) {
            $model::observe(GymStateObserver::class);
        }
        Event::listen(CommandFinished::class, fn () => app(RealtimeChanges::class)->flush());
        Queue::after(fn () => app(RealtimeChanges::class)->flush());

        // API: límite por usuario autenticado (o por IP si todavía no hay token válido).
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(
            max(1, (int) config('gymcontrol.api_peticiones_por_minuto', 60))
        )->by(($usuario = $request->user('sanctum') ?? $request->user()) ? 'usuario:'.$usuario->getAuthIdentifier() : 'ip:'.$request->ip()));

        // Auditoría de inicio y cierre de sesión web.
        Event::listen(Login::class, [AuditoriaAutenticacion::class, 'login']);
        Event::listen(Logout::class, [AuditoriaAutenticacion::class, 'logout']);

        // Contraseñas de operadores: mínimo 10 caracteres, con mayúsculas, minúsculas y números.
        Password::defaults(fn () => Password::min(10)->mixedCase()->numbers());


        Carbon::setLocale('es');
        date_default_timezone_set('America/Argentina/Buenos_Aires');

        // Cargar las migraciones de Sanctum de forma automática desde el directorio vendor
        $this->loadMigrationsFrom(base_path('vendor/laravel/sanctum/database/migrations'));

        // Confiar en el balanceador solo cuando se configura explícitamente
        if ($proxies = config('gymcontrol.proxies_confiables')) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // Forzar esquema HTTPS en producción
        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        // Registro de Policies
        foreach ($this->policies as $model => $policy) {
            Gate::policy($model, $policy);
        }

        // Definición de Gates centralizados
        Gate::define('administrar-operadores', fn (User $user) => $user->esDuena());
        Gate::define('gestionar-disciplinas', fn (User $user) => $user->esDuena());
        Gate::define('gestionar-grupos', fn (User $user) => $user->esDuena());
        Gate::define('aprobar-inscripciones', fn (User $user) => $user->esDuena());
        Gate::define('gestionar-decision-medica', fn (User $user) => $user->esDuena());
        Gate::define('operar-acceso-manual', fn (User $user) => $user->esRecepcionista());
        Gate::define('controlar-acceso', fn (User $user) => $user->esDuena() || $user->esRecepcionista());
        Gate::define('registrar-asistencia-clase', fn (User $user) => $user->esDuena() || $user->esRecepcionista());
        Gate::define('gestionar-asistencias', fn (User $user) => $user->esDuena());
        Gate::define('resolver-solicitudes', fn (User $user) => $user->esDuena());
        Gate::define('ver-auditoria', fn (User $user) => $user->esDuena());
        Gate::define('ver-recaudacion', fn (User $user) => $user->esDuena());

        Gate::define('registrar-socio', fn (User $user) => $user->esDuena() || $user->esRecepcionista());
        Gate::define('registrar-pago', fn (User $user) => $user->esDuena() || $user->esRecepcionista());
        Gate::define('crear-solicitud', fn (User $user) => $user->esDuena() || $user->esRecepcionista());
    }
}
