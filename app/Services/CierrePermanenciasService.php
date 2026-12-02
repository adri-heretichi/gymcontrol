<?php

namespace App\Services;

use App\Models\Asistencia;
use App\Models\Auditoria;
use Illuminate\Support\Facades\DB;

class CierrePermanenciasService
{
    public function cerrarPendientes(): int
    {
        $momento = now(config('app.timezone'));
        $fechaLimite = $momento->toDateString();
        $cerradas = 0;

        Asistencia::query()->abierta()->where('fecha', '<', $fechaLimite)
            ->select('id')->eachById(function (Asistencia $pendiente) use ($momento, $fechaLimite, &$cerradas) {
                $cerradas += DB::transaction(function () use ($pendiente, $momento, $fechaLimite) {
                    $asistencia = Asistencia::query()->abierta()->where('fecha', '<', $fechaLimite)
                        ->lockForUpdate()->find($pendiente->id);
                    if (! $asistencia) {
                        return 0;
                    }

                    $asistencia->update([
                        'cierre_automatico_at' => $momento,
                        'metodo_salida' => 'cierre_automatico',
                        'operador_salida_id' => null,
                        'fecha_salida' => null,
                        'tiempo_permanencia' => null,
                    ]);

                    Auditoria::registrar(
                        tipoEvento: 'asistencia_fisica',
                        accion: 'permanencia_cerrada_automaticamente',
                        entidad: $asistencia,
                        datosDespues: [
                            'motivo' => Asistencia::MOTIVO_CIERRE_AUTOMATICO,
                            'cierre_automatico_at' => $momento->toIso8601String(),
                            'ejecutado_por' => 'sistema',
                        ],
                        ejecutadoPorSistema: true,
                    );

                    return 1;
                }, 3);
            });

        return $cerradas;
    }
}
