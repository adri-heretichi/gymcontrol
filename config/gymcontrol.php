<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Restricción de red local para la terminal
    |--------------------------------------------------------------------------
    |
    | Define si el acceso a la ruta /terminal se restringe únicamente
    | a direcciones IP locales (127.0.0.1, ::1, Clase C y Clase A).
    |
    */
    'terminal_solo_red_local' => env('TERMINAL_SOLO_RED_LOCAL', true),

    /*
    |--------------------------------------------------------------------------
    | Cierre de sesión por inactividad (Administración y Recepción)
    |--------------------------------------------------------------------------
    |
    | Minutos sin interacción real del operador (mouse, teclado, clics o
    | scroll) antes de cerrar la sesión. Las actualizaciones en vivo no
    | cuentan como actividad. El aviso aparece los segundos indicados antes
    | del cierre.
    |
    */
    'inactividad_minutos' => (float) env('GYM_INACTIVIDAD_MINUTOS', 3),

    'inactividad_aviso_segundos' => (int) env('GYM_INACTIVIDAD_AVISO_SEGUNDOS', 30),

    /*
    |--------------------------------------------------------------------------
    | API
    |--------------------------------------------------------------------------
    |
    | Límite de peticiones por minuto y por usuario en la API, y duración de
    | los tokens Sanctum emitidos por /api/v1/auth/login.
    |
    */
    'api_peticiones_por_minuto' => (int) env('GYM_API_PETICIONES_POR_MINUTO', 60),

    'api_token_horas' => (int) env('GYM_API_TOKEN_HORAS', 8),

    /*
    |--------------------------------------------------------------------------
    | Alertas de seguridad en el panel de la dueña
    |--------------------------------------------------------------------------
    */
    'alertas' => [
        'horas_visibles' => 24,
        'ventana_minutos' => 10,
        'fallos_misma_credencial' => 5,
        'pins_distintos' => 8,
        'terminal_qr_segundos' => 120,
        'anulaciones_por_dia' => 3,
    ],
];
