<?php

namespace App\Services;

use App\Models\Pago;
use Carbon\Carbon;

/**
 * Reúne las alertas de seguridad que ve la dueña en el panel administrativo.
 */
class AlertasSeguridadService
{
    public function __construct(private readonly MonitorCredencialesService $credenciales) {}

    /**
     * @return list<array{tipo: string, titulo: string, detalle: string, momento: \Carbon\CarbonInterface}>
     */
    public function paraPanel(): array
    {
        return collect($this->credenciales->alertas())
            ->merge($this->anulacionesDePagos())
            ->sortByDesc(fn (array $alerta) => $alerta['momento']->getTimestamp())
            ->values()
            ->all();
    }

    /**
     * Días de la última semana con 3 o más pagos anulados.
     */
    public function anulacionesDePagos(): array
    {
        $umbral = max(1, (int) config('gymcontrol.alertas.anulaciones_por_dia', 3));
        $zona = config('app.timezone');

        return Pago::query()
            ->where('estado', Pago::ESTADO_ANULADO)
            ->where('anulado_at', '>=', now()->subDays(7)->startOfDay())
            ->get(['id', 'anulado_at', 'anulado_por', 'importe'])
            ->groupBy(fn (Pago $pago) => Carbon::parse($pago->anulado_at)->timezone($zona)->toDateString())
            ->filter(fn ($pagos) => $pagos->count() >= $umbral)
            ->map(fn ($pagos, $dia) => [
                'tipo' => 'anulaciones_de_pagos',
                'titulo' => 'Se anularon '.$pagos->count().' pagos el '.Carbon::parse($dia)->format('d/m'),
                'detalle' => sprintf(
                    'Total anulado: $%s. Revisá los motivos en Pagos o en Auditoría.',
                    number_format((float) $pagos->sum('importe'), 2, ',', '.')
                ),
                'momento' => Carbon::parse($pagos->max('anulado_at')),
            ])
            ->values()
            ->all();
    }
}
