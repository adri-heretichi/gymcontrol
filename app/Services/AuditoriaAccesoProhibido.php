<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Support\CacheCompartida;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Registra los intentos de acceso prohibido (403) de operadores logueados.
 * Se agrupan por usuario y destino durante un minuto para no inundar la auditoría.
 */
class AuditoriaAccesoProhibido
{
    public static function registrar(Request $request): void
    {
        $user = Auth::guard('web')->user() ?? $request->user();
        if (! $user) {
            return;
        }

        $componentes = self::componentesLivewire($request);
        $destino = $request->method().' '.$request->path().($componentes ? ' '.implode(',', $componentes) : '');

        if (! CacheCompartida::store()->add('gym:auditoria:403:'.$user->getKey().':'.sha1($destino), true, 60)) {
            return;
        }

        Auditoria::registrar('seguridad', 'acceso_prohibido', $user, datosDespues: array_filter([
            'metodo' => $request->method(),
            'ruta' => '/'.ltrim($request->path(), '/'),
            'nombre_ruta' => $request->route()?->getName(),
            'componentes' => $componentes ?: null,
        ]), userId: $user->getKey());
    }

    /**
     * @return list<string>
     */
    private static function componentesLivewire(Request $request): array
    {
        if (! $request->headers->has('X-Livewire') || ! is_array($request->input('components'))) {
            return [];
        }

        return collect($request->input('components'))
            ->map(fn ($componente) => json_decode((string) ($componente['snapshot'] ?? ''), true)['memo']['name'] ?? null)
            ->filter(fn ($nombre) => is_string($nombre) && preg_match('/^[a-z0-9.\-_]{1,120}$/i', $nombre))
            ->unique()
            ->values()
            ->all();
    }
}
