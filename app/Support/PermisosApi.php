<?php

namespace App\Support;

use App\Models\User;

/**
 * Permisos (abilities de Sanctum) de los tokens de la API según el rol.
 * Recepción solo consulta, cobra y registra accesos; la dueña además escribe,
 * gestiona certificados, corrige asistencias y ve la recaudación.
 */
class PermisosApi
{
    public const RECEPCION = [
        'socios:leer',
        'membresias:leer',
        'pagos:leer',
        'pagos:registrar',
        'asistencias:leer',
        'acceso:registrar',
    ];

    public const SOLO_ADMINISTRACION = [
        'socios:escribir',
        'membresias:escribir',
        'certificados:gestionar',
        'pagos:recaudacion',
        'asistencias:corregir',
    ];

    /**
     * @return list<string>
     */
    public static function paraUsuario(User $user): array
    {
        if ($user->esDuena()) {
            return [...self::RECEPCION, ...self::SOLO_ADMINISTRACION];
        }

        return $user->esRecepcionista() ? self::RECEPCION : [];
    }
}
