<?php

namespace Database\Seeders;

use App\Models\AptoFisico;
use App\Models\Asistencia;
use App\Models\Disciplina;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\ListaEspera;
use App\Models\Pago;
use App\Models\PagoDetalle;
use App\Models\Socio;
use App\Models\User;
use App\Services\CredencialService;
use App\Services\PagoService;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Comprobaciones finales de coherencia sin imprimir credenciales. */
class DemoFenixVerificarSeeder extends DemoFenixBaseSeeder
{
    public function run(): void
    {
        $this->verificarEntorno();
        $esperado = [
            'usuarios' => [User::count(), 2], 'disciplinas' => [Disciplina::count(), 4],
            'grupos' => [Grupo::count(), 7], 'socios' => [Socio::count(), 39],
            'inscripciones' => [Inscripcion::count(), 38], 'pagos' => [Pago::count(), 22],
            'certificados' => [AptoFisico::count(), 3], 'listas_espera' => [ListaEspera::count(), 0],
            'asistencias' => [Asistencia::count(), 0],
        ];
        foreach ($esperado as $entidad => [$actual,$total]) {
            if ($actual !== $total) {
                throw new RuntimeException("$entidad: hay $actual, se esperaban $total.");
            }
        }
        $hc = $this->grupo('HC');
        if ($hc->limiteCupo() !== 15 || $hc->alumnosInscriptosCount() !== 15) {
            throw new RuntimeException('El grupo HC debe tener 15/15 plazas.');
        }
        if (Socio::where('estado_credencial', CredencialService::ESTADO_ACTIVO)
            ->whereNotNull('pin')->whereNotNull('qr_token')->count() !== 19
            || $this->socio(1)->pin !== null
            || $this->socio(3)->pin !== null
            || $this->socio(2)->estado_credencial !== CredencialService::ESTADO_ACTIVO) {
            throw new RuntimeException('El estado de credenciales no coincide con la demostración.');
        }
        $cuotaS02 = app(PagoService::class)->consultarCoberturaInscripcion($this->inscripcion(2, 'H15'));
        if ($cuotaS02['estado'] !== PagoDetalle::COBERTURA_VENCIDA
            || $this->socio(8)->estado_credencial !== CredencialService::ESTADO_ACTIVO) {
            throw new RuntimeException('S02 debe conservar su credencial con cuota vencida y S08 debe quedar listo para revocar.');
        }
        if ($this->socio(3)->aptosFisicos()->firstOrFail()->estado !== AptoFisico::ESTADO_PENDIENTE_REVISION
            || $this->socio(4)->aptosFisicos()->firstOrFail()->estado !== AptoFisico::ESTADO_RECHAZADO
            || $this->socio(12)->aptosFisicos()->firstOrFail()->estado !== AptoFisico::ESTADO_VIGENTE) {
            throw new RuntimeException('Los estados médicos no están listos.');
        }
        foreach (AptoFisico::all() as $certificado) {
            if (! $certificado->archivo || ! Storage::disk('local')->exists($certificado->archivo)) {
                throw new RuntimeException('Falta un archivo de certificado ficticio en el almacenamiento privado.');
            }
        }
        if (Socio::where('dni', '99000040')->exists()
            || $this->socio(6)->inscripciones()->count() !== 2
            || $this->inscripcion(6, 'H15')->pagoDetalles()->count() !== 1
            || $this->inscripcion(6, 'H17')->pagoDetalles()->exists()) {
            throw new RuntimeException('Los escenarios en vivo están alterados.');
        }
        $this->command?->info('LISTO: 7 grupos, 39 socios, 38 inscripciones, 22 pagos, 3 certificados, 19 credenciales; 0 esperas y 0 asistencias precreadas.');
    }
}
