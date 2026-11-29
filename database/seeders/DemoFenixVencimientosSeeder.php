<?php

namespace Database\Seeders;

use App\Models\PagoDetalle;
use App\Services\CredencialService;
use Carbon\Carbon;
use RuntimeException;

/** Paso 8: S02 conserva credencial emitida pero tiene cuota vencida. */
class DemoFenixVencimientosSeeder extends DemoFenixBaseSeeder
{
    public function run(DemoFenixDefensaSeeder $carga): void
    {
        $carga->verificarEtapa();
        $socio = $this->socio(2);
        if ($socio->estado_credencial !== CredencialService::ESTADO_ACTIVO) {
            throw new RuntimeException('Primero emitir legítimamente la credencial de 0002.');
        }
        $detalle = $this->inscripcion(2, 'H15')->pagoDetalles()->firstOrFail();
        if ($detalle->estado_cobertura !== PagoDetalle::COBERTURA_VIGENTE) {
            throw new RuntimeException('Este caso de vencimiento ya fue ejecutado o alterado.');
        }
        $hoy = Carbon::today(config('app.timezone'));
        $detalle->update([
            'fecha_inicio_cobertura' => $hoy->copy()->subDays(35)->toDateString(),
            'fecha_fin_cobertura' => $hoy->copy()->subDay()->toDateString(),
            'estado_cobertura' => PagoDetalle::COBERTURA_VENCIDA,
        ]);
        $this->command?->info('0002 vencido: PIN/QR conservados, próximo ingreso sujeto a rechazo.');
    }
}
