<?php

namespace Database\Seeders;

use App\Models\Socio;
use App\Services\CertificadoMedicoService;
use App\Services\CredencialService;
use Carbon\Carbon;
use Illuminate\Support\Str;

/** Paso 2: 39 socios ficticios; el caso 0040 se registra en vivo. */
class DemoFenixSociosSeeder extends DemoFenixBaseSeeder
{
    public function run(DemoFenixDefensaSeeder $carga): void
    {
        $carga->verificarEtapa();
        $hoy = Carbon::today(config('app.timezone'));
        foreach ($this->personas() as $codigo => [$nombre, $apellido, $sexo]) {
            Socio::create([
                'membresia_id' => null,
                'nombre' => $nombre,
                'apellido' => $apellido,
                'dni' => $this->dniDemo($codigo),
                'sexo' => $sexo,
                'correo' => $this->correoDemo($codigo),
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
        $this->command?->info('39 socios ficticios creados. El 0040 queda para el alta en vivo.');
    }
}
