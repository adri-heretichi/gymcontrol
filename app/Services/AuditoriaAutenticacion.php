<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

/**
 * Registra en la auditoría los inicios y cierres de sesión web de los operadores.
 * Nunca guarda contraseñas ni tokens.
 */
class AuditoriaAutenticacion
{
    public function __construct(private readonly SesionOperadorService $sesiones) {}

    public function login(Login $evento): void
    {
        if ($evento->guard !== 'web' || ! $evento->user instanceof User) {
            return;
        }

        $this->sesiones->iniciar(request(), $evento->user);

        Auditoria::registrar('seguridad', 'login_exitoso', $evento->user, datosDespues: [
            'recordar_sesion' => (bool) $evento->remember,
            'rol' => $evento->user->rol,
        ], userId: $evento->user->id);
    }

    public function logout(Logout $evento): void
    {
        if ($evento->guard !== 'web' || ! $evento->user instanceof User) {
            return;
        }

        // Los cierres forzados (inactividad, cuenta desactivada, cambio de cuenta) se auditan aparte.
        if (request()->attributes->has(SesionOperadorService::ATRIBUTO_MOTIVO_CIERRE)) {
            return;
        }

        Auditoria::registrar('seguridad', 'logout', $evento->user, userId: $evento->user->id);
    }

    public static function loginFallido(string $correo, string $motivo, ?User $user = null): void
    {
        Auditoria::registrar('seguridad', $motivo, $user, datosDespues: [
            'correo' => mb_substr(mb_strtolower(trim($correo)), 0, 255),
        ], userId: $user?->id);
    }
}
