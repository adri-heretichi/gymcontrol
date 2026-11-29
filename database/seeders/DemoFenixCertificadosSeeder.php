<?php

namespace Database\Seeders;

use App\Models\AptoFisico;
use App\Models\Socio;
use Carbon\Carbon;
use RuntimeException;

/** Paso 6: 3 certificados ficticios: pendiente, rechazado y vigente. */
class DemoFenixCertificadosSeeder extends DemoFenixBaseSeeder
{
    public function run(): void
    {
        $this->verificarEntorno();
        if (Socio::count() !== 39 || AptoFisico::query()->exists()
            || $this->socio(3)->decision_medica !== 'requerido'
            || $this->socio(4)->decision_medica !== 'requerido'
            || $this->socio(12)->decision_medica !== 'requerido') {
            throw new RuntimeException('Primero ejecutar decisiones médicas; no debe haber certificados previos.');
        }
        $duena = $this->duena();
        $hoy = Carbon::today(config('app.timezone'));
        $this->certificadoFicticio($this->socio(3), $duena, $hoy, AptoFisico::ESTADO_PENDIENTE_REVISION);
        $this->certificadoFicticio($this->socio(4), $duena, $hoy, AptoFisico::ESTADO_RECHAZADO);
        $this->certificadoFicticio($this->socio(12), $duena, $hoy, AptoFisico::ESTADO_VIGENTE);
        $this->command?->info('Certificados ficticios preparados: 0003 pendiente, 0004 rechazado, 0012 aprobado.');
    }
}
