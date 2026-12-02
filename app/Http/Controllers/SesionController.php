<?php

namespace App\Http\Controllers;

use App\Services\SesionOperadorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SesionController extends Controller
{
    public function __construct(private readonly SesionOperadorService $sesiones) {}

    /**
     * El navegador informa interacción real del operador (o «Seguir conectado»).
     * El middleware ya renovó el contador; acá solo se informa el tiempo restante.
     */
    public function actividad(Request $request): JsonResponse
    {
        return response()->json(['segundos_restantes' => $this->sesiones->segundosRestantes($request)]);
    }

    /**
     * El temporizador del navegador llegó al límite: se cierra y se audita la sesión.
     */
    public function inactividad(Request $request): JsonResponse
    {
        $mensaje = $this->sesiones->cerrar($request, SesionOperadorService::MOTIVO_INACTIVIDAD);

        return response()->json(['message' => $mensaje, 'redirect' => route('login')]);
    }
}
