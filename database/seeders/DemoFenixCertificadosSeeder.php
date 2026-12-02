<?php

namespace Database\Seeders;

use App\Models\AptoFisico;
use Carbon\Carbon;

/** Paso 6: 3 certificados ficticios: pendiente, rechazado y vigente. */
class DemoFenixCertificadosSeeder extends DemoFenixBaseSeeder
{
    public function run(DemoFenixDefensaSeeder $carga): void
    {
        $carga->verificarEtapa();
        $duena = $this->duena();
        $hoy = Carbon::today(config('app.timezone'));
        $this->certificadoFicticio($carga, $this->socio(3), $duena, $hoy, AptoFisico::ESTADO_PENDIENTE_REVISION);
        $this->certificadoFicticio($carga, $this->socio(4), $duena, $hoy, AptoFisico::ESTADO_RECHAZADO);
        $this->certificadoFicticio($carga, $this->socio(12), $duena, $hoy, AptoFisico::ESTADO_VIGENTE);
        $this->command?->info('Certificados ficticios preparados: 0003 pendiente, 0004 rechazado, 0012 aprobado.');
    }
}
