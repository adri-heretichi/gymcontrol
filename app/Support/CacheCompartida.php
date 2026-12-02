<?php

namespace App\Support;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * Caché que comparten todas las peticiones y procesos de la aplicación.
 *
 * La usan los controles de seguridad que necesitan recordar algo entre una
 * petición y la siguiente: la última interacción real (cierre por inactividad),
 * el candado de referencias de pago y el agrupado de los 403 auditados.
 *
 * No depende de CACHE_STORE: con «array» la caché se pierde al terminar cada
 * petición y esos controles dejarían de funcionar. Se configura con
 * gymcontrol.cache_store (por defecto «file»).
 */
class CacheCompartida
{
    public static function store(): Repository
    {
        return Cache::store(config('gymcontrol.cache_store', 'file'));
    }
}
