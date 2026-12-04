<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\Socio;

class AccessActivityService
{
    public function recent()
    {
        // Las consultas (PIN en Recepción, apertura del QR) no son movimientos de acceso.
        return Auditoria::where('tipo_evento', 'acceso')->whereNotIn('accion', ['consulta_pin_aprobada', 'consulta_pin_rechazada', 'consulta_qr_aprobada', 'consulta_qr_rechazada'])->orderByDesc('created_at')->orderByDesc('id')->limit(12)
            ->with(['auditable' => fn ($query) => $query->select(['id', 'nombre', 'apellido'])])
            ->get(['id', 'accion', 'auditable_type', 'auditable_id', 'datos_despues', 'created_at'])
            ->map(function (Auditoria $evento) {
                $datos = $evento->datos_despues ?? [];
                $salida = ($datos['metodo'] ?? '') === 'salida';
                $revocada = $evento->accion === 'salida_con_credencial_revocada';

                return ['id' => $evento->id, 'socio' => $evento->auditable instanceof Socio ? trim($evento->auditable->nombre.' '.$evento->auditable->apellido) : 'Credencial no identificada',
                    'momento' => $evento->created_at, 'operacion' => $salida ? 'Salida' : ($evento->accion === 'acceso_autorizado' ? 'Autorizado' : 'Denegado'),
                    'metodo' => match ($datos['metodo'] ?? '') {
                        'pin' => 'PIN', 'qr' => 'QR', 'salida' => 'Salida', default => 'Acceso'
                    },
                    'motivo' => $revocada ? 'Salida registrada con credencial revocada.'
                        : ($evento->accion === 'acceso_autorizado' ? ($salida ? 'Salida registrada.' : 'Acceso autorizado.') : ControlAccesoService::mensajeOperativo((string) ($datos['resultado'] ?? '')))];
            });
    }
}
