<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\User;
use App\Services\AuditoriaAutenticacion;
use App\Support\PermisosApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class AuthApiController extends Controller
{
    /**
     * Autentica un operador y retorna su token de acceso Sanctum.
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            AuditoriaAutenticacion::loginFallido((string) $request->email, 'login_api_fallido', $user);

            return response()->json([
                'success' => false,
                'message' => 'Credenciales inválidas'
            ], 401);
        }

        if (! $user->estaActivo()) {
            AuditoriaAutenticacion::loginFallido((string) $request->email, 'login_api_rechazado_cuenta_desactivada', $user);

            return response()->json([
                'success' => false,
                'message' => 'Tu cuenta está desactivada.'
            ], 403);
        }

        // Token con vencimiento (8 horas por defecto) y permisos limitados según el rol.
        $permisos = PermisosApi::paraUsuario($user);
        $vence = now()->addHours(max(1, (int) config('gymcontrol.api_token_horas', 8)));
        $token = $user->createToken('auth_token', $permisos, $vence)->plainTextToken;

        Auditoria::registrar('seguridad', 'login_api_exitoso', $user, datosDespues: [
            'permisos' => $permisos,
            'vence_at' => $vence->toIso8601String(),
        ], userId: $user->id);

        return response()->json([
            'success' => true,
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'expires_at' => $vence->toIso8601String(),
                'abilities' => $permisos,
                'rol' => $user->rol,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'rol' => $user->rol,
                ]
            ]
        ], 200);
    }

    /**
     * Invalida el token actual del usuario.
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        Auditoria::registrar('seguridad', 'logout_api', $request->user(), userId: $request->user()->id);

        return response()->json([
            'success' => true,
            'message' => 'Sesión cerrada correctamente'
        ], 200);
    }

    /**
     * Retorna la información del usuario autenticado.
     */
    public function me(Request $request)
    {
        $token = $request->user()->currentAccessToken();

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $request->user()->id,
                'name' => $request->user()->name,
                'email' => $request->user()->email,
                'rol' => $request->user()->rol,
                'abilities' => $token instanceof PersonalAccessToken ? $token->abilities : [],
                'expires_at' => $token instanceof PersonalAccessToken ? $token->expires_at?->toIso8601String() : null,
            ]
        ], 200);
    }
}
