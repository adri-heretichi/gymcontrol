<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - pago_detalles: precio de referencia de la disciplina y motivo del ajuste
 *   cuando el importe cobrado no coincide (descuento, beca u otro).
 * - pagos: índice por referencia para controlar que el mismo número de
 *   operación no se repita en pagos electrónicos activos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pago_detalles', function (Blueprint $table) {
            $table->decimal('precio_referencia', 10, 2)->nullable()->after('subtotal');
            $table->string('motivo_ajuste', 20)->nullable()->after('precio_referencia');
            $table->string('motivo_ajuste_detalle', 255)->nullable()->after('motivo_ajuste');
        });

        Schema::table('pagos', function (Blueprint $table) {
            $table->index('referencia', 'pagos_referencia_index');
        });
    }

    public function down(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            $table->dropIndex('pagos_referencia_index');
        });

        Schema::table('pago_detalles', function (Blueprint $table) {
            $table->dropColumn(['precio_referencia', 'motivo_ajuste', 'motivo_ajuste_detalle']);
        });
    }
};
