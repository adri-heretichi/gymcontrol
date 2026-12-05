<?php

namespace App\Support;

/**
 * Destino de regreso dentro de GymControl (parámetro ?volver=).
 * Solo se aceptan rutas internas relativas; nunca otro dominio, el login ni rutas técnicas.
 */
class Volver
{
    public static function seguro(mixed $url): ?string
    {
        if (! is_string($url) || $url === '' || strlen($url) > 1000) {
            return null;
        }
        if (! str_starts_with($url, '/') || str_starts_with($url, '//') || str_contains($url, '\\') || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return null;
        }
        $camino = parse_url($url, PHP_URL_PATH);
        if (! is_string($camino) || preg_match('#^/(livewire|login|logout|broadcasting|terminal)(/|$)#', $camino)) {
            return null;
        }

        return $url;
    }

    public static function desdePeticion(): ?string
    {
        return self::seguro(request()->query('volver'));
    }
}
