<?php

namespace App\Http\Middleware;

use App\Services\SesionOperadorService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Corre en todas las peticiones web con sesión de operador (Administración y Recepción):
 *
 * 1. Cierra la sesión si la cuenta fue desactivada.
 * 2. Cierra la sesión si cambiaron el rol, el correo o la contraseña (versión de sesión).
 * 3. Cierra la sesión si pasaron más minutos de los configurados sin interacción real.
 *
 * Las actualizaciones en vivo (syncGymState, autorización de canales de Echo y
 * peticiones marcadas como de segundo plano) se dejan pasar pero no renuevan el contador.
 */
class ControlarSesionOperador
{
    /** Métodos de Livewire que dispara la sincronización en vivo, no el operador. */
    public const METODOS_SEGUNDO_PLANO = ['syncGymState'];

    /** Componentes públicos (sin sesión de operador) que usan el mismo endpoint de Livewire. */
    public const COMPONENTES_PUBLICOS = ['terminal-acceso'];

    public function __construct(private readonly SesionOperadorService $sesiones) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || $this->rutaSinSesionDeOperador($request) || ! Auth::guard('web')->check()) {
            return $next($request);
        }

        // Estado leído de la base en cada petición: una desactivación o un cambio de cuenta rige al instante.
        $user = Auth::guard('web')->user();
        $estado = $user::query()->whereKey($user->getKey())->first(['id', 'activo', 'sesion_version']);
        if (! $estado) {
            return $next($request);
        }
        $user->forceFill(['activo' => $estado->activo, 'sesion_version' => $estado->sesion_version])->syncOriginalAttributes(['activo', 'sesion_version']);

        if (! $user->estaActivo()) {
            return $this->rechazar($request, SesionOperadorService::MOTIVO_CUENTA_DESACTIVADA);
        }

        if (! $this->sesiones->versionVigente($request, $user)) {
            return $this->rechazar($request, SesionOperadorService::MOTIVO_SESION_INVALIDADA);
        }

        if ($this->sesiones->vencidaPorInactividad($request)) {
            return $this->rechazar($request, SesionOperadorService::MOTIVO_INACTIVIDAD);
        }

        if (self::esInteraccionReal($request)) {
            $this->sesiones->registrarInteraccion($request);
        }

        return $next($request);
    }

    /**
     * Distingue una acción del operador de una petición automática del navegador.
     */
    public static function esInteraccionReal(Request $request): bool
    {
        if ($request->headers->has('X-Gym-Segundo-Plano')) {
            return false;
        }

        if ($request->is('broadcasting/auth')) {
            return false;
        }

        if ($request->headers->has('X-Livewire') && is_array($request->input('components'))) {
            foreach ($request->input('components') as $componente) {
                if (! empty($componente['updates'] ?? [])) {
                    return true;
                }
                foreach ((array) ($componente['calls'] ?? []) as $llamada) {
                    if (! in_array($llamada['method'] ?? null, self::METODOS_SEGUNDO_PLANO, true)) {
                        return true;
                    }
                }
            }

            return false;
        }

        return true;
    }

    private function rutaSinSesionDeOperador(Request $request): bool
    {
        // La Terminal y el QR son públicos: no tienen sesión de operador que vencer.
        if ($request->is('terminal', 'terminal/*', 'up')) {
            return true;
        }

        if (! $request->headers->has('X-Livewire') || ! is_array($request->input('components')) || $request->input('components') === []) {
            return false;
        }

        foreach ($request->input('components') as $componente) {
            $nombre = json_decode((string) ($componente['snapshot'] ?? ''), true)['memo']['name'] ?? null;
            if (! in_array($nombre, self::COMPONENTES_PUBLICOS, true)) {
                return false;
            }
        }

        return true;
    }

    private function rechazar(Request $request, string $motivo): Response
    {
        $mensaje = $this->sesiones->cerrar($request, $motivo);

        if ($request->expectsJson() || $request->headers->has('X-Livewire')) {
            return response()->json([
                'message' => $mensaje,
                'motivo' => $motivo,
                'redirect' => route('login'),
            ], 401, ['X-Gym-Sesion-Cerrada' => $motivo]);
        }

        return redirect()->guest(route('login'));
    }
}
