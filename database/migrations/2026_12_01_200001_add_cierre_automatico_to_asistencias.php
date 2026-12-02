<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asistencias', function (Blueprint $table) {
            $table->dateTime('cierre_automatico_at')->nullable();
            $table->index(['cierre_automatico_at', 'hora_salida', 'fecha'], 'asistencias_cierre_pendiente_idx');
        });
    }

    public function down(): void
    {
        Schema::table('asistencias', function (Blueprint $table) {
            $table->dropIndex('asistencias_cierre_pendiente_idx');
            $table->dropColumn('cierre_automatico_at');
        });
    }
};
