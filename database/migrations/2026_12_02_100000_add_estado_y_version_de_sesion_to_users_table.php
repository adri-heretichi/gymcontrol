<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Estado de la cuenta del operador y versión de sesión.
     *
     * - activo: una cuenta desactivada no puede iniciar sesión ni usar la API.
     * - sesion_version: se incrementa al cambiar rol, correo, contraseña o estado;
     *   las sesiones abiertas con una versión anterior se cierran solas.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('activo')->default(true)->after('rol');
            $table->unsignedInteger('sesion_version')->default(0)->after('activo');
            $table->timestamp('desactivado_at')->nullable()->after('sesion_version');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['activo', 'sesion_version', 'desactivado_at']);
        });
    }
};
