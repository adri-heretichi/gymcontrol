<?php

namespace App\Services;

use App\Models\Asistencia;
use App\Models\Auditoria;
use App\Models\ClasePermanencia;
use App\Models\Grupo;
use App\Models\Socio;
use Illuminate\Support\Collection;

class AccessActivityService
{
    /** Las consultas (PIN en Recepción, apertura del QR) no son movimientos de acceso. */
    private const CONSULTAS = ['consulta_pin_aprobada', 'consulta_pin_rechazada', 'consulta_qr_aprobada', 'consulta_qr_rechazada'];

    private const CIERRE_AUTOMATICO = 'permanencia_cerrada_automaticamente';

    /**
     * Últimos ingresos, rechazos, salidas y cierres automáticos, del más reciente al más antiguo.
     * Solo se consideran eventos ya ocurridos según el reloj local de GymControl.
     */
    public function recent(int $limite = 12): Collection
    {
        $ahora = now(config('app.timezone'));
        $eventos = Auditoria::query()
            ->where(fn ($query) => $query
                ->where(fn ($acceso) => $acceso->where('tipo_evento', 'acceso')->whereNotIn('accion', self::CONSULTAS))
                ->orWhere(fn ($cierre) => $cierre->where('tipo_evento', 'asistencia_fisica')->where('accion', self::CIERRE_AUTOMATICO)))
            ->where('created_at', '<=', $ahora)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limite)
            ->get(['id', 'accion', 'auditable_type', 'auditable_id', 'datos_despues', 'created_at']);

        $asistenciaDe = fn (Auditoria $evento) => $evento->accion === self::CIERRE_AUTOMATICO
            ? (int) $evento->auditable_id
            : (int) (($evento->datos_despues ?? [])['asistencia_id'] ?? 0);
        $asistencias = Asistencia::query()
            ->with('socio:id,nombre,apellido')
            ->whereIn('id', $eventos->map($asistenciaDe)->filter()->unique())
            ->get(['id', 'socio_id', 'metodo_salida'])
            ->keyBy('id');
        $grupoDeAsistencia = ClasePermanencia::query()
            ->join('asistencias_clases', 'asistencias_clases.id', '=', 'clase_permanencias.clase_id')
            ->whereIn('clase_permanencias.asistencia_id', $asistencias->keys())
            ->pluck('asistencias_clases.grupo_id', 'clase_permanencias.asistencia_id');
        $socios = Socio::query()
            ->whereIn('id', $eventos->where('auditable_type', Socio::class)->pluck('auditable_id')->unique())
            ->get(['id', 'nombre', 'apellido'])
            ->keyBy('id');

        $grupoId = function (Auditoria $evento) use ($asistenciaDe, $grupoDeAsistencia) {
            return (int) (($evento->datos_despues ?? [])['grupo_id'] ?? $grupoDeAsistencia[$asistenciaDe($evento)] ?? 0);
        };
        $grupos = Grupo::with('disciplina:id,nombre')
            ->whereIn('id', $eventos->map($grupoId)->filter()->unique())
            ->get(['id', 'nombre', 'disciplina_id'])
            ->mapWithKeys(fn (Grupo $grupo) => [$grupo->id => trim(($grupo->disciplina?->nombre ? $grupo->disciplina->nombre.' · ' : '').$grupo->nombre)]);

        return $eventos->map(function (Auditoria $evento) use ($asistencias, $asistenciaDe, $socios, $grupos, $grupoId) {
            $datos = $evento->datos_despues ?? [];
            $asistencia = $asistencias[$asistenciaDe($evento)] ?? null;
            $socio = $evento->auditable_type === Socio::class ? ($socios[$evento->auditable_id] ?? null) : $asistencia?->socio;
            $cierre = $evento->accion === self::CIERRE_AUTOMATICO;
            $salida = $cierre || ($datos['metodo'] ?? '') === 'salida';

            if ($cierre) {
                $operacion = 'Cierre automático';
                $metodo = 'Sistema';
                $motivo = 'Permanencia cerrada por el sistema; la asistencia a la clase se conserva.';
            } elseif ($salida) {
                $operacion = $evento->accion === 'acceso_denegado' ? 'Salida rechazada' : 'Salida';
                $metodo = self::etiquetaCanal($datos['origen'] ?? $asistencia?->metodo_salida);
                $motivo = match (true) {
                    $evento->accion === 'salida_con_credencial_revocada' => 'Salida registrada con credencial revocada.',
                    $evento->accion === 'acceso_autorizado' => 'Salida registrada.',
                    default => ControlAccesoService::mensajeOperativo((string) ($datos['resultado'] ?? '')),
                };
            } else {
                $operacion = $evento->accion === 'acceso_autorizado' ? 'Ingreso' : 'Ingreso rechazado';
                $metodo = self::etiquetaCanal($datos['origen'] ?? null, $datos['metodo'] ?? null);
                $motivo = $evento->accion === 'acceso_autorizado'
                    ? 'Acceso autorizado.'
                    : ControlAccesoService::mensajeOperativo((string) ($datos['resultado'] ?? ''));
            }

            return [
                'id' => $evento->id,
                'socio' => $socio ? trim($socio->nombre.' '.$socio->apellido) : 'Credencial no identificada',
                'momento' => $evento->created_at,
                'operacion' => $operacion,
                'metodo' => $metodo,
                'sistema' => $cierre,
                'grupo' => $grupos[$grupoId($evento)] ?? null,
                'motivo' => $motivo,
            ];
        });
    }

    /** Nombre visible del canal con que se registró el movimiento. */
    public static function etiquetaCanal(?string $origen, ?string $metodo = null): string
    {
        return match ($origen) {
            'pin_terminal' => 'PIN · Terminal',
            'pin_recepcion' => 'PIN · Recepción',
            'qr_movil' => 'QR',
            'manual_operador' => 'Manual · Recepción',
            'correccion_admin' => 'Corrección',
            'cierre_automatico' => 'Sistema',
            default => match ($metodo) {
                'pin' => 'PIN',
                'qr' => 'QR',
                default => 'No registrado',
            },
        };
    }
}
