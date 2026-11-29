<?php

namespace Database\Seeders;

use App\Models\Grupo;
use App\Models\Socio;
use App\Services\CertificadoMedicoService;
use App\Services\CredencialService;
use Carbon\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/** Paso 2: 39 socios ficticios; el caso 0040 se registra en vivo. */
class DemoFenixSociosSeeder extends DemoFenixBaseSeeder
{
    public function run(): void
    {
        $this->verificarEntorno();
        if (Grupo::count() !== 7 || Socio::query()->exists()) {
            throw new RuntimeException('Primero ejecutar el seeder de grupos; los socios demo aún no deben existir.');
        }
        $hoy = Carbon::today(config('app.timezone'));
        foreach ($this->personas() as $codigo => [$nombre, $apellido, $sexo]) {
            Socio::create([
                'membresia_id' => null,
                'nombre' => $nombre,
                'apellido' => $apellido,
                'dni' => sprintf('99%06d', $codigo),
                'sexo' => $sexo,
                'correo' => sprintf('demo%04d@example.test', $codigo),
                'celular' => sprintf('3704%06d', $codigo),
                'token' => Str::random(40),
                'qr' => null,
                'pin' => null,
                'qr_token' => null,
                'estado_credencial' => CredencialService::ESTADO_SIN_EMITIR,
                'decision_medica' => CertificadoMedicoService::ESTADO_PENDIENTE,
                'fecha_alta' => $hoy->toDateString(),
                'fecha_vencimiento' => null,
                'estado' => 'activo',
            ]);
        }
        if (Socio::count() !== 39) {
            throw new RuntimeException('No se obtuvieron exactamente 39 socios de demostración.');
        }
        $this->command?->info('39 socios ficticios creados. El 0040 queda para el alta en vivo.');
    }
}
