<?php

return [
    'database' => env('GYMCONTROL_DEMO_DATABASE'),
    'allow_current_database' => false,
    'admin_password' => env('GYMCONTROL_DEMO_ADMIN_PASSWORD'),
    'reception_password' => env('GYMCONTROL_DEMO_RECEPTION_PASSWORD'),

    // Fecha de la defensa: el historial de ensayo se registra el día anterior.
    'fecha_defensa' => env('GYMCONTROL_DEMO_FECHA_DEFENSA', '2026-12-09'),
];
