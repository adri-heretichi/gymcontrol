<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Support\CacheCompartida;

/**
 * Controla la vida de la sesión web de los operadores (Administración y Recepción):
 * versión de sesión, última interacción real y cierres forzados auditados.
 */
class SesionOperadorService
{
    public const CLAVE_VERSION = 'gym.sesion_version';

    public const ATRIBUTO_MOTIVO_CIERRE = 'gym.motivo_cierre';

    public const MOTIVO_INACTIVIDAD = 'cierre_por_inactividad';

    public const MOTIVO_CUENTA_DESACTIVADA = 'cierre_por_cuenta_desactivada';

    public const MOTIVO_SESION_INVALIDADA = 'cierre_por_cambio_de_cuenta';

    public const MENSAJES = [
        self::MOTIVO_INACTIVIDAD => 'Tu sesión se cerró por inactividad.',
        self::MOTIVO_CUENTA_DESACTIVADA => 'Tu cuenta está desactivada.',
        self::MOTIVO_SESION_INVALIDADA => 'Tu sesión se cerró porque cambiaron los datos de tu cuenta. Volvé a ingresar.',
    ];

    public function limiteSegundos(): int
    {
        return max(30, (int) round((float) config('gymcontrol.inactividad_minutos', 3) * 60));
    }

    public function avisoSegundos(): int
    {
        return min($this->limiteSegundos() - 5, max(5, (int) config('gymcontrol.inactividad_aviso_segundos', 30)));
    }

    /**
     * Se llama al iniciar sesión: fija la versión vigente y arranca el contador.
     */
    public function iniciar(Request $request, User $user): void
    {
        if (! $request->hasSession()) {
            return;
        }
        $request->session()->put(self::CLAVE_VERSION, (int) $user->sesion_version);
        $this->registrarInteraccion($request);
    }

    /**
     * Mantiene abierta la sesión actual después de que el propio operador cambió su correo o contraseña.
     */
    public function sincronizarSesionActual(Request $request, User $user): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::CLAVE_VERSION, (int) $user->fresh()->sesion_version);
        }
    }

    public function versionVigente(Request $request, User $user): bool
    {
        $session = $request->session();
        if (! $session->has(self::CLAVE_VERSION)) {
            // Sesiones previas a esta versión: se adoptan sin cerrarlas.
            $session->put(self::CLAVE_VERSION, (int) $user->sesion_version);

            return true;
        }

        return (int) $session->get(self::CLAVE_VERSION) === (int) $user->sesion_version;
    }

    /**
     * La última interacción real se guarda fuera de la cookie de sesión para que una
     * respuesta de una actualización en vivo concurrente no la pise con un valor viejo.
     */
    public function registrarInteraccion(Request $request): void
    {
        CacheCompartida::store()->put($this->claveInteraccion($request), now()->getTimestamp(), $this->limiteSegundos() * 4);
    }

    public function ultimaInteraccion(Request $request): ?int
    {
        $valor = CacheCompartida::store()->get($this->claveInteraccion($request));

        return is_numeric($valor) ? (int) $valor : null;
    }

    public function segundosRestantes(Request $request): int
    {
        $ultima = $this->ultimaInteraccion($request) ?? now()->getTimestamp();

        return max(0, $this->limiteSegundos() - (now()->getTimestamp() - $ultima));
    }

    public function vencidaPorInactividad(Request $request): bool
    {
        $ultima = $this->ultimaInteraccion($request);
        if ($ultima === null) {
            $this->registrarInteraccion($request);

            return false;
        }

        return now()->getTimestamp() - $ultima >= $this->limiteSegundos();
    }

    /**
     * Cierra la sesión web actual, deja auditado el motivo y prepara el mensaje para el login.
     */
    public function cerrar(Request $request, string $motivo): string
    {
        $user = Auth::guard('web')->user();
        $mensaje = self::MENSAJES[$motivo] ?? 'Tu sesión se cerró.';

        if ($user) {
            Auditoria::registrar('seguridad', $motivo, $user, datosDespues: array_filter([
                'minutos_sin_actividad' => $motivo === self::MOTIVO_INACTIVIDAD
                    ? round($this->limiteSegundos() / 60, 1)
                    : null,
            ], fn ($valor) => $valor !== null), userId: $user->id);
        }

        CacheCompartida::store()->forget($this->claveInteraccion($request));
        $request->attributes->set(self::ATRIBUTO_MOTIVO_CIERRE, $motivo);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->flash('status', $mensaje);

        return $mensaje;
    }

    private function claveInteraccion(Request $request): string
    {
        return 'gym:sesion:interaccion:'.sha1((string) $request->session()->getId());
    }
}
