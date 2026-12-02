<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro liviano de intentos con credenciales (PIN o QR) para detectar pruebas
 * de PIN y usos simultáneos por Terminal y QR. Nunca guarda la credencial: solo
 * su huella HMAC.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('intentos_credencial', function (Blueprint $table) {
            $table->id();
            $table->char('huella', 64);
            $table->string('metodo', 10); // pin, qr
            $table->string('canal', 20); // terminal, qr, recepcion, api
            $table->boolean('exitoso');
            $table->string('codigo', 60);
            $table->foreignId('socio_id')->nullable()->constrained('socios')->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['huella', 'created_at']);
            $table->index(['exitoso', 'created_at']);
            $table->index(['socio_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intentos_credencial');
    }
};
