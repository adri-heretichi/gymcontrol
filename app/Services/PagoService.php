<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\Inscripcion;
use App\Models\Pago;
use App\Models\PagoDetalle;
use App\Models\Socio;
use App\Models\User;
use App\Support\CacheCompartida;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * PagoService – Servicio centralizado de pagos y coberturas.
 *
 * Toda la lógica de negocio relacionada con:
 *   - Registro de pagos y sus detalles.
 *   - Consulta de cobertura por inscripción.
 *   - Verificación de vigencia.
 *   - Renovaciones.
 *   - Detección de duplicaciones.
 *   - Correcciones administrativas auditadas.
 *   - Datos para el futuro motor de acceso.
 *
 * IMPORTANTE:
 *   - Un pago nunca aprueba automáticamente una inscripción.
 *   - Un pago nunca emite credenciales.
 *   - Las coberturas son independientes por inscripción.
 *   - Los pagos históricos (sin operador_id) se conservan intactos.
 */
class PagoService
{
    // ─── Constantes internas ───────────────────────────────────────────────────

    /** Margen de tolerancia en días para detectar superposición de coberturas. */
    private const TOLERANCIA_SUPERPOSICION_DIAS = 0;

    /** Cobertura máxima por ítem de pago. */
    public const MESES_MAXIMOS_POR_PAGO = 3;

    /** La cobertura no puede empezar más de estos días antes de la fecha de pago. */
    public const DIAS_MAXIMOS_COBERTURA_RETROACTIVA = 30;

    /** Anular pagos más viejos que esto exige confirmación extra y motivo detallado. */
    public const DIAS_ANULACION_SIN_CONFIRMACION = 30;

    public const MINIMO_MOTIVO_DETALLADO = 30;

    // ─── 1. Registro de pagos ──────────────────────────────────────────────────

    /**
     * Registra un pago con uno o varios detalles de cobertura.
     *
     * @param  Socio  $socio  Socio al que pertenece el pago.
     * @param  array  $detalles  Array de detalles. Cada elemento debe tener:
     *                           - inscripcion_id (int, approved or pending enrollment)
     *                           - concepto       (string)
     *                           - fecha_inicio   (string Y-m-d)
     *                           - fecha_fin      (string Y-m-d)
     *                           - subtotal       (numeric, positivo)
     * @param  string  $medioPago  Clave del medio de pago.
     * @param  User  $operador  Usuario que registra el cobro.
     * @param  string|null  $referencia  Referencia de la operación electrónica o recibo de efectivo.
     * @param  string|null  $fechaPago  Fecha del pago (default: hoy).
     *
     * @throws \InvalidArgumentException si algún detalle es inválido.
     * @throws \DomainException si se detecta una cobertura duplicada.
     */
    public function registrarPago(
        Socio $socio,
        array $detalles,
        string $medioPago,
        User $operador,
        ?string $referencia = null,
        ?string $fechaPago = null
    ): Pago {
        Gate::forUser($operador)->authorize('create', Pago::class);

        $this->validarDetalles($detalles);
        if (! array_key_exists($medioPago, Pago::mediosParaRegistrar($operador))) {
            throw new \InvalidArgumentException('El medio de pago no está habilitado para este operador.');
        }

        $referencia = trim($referencia ?? '');
        if ($medioPago !== 'efectivo' && $referencia === '') {
            throw new \InvalidArgumentException('Ingresá la referencia de la operación electrónica acreditada o aprobada.');
        }
        if (mb_strlen($referencia) > 100) {
            throw new \InvalidArgumentException('La referencia admite hasta 100 caracteres.');
        }
        $referencia = $referencia === '' ? null : $referencia;

        $coberturasSolicitadas = [];
        foreach ($detalles as $det) {
            $clave = implode('|', [
                (int) $det['inscripcion_id'],
                Carbon::parse($det['fecha_inicio'])->toDateString(),
                Carbon::parse($det['fecha_fin'])->toDateString(),
            ]);
            if (isset($coberturasSolicitadas[$clave])) {
                throw new \DomainException('El pago contiene dos detalles para la misma inscripción y período.');
            }
            $coberturasSolicitadas[$clave] = true;
        }

        $fechaPagoFinal = $fechaPago
            ? Carbon::parse($fechaPago)->toDateString()
            : Carbon::now(config('app.timezone'))->toDateString();

        $this->validarCoberturaCoherente($detalles, $fechaPagoFinal);

        $importeTotal = collect($detalles)->sum('subtotal');
        $inscripcionIds = collect($detalles)->pluck('inscripcion_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();

        $registrar = fn () => DB::transaction(function () use (
            $socio, $detalles, $medioPago, $operador, $referencia,
            $fechaPagoFinal, $importeTotal, $inscripcionIds
        ) {
            $this->verificarReferenciaUnica($medioPago, $referencia);

            $inscripciones = Inscripcion::query()
                ->with('grupo.disciplina')
                ->whereIn('id', $inscripcionIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $ajustes = [];
            foreach ($detalles as $i => $det) {
                $inscripcion = $inscripciones->get((int) $det['inscripcion_id']);
                $detalles[$i] = $this->evaluarAjusteDeImporte($det, $inscripcion, $i + 1);
                if ($detalles[$i]['motivo_ajuste'] !== null) {
                    $ajustes[] = [
                        'inscripcion_id' => (int) $det['inscripcion_id'],
                        'precio_referencia' => $detalles[$i]['precio_referencia'],
                        'importe' => (float) $det['subtotal'],
                        'motivo' => $detalles[$i]['motivo_ajuste'],
                        'detalle' => $detalles[$i]['motivo_ajuste_detalle'],
                    ];
                }
            }

            foreach ($detalles as $det) {
                $inscripcion = $inscripciones->get((int) $det['inscripcion_id']);
                if (! $inscripcion || (int) $inscripcion->socio_id !== (int) $socio->id) {
                    throw new \InvalidArgumentException('La inscripción seleccionada no pertenece al socio del pago.');
                }

                if (! in_array($inscripcion->estado, [
                    Inscripcion::ESTADO_APROBADA,
                    Inscripcion::ESTADO_PENDIENTE,
                ], true)) {
                    throw new \InvalidArgumentException('No se puede asociar un pago a una inscripción rechazada o dada de baja.');
                }

                $this->verificarSinDuplicacion(
                    $inscripcion->id,
                    $det['fecha_inicio'],
                    $det['fecha_fin'],
                    null
                );
            }

            // Crear el pago principal
            $pago = Pago::create([
                'socio_id' => $socio->id,
                'operador_id' => $operador->id,
                'fecha_pago' => $fechaPagoFinal,
                'importe' => $importeTotal,
                'metodo_pago' => $medioPago,
                'referencia' => $referencia,
                'estado' => Pago::ESTADO_ACTIVO,
            ]);

            // Crear cada detalle de cobertura
            foreach ($detalles as $det) {
                $pago->detalles()->create([
                    'inscripcion_id' => (int) $det['inscripcion_id'],
                    'membresia_id' => null,
                    'concepto' => $det['concepto'],
                    'fecha_inicio_cobertura' => $det['fecha_inicio'],
                    'fecha_fin_cobertura' => $det['fecha_fin'],
                    'subtotal' => $det['subtotal'],
                    'estado_cobertura' => PagoDetalle::COBERTURA_VIGENTE,
                    'precio_referencia' => $det['precio_referencia'],
                    'motivo_ajuste' => $det['motivo_ajuste'],
                    'motivo_ajuste_detalle' => $det['motivo_ajuste_detalle'],
                ]);
            }

            // Auditoría
            $this->registrarAuditoria($operador, 'pago_creado', $pago, [
                'pago_id' => $pago->id,
                'socio_id' => $socio->id,
                'importe' => $importeTotal,
                'inscripcion_ids' => $inscripcionIds->all(),
                'fecha_pago' => $fechaPagoFinal,
                'metodo_pago' => $medioPago,
                'detalles_count' => count($detalles),
                'referencia' => $referencia,
                'ajustes_de_importe' => count($ajustes),
            ]);

            if ($ajustes !== []) {
                $this->registrarAuditoria($operador, 'pago_con_importe_ajustado', $pago, [
                    'pago_id' => $pago->id,
                    'socio_id' => $socio->id,
                    'ajustes' => $ajustes,
                ]);
            }

            return $pago->fresh(['detalles']);
        });

        if ($referencia === null || $medioPago === 'efectivo') {
            return $registrar();
        }

        // Serializa los cobros con el mismo número de operación para que dos cargas simultáneas no lo dupliquen.
        return CacheCompartida::store()->lock('gym:pago:referencia:'.sha1(self::normalizarReferencia($referencia)), 15)->block(10, $registrar);

    }

    // ─── 2. Consulta de cobertura ──────────────────────────────────────────────

    /**
     * Consulta la cobertura vigente de una inscripción en una fecha determinada.
     *
     * Devuelve un array con:
     *   - vigente         (bool)
     *   - fecha_inicio    (string|null)
     *   - fecha_fin       (string|null)
     *   - dias_restantes  (int)
     *   - estado          ('vigente' | 'proxima' | 'vencida' | 'suspendida' | 'sin_cobertura')
     *   - pago_id         (int|null) – pago activo más reciente
     *   - inscripcion_estado (string) – estado de la inscripción misma
     *
     * NOTA: La cobertura puede existir aunque la inscripción esté pendiente.
     * En ese caso vigente=true pero la inscripción no está aprobada.
     */
    public function consultarCoberturaInscripcion(
        Inscripcion $inscripcion,
        ?string $fecha = null
    ): array {
        $hoy = $fecha
            ? Carbon::parse($fecha)->toDateString()
            : Carbon::now(config('app.timezone'))->toDateString();

        // Buscar la cobertura activa más reciente (pago no anulado)
        $detalle = PagoDetalle::whereHas('pago', fn ($q) => $q
            ->where('estado', Pago::ESTADO_ACTIVO)
            ->where('socio_id', $inscripcion->socio_id))
            ->where('inscripcion_id', $inscripcion->id)
            ->where('estado_cobertura', PagoDetalle::COBERTURA_VIGENTE)
            ->vigenteEn($hoy)
            ->orderByDesc('fecha_fin_cobertura')
            ->first();

        if ($detalle) {
            return [
                'vigente' => true,
                'fecha_inicio' => $detalle->fecha_inicio_cobertura->toDateString(),
                'fecha_fin' => $detalle->fecha_fin_cobertura->toDateString(),
                'dias_restantes' => $detalle->diasRestantes($hoy),
                'estado' => PagoDetalle::COBERTURA_VIGENTE,
                'pago_id' => $detalle->pago_id,
                'importe' => $detalle->subtotal,
                'inscripcion_estado' => $inscripcion->estado,
            ];
        }

        // Sin cobertura activa para la fecha dada
        // Buscamos el último período para saber si fue pagado alguna vez
        $ultimoDetalle = PagoDetalle::whereHas('pago', fn ($q) => $q
            ->where('estado', Pago::ESTADO_ACTIVO)
            ->where('socio_id', $inscripcion->socio_id))
            ->where('inscripcion_id', $inscripcion->id)
            ->orderByDesc('fecha_fin_cobertura')
            ->first();

        $estado = $ultimoDetalle?->estadoTemporal($hoy) ?? 'sin_cobertura';
        if ($estado === PagoDetalle::COBERTURA_VIGENTE
            && $ultimoDetalle->estado_cobertura === PagoDetalle::COBERTURA_SUSPENDIDA) {
            $estado = PagoDetalle::COBERTURA_SUSPENDIDA;
        }

        return [
            'vigente' => false,
            'fecha_inicio' => $ultimoDetalle?->fecha_inicio_cobertura?->toDateString(),
            'fecha_fin' => $ultimoDetalle?->fecha_fin_cobertura?->toDateString(),
            'dias_restantes' => 0,
            'estado' => $estado,
            'pago_id' => $ultimoDetalle?->pago_id,
            'importe' => $ultimoDetalle?->subtotal,
            'inscripcion_estado' => $inscripcion->estado,
        ];
    }

    /**
     * Consulta las coberturas de todas las inscripciones de un socio.
     *
     * Devuelve una Collection indexada por inscripcion_id.
     * Incluye la disciplina para fácil acceso.
     */
    public function consultarCoberturasSocio(Socio $socio, ?string $fecha = null): Collection
    {
        $inscripciones = $socio->inscripciones()
            ->with(['grupo.disciplina'])
            ->whereIn('estado', [Inscripcion::ESTADO_APROBADA, Inscripcion::ESTADO_PENDIENTE])
            ->get();

        return $inscripciones->mapWithKeys(function (Inscripcion $inscripcion) use ($fecha) {
            $cobertura = $this->consultarCoberturaInscripcion($inscripcion, $fecha);
            $cobertura['disciplina'] = $inscripcion->grupo?->disciplina?->nombre ?? 'Sin disciplina';
            $cobertura['grupo'] = $inscripcion->grupo?->nombre ?? '—';
            $cobertura['inscripcion_id'] = $inscripcion->id;

            return [$inscripcion->id => $cobertura];
        });
    }

    /**
     * Calcula la próxima fecha de inicio de cobertura para una inscripción.
     * Si ya hay cobertura activa, la fecha de inicio es el día siguiente al vencimiento actual.
     * Si no hay cobertura, devuelve hoy.
     */
    public function obtenerProximaFechaInicio(Inscripcion $inscripcion): string
    {
        $ultimoDetalle = PagoDetalle::whereHas('pago', fn ($q) => $q
            ->where('estado', Pago::ESTADO_ACTIVO)
            ->where('socio_id', $inscripcion->socio_id))
            ->where('inscripcion_id', $inscripcion->id)
            ->where('estado_cobertura', PagoDetalle::COBERTURA_VIGENTE)
            ->orderByDesc('fecha_fin_cobertura')
            ->first();

        $hoy = Carbon::now(config('app.timezone'))->startOfDay();
        if ($ultimoDetalle && $ultimoDetalle->fecha_fin_cobertura->gte($hoy)) {
            // Renovación anticipada: comienza el día siguiente al vencimiento actual
            return $ultimoDetalle->fecha_fin_cobertura->copy()->addDay()->toDateString();
        }

        return $hoy->toDateString();
    }

    // ─── 3. Recaudación ────────────────────────────────────────────────────────

    /**
     * Recaudación general filtrada por rango de fechas (exclusivo de la dueña).
     *
     * @param  User  $duena  Quien consulta (debe ser dueña; la Policy lo verifica en el controller).
     * @param  string  $desde  Fecha inicial Y-m-d.
     * @param  string  $hasta  Fecha final Y-m-d.
     */
    public function obtenerRecaudacionGeneral(string $desde, string $hasta, User $duena): array
    {
        Gate::forUser($duena)->authorize('verRecaudacion', Pago::class);

        $query = Pago::activos()
            ->whereBetween('fecha_pago', [$desde, $hasta])
            ->with(['socio', 'operador', 'detalles.inscripcion.grupo.disciplina']);

        $pagos = $query->orderByDesc('fecha_pago')->get();
        $total = $pagos->sum('importe');
        $porMetodo = $pagos->groupBy('metodo_pago')
            ->map(fn ($g) => ['cantidad' => $g->count(), 'total' => $g->sum('importe')]);

        return [
            'pagos' => $pagos,
            'total' => $total,
            'por_metodo' => $porMetodo,
            'desde' => $desde,
            'hasta' => $hasta,
        ];
    }

    // ─── 4. Corrección administrativa ─────────────────────────────────────────

    /**
     * Anulación interna de un pago (solo la dueña).
     *
     * NO borra el pago. Lo marca como 'anulado' y queda auditado.
     * Las coberturas derivadas quedan con estado 'suspendida'.
     */
    public function anularPago(Pago $pago, User $duena, string $motivo, bool $confirmacionExtra = false): Pago
    {
        Gate::forUser($duena)->authorize('anular', $pago);

        if ($pago->estaAnulado()) {
            throw new \InvalidArgumentException('El pago ya está anulado.');
        }

        if (empty(trim($motivo))) {
            throw new \InvalidArgumentException('El motivo de anulación es obligatorio.');
        }

        $antiguedad = $this->antiguedadEnDias($pago);
        if ($this->requiereConfirmacionExtraParaAnular($pago)) {
            if (! $confirmacionExtra) {
                throw new \DomainException('Este pago tiene más de '.self::DIAS_ANULACION_SIN_CONFIRMACION.' días: confirmá la anulación de forma explícita.');
            }
            if (mb_strlen(trim($motivo)) < self::MINIMO_MOTIVO_DETALLADO) {
                throw new \DomainException('Para anular un pago de más de '.self::DIAS_ANULACION_SIN_CONFIRMACION.' días detallá el motivo (al menos '.self::MINIMO_MOTIVO_DETALLADO.' caracteres).');
            }
        }

        return DB::transaction(function () use ($pago, $duena, $motivo, $antiguedad, $confirmacionExtra) {
            $pago->update([
                'estado' => Pago::ESTADO_ANULADO,
                'anulado_por' => $duena->id,
                'anulado_at' => now(),
                'motivo_anulacion' => $motivo,
            ]);

            // Marcar coberturas como suspendidas (no se borran)
            $pago->detalles()->update(['estado_cobertura' => PagoDetalle::COBERTURA_SUSPENDIDA]);

            $this->registrarAuditoria($duena, 'pago_anulado', $pago, [
                'pago_id' => $pago->id,
                'socio_id' => $pago->socio_id,
                'importe' => $pago->importe,
                'motivo' => $motivo,
                'antiguedad_dias' => $antiguedad,
                'confirmacion_extra' => $confirmacionExtra && $antiguedad > self::DIAS_ANULACION_SIN_CONFIRMACION,
            ]);

            return $pago->fresh();
        });
    }

    // ─── 5. Motor de acceso (interfaz) ────────────────────────────────────────

    /**
     * Devuelve el estado económico para el futuro motor de acceso.
     *
     * Retorna un array compacto:
     *   - inscripcion_id
     *   - disciplina
     *   - cobertura_vigente  (bool)
     *   - inscripcion_aprobada (bool) — el motor de acceso DEBE verificar ambos
     *   - fecha_fin          (string|null)
     *
     * Un socio puede tener cobertura vigente pero inscripción pendiente;
     * en ese caso el acceso NO debe ser habilitado.
     */
    public function estadoAccesoInscripcion(Inscripcion $inscripcion, ?string $fecha = null): array
    {
        $cobertura = $this->consultarCoberturaInscripcion($inscripcion, $fecha);

        return [
            'inscripcion_id' => $inscripcion->id,
            'disciplina' => $inscripcion->grupo?->disciplina?->nombre ?? 'Sin disciplina',
            'cobertura_vigente' => $cobertura['vigente'],
            'inscripcion_aprobada' => $inscripcion->estaAprobada(),
            'fecha_fin' => $cobertura['fecha_fin'],
        ];
    }

    public function requiereConfirmacionExtraParaAnular(Pago $pago): bool
    {
        return $this->antiguedadEnDias($pago) > self::DIAS_ANULACION_SIN_CONFIRMACION;
    }

    private function antiguedadEnDias(Pago $pago): int
    {
        return (int) Carbon::parse($pago->fecha_pago)->startOfDay()
            ->diffInDays(Carbon::now(config('app.timezone'))->startOfDay(), false);
    }

    // ─── Validaciones internas ─────────────────────────────────────────────────

    public static function normalizarReferencia(string $referencia): string
    {
        return mb_strtoupper(str_replace(' ', '', trim($referencia)));
    }

    /**
     * Un mismo número de operación no puede repetirse en pagos electrónicos activos.
     */
    private function verificarReferenciaUnica(string $medioPago, ?string $referencia): void
    {
        if ($medioPago === 'efectivo' || $referencia === null) {
            return;
        }

        $existente = Pago::query()
            ->where('estado', Pago::ESTADO_ACTIVO)
            ->where('metodo_pago', '!=', 'efectivo')
            ->whereNotNull('referencia')
            ->whereRaw("REPLACE(UPPER(referencia), ' ', '') = ?", [self::normalizarReferencia($referencia)])
            ->lockForUpdate()
            ->first(['id']);

        if ($existente) {
            throw new \DomainException("El número de operación {$referencia} ya está registrado en el pago #{$existente->id}. Revisá la referencia.");
        }
    }

    /**
     * Cobertura coherente: como máximo 3 meses por ítem y sin empezar más de 30 días antes del pago.
     */
    private function validarCoberturaCoherente(array $detalles, string $fechaPago): void
    {
        $limiteInicio = Carbon::parse($fechaPago)->subDays(self::DIAS_MAXIMOS_COBERTURA_RETROACTIVA)->startOfDay();

        foreach (array_values($detalles) as $i => $det) {
            $n = $i + 1;
            $inicio = Carbon::parse($det['fecha_inicio'])->startOfDay();
            $fin = Carbon::parse($det['fecha_fin'])->startOfDay();

            if ($inicio->lt($limiteInicio)) {
                throw new \InvalidArgumentException("La cobertura del ítem #{$n} no puede empezar más de ".self::DIAS_MAXIMOS_COBERTURA_RETROACTIVA.' días antes de la fecha de pago.');
            }

            if ($fin->gte($inicio->copy()->addMonthsNoOverflow(self::MESES_MAXIMOS_POR_PAGO))) {
                throw new \InvalidArgumentException("La cobertura del ítem #{$n} supera los ".self::MESES_MAXIMOS_POR_PAGO.' meses permitidos por pago.');
            }
        }
    }

    /**
     * Si el importe no coincide con el precio de la disciplina por los meses cubiertos,
     * exige un motivo (descuento, beca u otro).
     */
    private function evaluarAjusteDeImporte(array $det, ?Inscripcion $inscripcion, int $n): array
    {
        $motivo = is_string($det['motivo_ajuste'] ?? null) ? trim($det['motivo_ajuste']) : '';
        $detalleMotivo = is_string($det['motivo_ajuste_detalle'] ?? null) ? trim($det['motivo_ajuste_detalle']) : '';

        $det['precio_referencia'] = null;
        $det['motivo_ajuste'] = null;
        $det['motivo_ajuste_detalle'] = null;

        $precio = $inscripcion?->grupo?->disciplina?->precio;
        if ($precio === null) {
            return $det;
        }

        $esperado = round((float) $precio * $this->mesesCubiertos($det['fecha_inicio'], $det['fecha_fin']), 2);
        $det['precio_referencia'] = $esperado;
        if (abs($esperado - (float) $det['subtotal']) < 0.01) {
            return $det;
        }

        if (! array_key_exists($motivo, PagoDetalle::MOTIVOS_AJUSTE)) {
            throw new \InvalidArgumentException(sprintf(
                'El importe del ítem #%d ($%s) no coincide con el precio de la disciplina ($%s). Indicá el motivo: descuento, beca u otro.',
                $n,
                number_format((float) $det['subtotal'], 2, ',', '.'),
                number_format($esperado, 2, ',', '.')
            ));
        }

        if ($motivo === 'otro' && mb_strlen($detalleMotivo) < 5) {
            throw new \InvalidArgumentException("Detallá el motivo del ajuste del ítem #{$n}.");
        }

        if (mb_strlen($detalleMotivo) > 255) {
            throw new \InvalidArgumentException("El detalle del motivo del ítem #{$n} admite hasta 255 caracteres.");
        }

        $det['motivo_ajuste'] = $motivo;
        $det['motivo_ajuste_detalle'] = $detalleMotivo !== '' ? $detalleMotivo : null;

        return $det;
    }

    private function mesesCubiertos(string $inicio, string $fin): int
    {
        $desde = Carbon::parse($inicio)->startOfDay();
        $hasta = Carbon::parse($fin)->startOfDay()->addDay();

        return max(1, (int) ceil(round($desde->floatDiffInMonths($hasta), 3)));
    }

    /**
     * Valida el array de detalles antes de iniciar la transacción.
     *
     * @throws \InvalidArgumentException
     */
    private function validarDetalles(array $detalles): void
    {
        if (empty($detalles)) {
            throw new \InvalidArgumentException('El pago debe tener al menos un concepto.');
        }

        foreach ($detalles as $i => $det) {
            $idx = $i + 1;

            if (empty($det['inscripcion_id']) || ! filter_var($det['inscripcion_id'], FILTER_VALIDATE_INT)) {
                throw new \InvalidArgumentException("El detalle #{$idx} debe estar asociado a una inscripción.");
            }

            if (! empty($det['membresia_id'])) {
                throw new \InvalidArgumentException('Los pagos nuevos deben asociarse a una inscripción, no a una membresía general.');
            }

            if (empty($det['concepto'])) {
                throw new \InvalidArgumentException("El concepto del detalle #{$idx} es obligatorio.");
            }

            if (empty($det['fecha_inicio']) || empty($det['fecha_fin'])) {
                throw new \InvalidArgumentException("Las fechas del detalle #{$idx} son obligatorias.");
            }

            $inicio = Carbon::parse($det['fecha_inicio'])->startOfDay();
            $fin = Carbon::parse($det['fecha_fin'])->startOfDay();

            if ($fin->lt($inicio)) {
                throw new \InvalidArgumentException(
                    "La fecha de fin del detalle #{$idx} no puede ser anterior a la de inicio."
                );
            }

            $subtotal = (float) ($det['subtotal'] ?? -1);
            if ($subtotal < 0) {
                throw new \InvalidArgumentException(
                    "El subtotal del detalle #{$idx} no puede ser negativo."
                );
            }
        }
    }

    /**
     * Verifica que no exista ya una cobertura activa que se superponga exactamente
     * con el período solicitado para la misma inscripción.
     *
     * Permite renovaciones legítimas con períodos diferentes.
     * Solo bloquea duplicaciones exactas o superposiciones idénticas.
     *
     * @param  int|null  $excludePagoId  Excluir el propio pago en edición (para updates).
     */
    public function verificarSinDuplicacion(
        int $inscripcionId,
        string $fechaInicio,
        string $fechaFin,
        ?int $excludePagoId = null
    ): void {
        $fechaInicioStr = Carbon::parse($fechaInicio)->toDateString();
        $fechaFinStr = Carbon::parse($fechaFin)->toDateString();

        $inscripcion = Inscripcion::findOrFail($inscripcionId);
        $query = PagoDetalle::whereHas('pago', fn ($q) => $q
            ->where('estado', Pago::ESTADO_ACTIVO)
            ->where('socio_id', $inscripcion->socio_id))
            ->where('inscripcion_id', $inscripcionId)
            ->whereDate('fecha_inicio_cobertura', $fechaInicioStr)
            ->whereDate('fecha_fin_cobertura', $fechaFinStr);

        if ($excludePagoId) {
            $query->where('pago_id', '!=', $excludePagoId);
        }

        if ($query->exists()) {
            throw new \DomainException(
                "Ya existe una cobertura activa para esta inscripción con el mismo período ({$fechaInicio} – {$fechaFin}). "
                .'Para renovar, utilizá fechas distintas.'
            );
        }
    }

    // ─── Auditoría ─────────────────────────────────────────────────────────────

    private function registrarAuditoria(User $user, string $accion, ?Model $entidad = null, array $datos = []): void
    {
        Auditoria::registrar(
            tipoEvento: 'administrativo',
            accion: $accion,
            entidad: $entidad,
            datosAntes: null,
            datosDespues: $datos,
            userId: $user->id,
        );
    }
}
