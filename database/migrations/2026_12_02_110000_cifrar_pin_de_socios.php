<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El PIN de los socios pasa a guardarse cifrado (Recepción lo sigue viendo en la
 * ficha) junto a una huella HMAC-SHA256 que permite buscarlo y garantiza que no
 * se repita. Los PIN existentes se convierten sin cambiar su valor.
 *
 * Depende de APP_KEY: cambiarla invalida los PIN cifrados y sus huellas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('socios', function (Blueprint $table) {
            $table->char('pin_hash', 64)->nullable()->after('pin');
        });

        Schema::table('socios', function (Blueprint $table) {
            $table->dropUnique('socios_pin_unique');
            $table->dropIndex('socios_pin_index');
        });

        Schema::table('socios', function (Blueprint $table) {
            $table->text('pin')->nullable()->change();
        });

        DB::table('socios')->whereNotNull('pin')->orderBy('id')->chunkById(200, function ($socios) {
            foreach ($socios as $socio) {
                $pin = $this->descifrarSiHaceFalta((string) $socio->pin);
                DB::table('socios')->where('id', $socio->id)->update([
                    'pin' => Crypt::encryptString($pin),
                    'pin_hash' => hash_hmac('sha256', $pin, (string) config('app.key')),
                ]);
            }
        });

        Schema::table('socios', function (Blueprint $table) {
            $table->unique('pin_hash', 'socios_pin_hash_unique');
        });
    }

    public function down(): void
    {
        DB::table('socios')->whereNotNull('pin')->orderBy('id')->chunkById(200, function ($socios) {
            foreach ($socios as $socio) {
                DB::table('socios')->where('id', $socio->id)->update([
                    'pin' => $this->descifrarSiHaceFalta((string) $socio->pin),
                ]);
            }
        });

        Schema::table('socios', function (Blueprint $table) {
            $table->dropUnique('socios_pin_hash_unique');
            $table->dropColumn('pin_hash');
        });

        Schema::table('socios', function (Blueprint $table) {
            $table->string('pin', 6)->nullable()->change();
        });

        Schema::table('socios', function (Blueprint $table) {
            $table->index('pin', 'socios_pin_index');
            $table->unique('pin', 'socios_pin_unique');
        });
    }

    /**
     * Permite reejecutar la conversión sin cifrar dos veces el mismo PIN.
     */
    private function descifrarSiHaceFalta(string $valor): string
    {
        if (preg_match('/^\d{6}$/', $valor)) {
            return $valor;
        }

        try {
            return Crypt::decryptString($valor);
        } catch (DecryptException) {
            return $valor;
        }
    }
};
