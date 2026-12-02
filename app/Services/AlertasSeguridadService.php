<?php

namespace App\Services;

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
            ->sortByDesc(fn (array $alerta) => $alerta['momento']->getTimestamp())
            ->values()
            ->all();
    }
}
