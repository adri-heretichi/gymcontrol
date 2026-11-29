<?php

namespace Database\Seeders;

use App\Models\Socio;
use App\Services\CertificadoMedicoService;
use RuntimeException;

/** Paso 5: define el requisito médico de los socios preparados. */
class DemoFenixDecisionesMedicasSeeder extends DemoFenixBaseSeeder
{
    public function run(): void
    {
        $this->verificarEntorno();
        if (Socio::count() !== 39 || Socio::where('decision_medica', '!=', 'pendiente')->exists()) {
            throw new RuntimeException('Se esperan 39 socios con decisiones médicas pendientes al iniciar este paso.');
        }
        $duena = $this->duena();
        foreach ([15, 16, 17, 18, 19, 20, 21, 22, 23, 24] as $codigo) {
            $this->decidirMedico($this->socio($codigo), CertificadoMedicoService::ESTADO_NO_REQUERIDO, $duena);
        }
        foreach ([1, 3, 4, 12] as $codigo) {
            $this->decidirMedico($this->socio($codigo), CertificadoMedicoService::ESTADO_REQUERIDO, $duena);
        }
        foreach ([2, 5, 6, 7, 8, 11, 13, 14] as $codigo) {
            $this->decidirMedico($this->socio($codigo), CertificadoMedicoService::ESTADO_NO_REQUERIDO, $duena);
        }
        $this->command?->info('Decisiones médicas ficticias definidas. S01 requiere y no presentó certificado.');
    }
}
