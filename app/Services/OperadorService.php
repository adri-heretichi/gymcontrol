<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de cuentas de operadores: estado activo/inactivo y la garantía de que
 * siempre quede al menos una cuenta de administración activa.
 */
class OperadorService
{
    public const MENSAJE_ULTIMO_ADMIN = 'Tiene que quedar al menos una cuenta de administración activa.';

    /**
     * Actualiza datos, rol y contraseña de un operador. Si cambian el rol, el correo
     * o la contraseña, el modelo invalida sus sesiones y tokens abiertos.
     */
    public function actualizar(User $operador, array $datos, User $responsable): User
    {
        Gate::forUser($responsable)->authorize('update', $operador);

        return DB::transaction(function () use ($operador, $datos, $responsable) {
            $this->bloquearAdministradores();
            $operador = User::query()->lockForUpdate()->findOrFail($operador->getKey());
            $antes = $operador->only(['id', 'name', 'email', 'rol', 'activo']);

            $dejaDeSerAdmin = $operador->esDuena() && isset($datos['rol']) && ! in_array($datos['rol'], ['admin', 'duena', 'dueña'], true);
            if ($dejaDeSerAdmin && $operador->estaActivo() && User::administradoresActivos($operador->getKey()) === 0) {
                throw ValidationException::withMessages(['rol' => self::MENSAJE_ULTIMO_ADMIN]);
            }

            $operador->fill($datos);
            $cambios = array_keys($operador->getDirty());
            $operador->save();

            Auditoria::registrar('administrativo', 'operador_actualizado', $operador,
                datosAntes: $antes,
                datosDespues: $operador->only(['id', 'name', 'email', 'rol', 'activo']) + [
                    'contrasena_cambiada' => in_array('password', $cambios, true),
                    'sesiones_invalidadas' => (bool) array_intersect($cambios, User::CAMPOS_QUE_INVALIDAN_SESIONES),
                ],
                userId: $responsable->id);

            return $operador;
        });
    }

    /**
     * Activa o desactiva una cuenta. Al desactivar se cierran sus sesiones y se revocan sus tokens.
     */
    public function cambiarEstado(User $operador, bool $activo, User $responsable): User
    {
        Gate::forUser($responsable)->authorize('update', $operador);

        if (! $activo && $operador->is($responsable)) {
            throw ValidationException::withMessages(['estado' => 'No podés desactivar tu propia cuenta.']);
        }

        return DB::transaction(function () use ($operador, $activo, $responsable) {
            $this->bloquearAdministradores();
            $operador = User::query()->lockForUpdate()->findOrFail($operador->getKey());

            if ($operador->estaActivo() === $activo) {
                return $operador;
            }

            if (! $activo && $operador->esDuena() && User::administradoresActivos($operador->getKey()) === 0) {
                throw ValidationException::withMessages(['estado' => self::MENSAJE_ULTIMO_ADMIN]);
            }

            $operador->forceFill([
                'activo' => $activo,
                'desactivado_at' => $activo ? null : now(),
            ])->save();

            // El modelo ya incrementó la versión de sesión y revocó los tokens; se refuerza por las dudas.
            if (! $activo) {
                $operador->tokens()->delete();
            }

            Auditoria::registrar('seguridad', $activo ? 'operador_activado' : 'operador_desactivado', $operador,
                datosAntes: ['activo' => ! $activo],
                datosDespues: ['activo' => $activo, 'sesiones_cerradas' => ! $activo, 'tokens_revocados' => ! $activo],
                userId: $responsable->id);

            return $operador;
        });
    }

    /**
     * Serializa los cambios sobre cuentas de administración para que dos operaciones
     * simultáneas no dejen el sistema sin administradores activos.
     */
    private function bloquearAdministradores(): void
    {
        User::query()->whereIn('rol', ['admin', 'duena', 'dueña'])->lockForUpdate()->get(['id']);
    }
}
