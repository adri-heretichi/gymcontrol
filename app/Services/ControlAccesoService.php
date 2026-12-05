<?php

namespace App\Services;

use App\Support\ReglasCorreccion;
use App\Models\Asistencia;
use App\Models\Auditoria;
use App\Models\Grupo;
use App\Models\GrupoHorario;
use App\Models\Inscripcion;
use App\Models\PagoDetalle;
use App\Models\Socio;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ControlAccesoService
{
    public const ANTICIPACION_INGRESO_MINUTOS = 5;

    public const LIMITE_TARDANZA_INGRESO_MINUTOS = 30;
    private const CODIGOS_DENEGACION_MEDICA = [
        'decision_medica_pendiente',
        'certificado_vencido',
        'certificado_pendiente_aprobacion',
        'certificado_rechazado',
        'certificado_faltante',
    ];

    public const METODO_PIN = 'pin';

    public const METODO_QR = 'qr';

    public function __construct(
        private readonly PagoService $pagoService,
        private readonly CertificadoMedicoService $certificadoMedicoService,
    ) {}

    /**
     * Corrige una permanencia existente sin borrar el movimiento ni su auditoría.
     */
    public function corregirPermanencia(
        Asistencia $asistencia,
        string $fechaIngreso,
        string $horaIngreso,
        ?string $fechaSalida,
        ?string $horaSalida,
        User $duena,
        ?string $motivo = null,
        bool $confirmacionExtra = false
    ): Asistencia {
        Gate::forUser($duena)->authorize('gestionar-asistencias');

        return DB::transaction(function () use (
            $asistencia,
            $fechaIngreso,
            $horaIngreso,
            $fechaSalida,
            $horaSalida,
            $duena,
            $motivo,
            $confirmacionExtra
        ) {
            Socio::query()->lockForUpdate()->findOrFail($asistencia->socio_id);
            $actual = Asistencia::query()->lockForUpdate()->findOrFail($asistencia->id);
            ReglasCorreccion::exigirConfirmacionSiCorresponde($actual->fecha, $confirmacionExtra);
            $antiguedad = ReglasCorreccion::antiguedadEnDias($actual->fecha);

            if (($fechaSalida === null) !== ($horaSalida === null)) {
                throw ValidationException::withMessages([
                    'hora_salida' => 'La fecha y la hora de salida deben indicarse juntas.',
                ]);
            }

            $inicio = Carbon::parse($fechaIngreso.' '.$horaIngreso, config('app.timezone'));
            $fin = $fechaSalida !== null
                ? Carbon::parse($fechaSalida.' '.$horaSalida, config('app.timezone'))
                : null;
            if ($fin && $fin->lte($inicio)) {
                throw ValidationException::withMessages([
                    'hora_salida' => 'La salida debe ser posterior al ingreso.',
                ]);
            }
            if (! $fin && ! $actual->cierre_automatico_at && Asistencia::query()
                ->where('socio_id', $actual->socio_id)
                ->abierta()
                ->where('id', '<>', $actual->id)
                ->exists()) {
                throw ValidationException::withMessages([
                    'hora_salida' => 'El socio ya tiene otra permanencia abierta.',
                ]);
            }

            $motivo = ReglasCorreccion::validarMotivo($motivo);

            $antes = [
                'fecha' => $actual->fecha?->toDateString(),
                'hora_ingreso' => $actual->hora_ingreso,
                'fecha_salida' => $actual->fecha_salida?->toDateString(),
                'hora_salida' => $actual->hora_salida,
                'tiempo_permanencia' => $actual->tiempo_permanencia,
                'cierre_automatico_at' => $actual->cierre_automatico_at?->toIso8601String(),
            ];
            $actual->update([
                'fecha' => $inicio->toDateString(),
                'hora_ingreso' => $inicio->format('H:i:s'),
                'fecha_salida' => $fin?->toDateString(),
                'hora_salida' => $fin?->format('H:i:s'),
                'operador_salida_id' => $fin ? $duena->id : null,
                'metodo_salida' => $fin ? 'correccion_admin' : ($actual->cierre_automatico_at ? $actual->metodo_salida : null),
                'cierre_automatico_at' => $fin ? null : $actual->cierre_automatico_at,
            ]);
            $actual->refresh();

            Auditoria::registrar(
                tipoEvento: 'asistencia_fisica',
                accion: 'permanencia_corregida',
                entidad: $actual,
                datosAntes: $antes,
                datosDespues: [
                    'fecha' => $actual->fecha?->toDateString(),
                    'hora_ingreso' => $actual->hora_ingreso,
                    'fecha_salida' => $actual->fecha_salida?->toDateString(),
                    'hora_salida' => $actual->hora_salida,
                    'tiempo_permanencia' => $actual->tiempo_permanencia,
                    'cierre_automatico_at' => $actual->cierre_automatico_at?->toIso8601String(),
                    'motivo' => $motivo,
                    'antiguedad_dias' => $antiguedad,
                    'confirmacion_extra' => $antiguedad > ReglasCorreccion::DIAS_SIN_CONFIRMACION,
                ],
                userId: $duena->id
            );

            return $actual;
        }, 3);
    }

    /**
     * Evalúa el ingreso sin escribir datos. Si hay varias actividades elegibles,
     * obliga a seleccionar el grupo en vez de escoger una implícitamente.
     *
     * @return array<string, mixed>
     */
    public function evaluarAcceso(
        string $identificador,
        string $metodo,
        ?int $grupoId = null,
        ?Carbon $momento = null
    ): array {
        $momento = $this->momentoLocal($momento);
        $socio = $this->resolverCredencial($identificador, $metodo);

        if (! $socio) {
            $revocada = $this->credencialRevocada($identificador, $metodo);
            $legada = $metodo === self::METODO_QR
                && Socio::query()->where('token', $identificador)->exists();

            return $this->denegar(
                $revocada ? 'credencial_revocada' : ($legada ? 'credencial_legada' : 'credencial_invalida'),
                'La credencial no es válida para el acceso actual.'
            );
        }

        return $this->evaluarSocio($socio, $metodo, $grupoId, $momento);
    }

    /**
     * Oculta los detalles médicos en las respuestas operativas y públicas.
     */
    public function ocultarDetalleMedico(array $resultado): array
    {
        if (in_array($resultado['codigo'], self::CODIGOS_DENEGACION_MEDICA, true)) {
            $resultado['codigo'] = 'requisitos_pendientes';
            $resultado['mensaje'] = 'No habilitado. Consultar con la dueña.';
        }

        return $resultado;
    }

    /**
     * Consulta de PIN en Recepción (no registra ingreso). Los rechazos se auditan como
     * acceso denegado; las consultas aprobadas, como «consulta_pin_aprobada». Todos los
     * intentos se registran (solo la huella) para las alertas de credenciales.
     */
    public function consultarPinRecepcion(string $pin, ?int $grupoId, int $operadorId): array
    {
        $resultado = $this->evaluarAcceso($pin, self::METODO_PIN, $grupoId);

        app(MonitorCredencialesService::class)->registrarIntento($pin, self::METODO_PIN, 'recepcion', $resultado);

        if ($resultado['autorizado']) {
            $this->auditarConsulta($resultado, 'pin_recepcion', $operadorId);
        } elseif ($resultado['codigo'] !== 'actividad_ambigua') {
            $this->auditarAcceso($resultado, self::METODO_PIN, $grupoId, $operadorId, $resultado['socio'], 'pin_recepcion');
        }

        return $resultado;
    }

    /**
     * Audita una consulta de credencial que no registra ingreso ni salida
     * (PIN aprobado en Recepción o apertura del QR en el celular).
     */
    public function auditarConsulta(array $resultado, string $canal, ?int $operadorId = null, ?string $identificador = null): void
    {
        if ($identificador !== null) {
            $metodo = $canal === 'qr_movil' ? self::METODO_QR : self::METODO_PIN;
            app(MonitorCredencialesService::class)->registrarIntento(
                $identificador,
                $metodo,
                MonitorCredencialesService::canal($metodo, $canal),
                $resultado
            );
        }

        $socio = ($resultado['socio'] ?? null) instanceof Socio ? $resultado['socio'] : null;
        $actividad = $resultado['actividad'] ?? null;
        $prefijo = $canal === 'qr_movil' ? 'consulta_qr' : 'consulta_pin';

        Auditoria::registrar(
            tipoEvento: 'acceso',
            accion: $prefijo.($resultado['autorizado'] ? '_aprobada' : '_rechazada'),
            entidad: $socio,
            datosDespues: [
                'resultado' => $resultado['codigo'],
                'metodo' => $canal,
                'grupo_id' => is_array($actividad) && isset($actividad['grupo_id']) ? (int) $actividad['grupo_id'] : null,
                'registra_ingreso' => false,
            ],
            userId: $operadorId
        );
    }

    public function puedeCerrarPermanenciaPorCredencial(string $identificador, string $metodo): bool
    {
        if ($identificador === '' || ! in_array($metodo, [self::METODO_PIN, self::METODO_QR], true)) {
            return false;
        }

        $socio = $this->resolverCredencial($identificador, $metodo);
        if (! $socio) {
            $columna = $metodo === self::METODO_PIN ? 'pin_revocado_hash' : 'qr_token_revocado_hash';
            $hash = hash_hmac('sha256', $identificador, (string) config('app.key'));
            $socio = Socio::query()->where($columna, $hash)->first();
        }

        return $socio !== null
            && $socio->asistencias()->abierta()->exists();
    }

    public static function mensajeOperativo(string $codigo): string
    {
        return match ($codigo) {
            'cuota_vencida' => 'Cuota vencida. Regularizar en recepción.',
            'sin_cobertura' => 'Falta cobertura vigente para esta actividad. Consultar en recepción.',
            'inscripcion_inexistente', 'inscripcion_pendiente' => 'No hay una inscripción confirmada para esta actividad. Consultar en recepción.',
            'fuera_de_horario' => 'Ingreso fuera del día u horario autorizado para esta actividad.',
            'llegada_anticipada' => 'El ingreso todavía no está habilitado para este turno.',
            'tardanza' => 'Acceso denegado por tardanza. Consultá en Recepción por tu próximo turno',
            'clase_finalizada' => 'La clase ya finalizó. Consultá en Recepción por tu próximo turno.',
            'grupo_inactivo' => 'La actividad no está habilitada. Consultar en recepción.',
            'decision_medica_pendiente', 'certificado_vencido', 'certificado_pendiente_aprobacion',
            'certificado_rechazado', 'certificado_faltante', 'requisitos_pendientes' => 'No habilitado. Consultar con la dueña.',
            'ingreso_duplicado' => 'Ya existe un ingreso abierto para este socio.',
            'credencial_invalida', 'credencial_revocada', 'credencial_legada' => 'La credencial no es válida para el acceso actual.',
            default => 'Acceso denegado. Consultar en recepción.',
        };
    }

    /**
     * Registra únicamente ingresos autorizados. Bloquea al socio durante la
     * evaluación y escritura para serializar solicitudes concurrentes.
     *
     * @return array<string, mixed>
     */
    public function registrarIngreso(
        string $identificador,
        string $metodo,
        ?int $grupoId = null,
        ?int $operadorId = null,
        ?Carbon $momento = null,
        ?string $origen = null,
        ?string $dispositivo = null
    ): array {
        $resultado = $this->procesarIngreso($identificador, $metodo, $grupoId, $operadorId, $momento, $origen, $dispositivo);
        app(MonitorCredencialesService::class)->registrarIntento(
            $identificador,
            $metodo,
            MonitorCredencialesService::canal($metodo, $origen),
            $resultado
        );

        return $resultado;
    }

    private function procesarIngreso(
        string $identificador,
        string $metodo,
        ?int $grupoId,
        ?int $operadorId,
        ?Carbon $momento,
        ?string $origen,
        ?string $dispositivo
    ): array {
        $momento = $this->momentoLocal($momento);
        $socioInicial = $this->resolverCredencial($identificador, $metodo);

        if (! $socioInicial) {
            return DB::transaction(function () use ($identificador, $metodo, $grupoId, $momento, $operadorId, $origen) {
                $resultado = $this->evaluarAcceso($identificador, $metodo, $grupoId, $momento);
                $this->auditarAcceso($resultado, $metodo, $grupoId, $operadorId, null, $origen);

                return $resultado;
            }, 3);
        }

        return DB::transaction(function () use (

            $identificador,
            $metodo,
            $grupoId,
            $operadorId,
            $momento,
            $origen,
            $dispositivo,
            $socioInicial
        ) {
            $socio = Socio::query()->lockForUpdate()->find($socioInicial->id);
            // El PIN se compara por su huella HMAC (no hace falta descifrarlo); el QR, por su token.
            $credencialActual = $metodo === self::METODO_PIN ? $socio?->pin_hash : $socio?->qr_token;
            $credencialIngresada = $metodo === self::METODO_PIN ? Socio::huellaCredencial($identificador) : $identificador;
            if (! $socio || ! hash_equals((string) $credencialActual, $credencialIngresada)) {
                $resultado = $this->denegar('credencial_invalida', 'La credencial no es válida para el acceso actual.');
                $this->auditarAcceso($resultado, $metodo, $grupoId, $operadorId, null, $origen);

                return $resultado;
            }

            $resultado = $this->evaluarSocio($socio, $metodo, $grupoId, $momento);
            if (! $resultado['autorizado']) {
                $this->auditarAcceso($resultado, $metodo, $grupoId, $operadorId, $socio, $origen);

                return $resultado;
            }

            $asistenciaAbierta = Asistencia::query()
                ->where('socio_id', $socio->id)
                ->abierta()
                ->lockForUpdate()
                ->first();

            if ($asistenciaAbierta) {
                $resultado = $this->denegar(
                    'ingreso_duplicado',
                    'Ya existe un ingreso abierto para este socio.',
                    $socio,
                    $resultado['actividad']
                );
                $this->auditarAcceso($resultado, $metodo, $grupoId, $operadorId, $socio, $origen);

                return $resultado;
            }

            $asistencia = Asistencia::create([
                'socio_id' => $socio->id,
                'fecha' => $momento->toDateString(),
                'hora_ingreso' => $momento->format('H:i:s'),
                'metodo_acceso' => $this->metodoAsistencia($metodo, $origen),
                'dispositivo_origen' => $dispositivo,
                'operador_ingreso_id' => $operadorId,
            ]);

            // La asistencia a la clase confirmada se guarda en la misma transacción que la entrada.
            $resultado['asistencia_clase'] = app(AsistenciaClaseService::class)->registrarDesdeIngreso(
                $asistencia,
                Grupo::with('horarios')->findOrFail((int) $resultado['actividad']['grupo_id']),
                $resultado['horario'],
                $momento,
                $operadorId,
                $this->metodoAsistencia($metodo, $origen)
            );
            $resultado['asistencia'] = $asistencia;
            $resultado['mensaje'] = 'Acceso autorizado.';
            $this->auditarAcceso($resultado, $metodo, $grupoId, $operadorId, $socio, $origen);

            return $resultado;
        }, 3);
    }

    /**
     * Registra una salida explícita. No vuelve a evaluar pagos, certificados,
     * inscripción ni horario: una salida abierta no debe quedar bloqueada.
     *
     * @return array<string, mixed>
     */
    public function registrarSalida(
        Socio $socio,
        ?int $operadorId = null,
        ?Carbon $momento = null,
        string $metodoSalida = 'manual_operador',
        bool $conCredencialRevocada = false
    ): array {
        $momento = $this->momentoLocal($momento);

        return DB::transaction(function () use ($socio, $operadorId, $momento, $metodoSalida, $conCredencialRevocada) {
            $socioBloqueado = Socio::query()->lockForUpdate()->find($socio->id);
            if (! $socioBloqueado) {
                $resultado = $this->denegar('socio_inexistente', 'No se encontró el socio.');
                $this->auditarAcceso($resultado, 'salida', null, $operadorId, null, $metodoSalida);

                return $resultado;
            }

            $asistencia = Asistencia::query()
                ->where('socio_id', $socioBloqueado->id)
                ->abierta()
                ->lockForUpdate()
                ->first();

            if (! $asistencia) {
                $resultado = $this->denegar('sin_ingreso_abierto', 'No hay un ingreso abierto para registrar la salida.', $socioBloqueado);
                $this->auditarAcceso($resultado, 'salida', null, $operadorId, $socioBloqueado, $metodoSalida);

                return $resultado;
            }

            $fechaIngreso = Carbon::parse(
                $asistencia->fecha->toDateString().' '.$asistencia->hora_ingreso,
                config('app.timezone')
            );
            if ($momento->lte($fechaIngreso)) {
                $resultado = $this->denegar(
                    'salida_anterior_al_ingreso',
                    'La hora de salida debe ser posterior al ingreso.',
                    $socioBloqueado
                );
                $this->auditarAcceso($resultado, 'salida', null, $operadorId, $socioBloqueado, $metodoSalida);

                return $resultado;
            }
            if ($asistencia->requiereRevision($momento)) {
                $resultado = $this->denegar(
                    'permanencia_requiere_revision',
                    'El ingreso lleva más de 24 horas abierto. Requiere revisión mediante una corrección de asistencia; no se registró la salida.',
                    $socioBloqueado
                );
                $this->auditarAcceso($resultado, 'salida', null, $operadorId, $socioBloqueado, $metodoSalida);

                return $resultado;
            }

            $asistencia->update([
                'fecha_salida' => $momento->toDateString(),
                'hora_salida' => $momento->format('H:i:s'),
                'metodo_salida' => $metodoSalida,
                'operador_salida_id' => $operadorId,
            ]);
            $asistencia->refresh();

            $resultado = [
                'autorizado' => true,
                'codigo' => 'salida_registrada',
                'mensaje' => 'Salida registrada.',
                'socio' => $socioBloqueado,
                'actividad' => null,
                'dia' => $this->diaSemana($momento),
                'horario' => null,
                'asistencia' => $asistencia,
                'minutos_permanencia' => $asistencia->tiempo_permanencia,
            ];
            // La salida no suma otra asistencia: solo informa la clase a la que se vinculó el ingreso.
            $grupoDeLaClase = $asistencia->asistenciasClases()->value('asistencias_clases.grupo_id');
            $this->auditarAcceso(
                $resultado,
                'salida',
                $grupoDeLaClase !== null ? (int) $grupoDeLaClase : null,
                $operadorId,
                $socioBloqueado,
                $metodoSalida,
                $conCredencialRevocada ? 'salida_con_credencial_revocada' : null
            );

            return $resultado;
        }, 3);
    }

    /**
     * Cierra una permanencia con una credencial activa o un fingerprint revocado.
     * La validación económica, médica y horaria no se aplica a una salida.
     */
    public function registrarSalidaPorCredencial(
        string $identificador,
        string $metodo,
        ?int $operadorId = null,
        ?Carbon $momento = null,
        ?string $metodoSalida = null
    ): array {
        $socio = $this->resolverCredencial($identificador, $metodo);
        $revocada = false;

        if (! $socio && in_array($metodo, [self::METODO_PIN, self::METODO_QR], true)) {
            $columna = $metodo === self::METODO_PIN ? 'pin_revocado_hash' : 'qr_token_revocado_hash';
            $hash = hash_hmac('sha256', $identificador, (string) config('app.key'));
            $socio = Socio::query()->where($columna, $hash)->first();
            $revocada = $socio !== null;
        }

        $canal = MonitorCredencialesService::canal($metodo, $metodoSalida);

        if (! $socio) {
            $resultado = $this->evaluarAcceso($identificador, $metodo, null, $momento);
            $resultado['autorizado'] = false;
            $resultado['codigo'] = 'credencial_invalida';
            $resultado['mensaje'] = 'No se encontró un ingreso para registrar la salida.';
            $this->auditarAcceso(
                $resultado,
                'salida',
                null,
                $operadorId,
                null,
                $metodoSalida ?? ($metodo === self::METODO_QR ? 'qr_movil' : 'pin_recepcion')
            );
            app(MonitorCredencialesService::class)->registrarIntento($identificador, $metodo, $canal, $resultado);

            return $resultado;
        }

        $resultado = $this->registrarSalida(
            $socio,
            $operadorId,
            $momento,
            $metodoSalida ?? ($metodo === self::METODO_QR ? 'qr_movil' : 'pin_recepcion'),
            $revocada
        );
        app(MonitorCredencialesService::class)->registrarIntento($identificador, $metodo, $canal, $resultado);

        return $resultado;
    }

    private function evaluarSocio(Socio $socio, string $metodo, ?int $grupoId, Carbon $momento): array
    {
        if (! $this->credencialActivaPerteneceAlSocio($socio, $metodo)) {
            return $this->denegar('credencial_revocada', 'La credencial no es válida para el acceso actual.');
        }

        if ($socio->estado !== 'activo') {
            return $this->denegar('socio_inactivo', 'El acceso no está habilitado para este socio.', $socio);
        }

        $inscripciones = $socio->inscripciones()->with(['grupo.disciplina', 'grupo.horarios'])->get();
        $aprobadas = $inscripciones->where('estado', Inscripcion::ESTADO_APROBADA);
        $pendientes = $inscripciones->where('estado', Inscripcion::ESTADO_PENDIENTE);

        if ($grupoId !== null) {
            $inscripcion = $aprobadas->firstWhere('grupo_id', $grupoId);
            if (! $inscripcion) {
                if ($pendientes->firstWhere('grupo_id', $grupoId)) {
                    return $this->denegar('inscripcion_pendiente', 'La inscripción a esta actividad todavía está pendiente de aprobación.', $socio);
                }

                $actividadSocio = $aprobadas
                    ->filter(fn (Inscripcion $item) => $this->grupoHabilitado($item->grupo))
                    ->first();

                return $this->denegar(
                    'inscripcion_inexistente',
                    'No hay una inscripción aprobada para esta actividad.',
                    $socio,
                    $actividadSocio ? $this->actividad($actividadSocio->grupo) : null,
                    $actividadSocio ? $this->proximoHorario($actividadSocio->grupo, $momento) : null
                );
            }

            return $this->evaluarInscripcion($socio, $inscripcion, $metodo, $momento);
        }

        if ($aprobadas->isEmpty()) {
            if ($pendientes->isNotEmpty()) {
                return $this->denegar('inscripcion_pendiente', 'La inscripción todavía está pendiente de aprobación.', $socio);
            }

            return $this->denegar('inscripcion_inexistente', 'No hay una inscripción aprobada para el socio.', $socio);
        }

        $horariosActuales = $aprobadas->filter(
            fn (Inscripcion $inscripcion) => $this->horarioActual($inscripcion->grupo, $momento) !== null
        );

        if ($horariosActuales->isEmpty()) {
            $gruposActivos = $aprobadas->filter(fn (Inscripcion $inscripcion) => $this->grupoHabilitado($inscripcion->grupo));
            if ($gruposActivos->isEmpty()) {
                return $this->denegar(
                    'grupo_inactivo',
                    'La actividad seleccionada no está habilitada.',
                    $socio,
                    $this->actividad($aprobadas->first()->grupo)
                );
            }

            $pendienteEnHorario = $pendientes->first(
                fn (Inscripcion $inscripcion) => $this->horarioActual($inscripcion->grupo, $momento) !== null
            );
            if ($pendienteEnHorario) {
                return $this->denegar('inscripcion_pendiente', 'La inscripción todavía está pendiente de aprobación.', $socio);
            }

            return $gruposActivos
                ->map(fn (Inscripcion $inscripcion) => $this->evaluarInscripcion($socio, $inscripcion, $metodo, $momento))
                ->sortBy(fn (array $resultado) => match ($resultado['codigo']) {
                    'tardanza' => 0,
                    'llegada_anticipada' => 1,
                    'clase_finalizada' => 2,
                    default => 3,
                })
                ->first();
        }

        $gruposHabilitados = $horariosActuales->filter(
            fn (Inscripcion $inscripcion) => $this->grupoHabilitado($inscripcion->grupo)
        );

        if ($gruposHabilitados->isEmpty()) {
            return $this->denegar(
                'grupo_inactivo',
                'La actividad seleccionada no está habilitada.',
                $socio,
                $this->actividad($horariosActuales->first()->grupo)
            );
        }

        if ($gruposHabilitados->count() > 1) {
            return $this->denegar(
                'actividad_ambigua',
                'Hay más de una actividad con ingreso disponible. Seleccioná el grupo.',
                $socio,
                ['opciones' => $gruposHabilitados->map(fn (Inscripcion $i) => $this->actividad($i->grupo))->values()->all()]
            );
        }

        return $this->evaluarInscripcion(
            $socio,
            $gruposHabilitados->first(),
            $metodo,
            $momento
        );
    }

    private function evaluarInscripcion(Socio $socio, Inscripcion $inscripcion, string $metodo, Carbon $momento): array
    {
        $grupo = $inscripcion->grupo;
        $actividad = $this->actividad($grupo);

        if (! $this->grupoHabilitado($grupo)) {
            return $this->denegar('grupo_inactivo', 'La actividad seleccionada no está habilitada.', $socio, $actividad);
        }

        $horario = $this->horarioActual($grupo, $momento);
        if (! $horario) {
            $turnos = $this->turnosDelDia($grupo, $momento);
            $hora = $momento->format('H:i:s');
            $enCurso = $turnos->first(fn (GrupoHorario $turno) => $turno->hora_inicio <= $hora && $turno->hora_fin > $hora);
            $siguiente = $turnos->first(fn (GrupoHorario $turno) => $turno->hora_inicio > $hora);
            $finalizadoAhora = $turnos->contains(
                fn (GrupoHorario $turno) => $momento->eq($momento->copy()->setTimeFromTimeString($turno->hora_fin))
            );
            $codigo = match (true) {
                $enCurso !== null => 'tardanza',
                $finalizadoAhora => 'clase_finalizada',
                $siguiente !== null => 'llegada_anticipada',
                $turnos->isNotEmpty() => 'clase_finalizada',
                default => 'fuera_de_horario',
            };
            $mensaje = $codigo === 'llegada_anticipada'
                ? 'Llegaste antes de la ventana de ingreso. Podés ingresar desde las '.$this->inicioVentana($siguiente, $momento)->format('H:i').'.'
                : self::mensajeOperativo($codigo);

            return $this->denegar($codigo, $mensaje, $socio, $actividad, $this->proximoHorario($grupo, $momento));
        }

        $cobertura = $this->pagoService->consultarCoberturaInscripcion($inscripcion, $momento->toDateString());
        if (! $cobertura['vigente']) {
            $codigo = $cobertura['estado'] === PagoDetalle::COBERTURA_VENCIDA
                ? 'cuota_vencida'
                : 'sin_cobertura';
            $mensaje = self::mensajeOperativo($codigo);

            return $this->denegar($codigo, $mensaje, $socio, $actividad, $horario);
        }

        $evaluacionMedica = $this->certificadoMedicoService->evaluarRequisitoMedico($socio, $momento->toDateString());
        if ($evaluacionMedica['decision'] === CertificadoMedicoService::ESTADO_PENDIENTE) {
            return $this->denegar('decision_medica_pendiente', 'El acceso requiere que la decisión médica esté resuelta.', $socio, $actividad, $horario);
        }

        if (! $evaluacionMedica['cumple']) {
            [$codigo, $mensaje] = match ($evaluacionMedica['caso']) {
                'E' => ['certificado_vencido', 'El certificado médico obligatorio está vencido.'],
                'F' => ['certificado_pendiente_aprobacion', 'El certificado médico presentado está pendiente de aprobación de la dueña.'],
                'G' => ['certificado_rechazado', 'El certificado médico presentado no fue aprobado.'],
                'H' => ['certificado_faltante', 'El certificado médico todavía no está vigente.'],
                default => ['certificado_faltante', 'Se requiere un certificado médico vigente para esta actividad.'],
            };

            return $this->denegar($codigo, $mensaje, $socio, $actividad, $horario);
        }

        $resultado = [
            'autorizado' => true,
            'codigo' => 'acceso_autorizado',
            'mensaje' => 'Acceso autorizado.',
            'socio' => $socio,
            'actividad' => $actividad,
            'dia' => $this->diaSemana($momento),
            'horario' => $horario,
            'asistencia' => null,
        ];

        $asistenciaAbierta = Asistencia::query()
            ->where('socio_id', $socio->id)
            ->abierta()
            ->exists();
        if ($asistenciaAbierta) {
            return $this->denegar('ingreso_duplicado', 'Ya existe un ingreso abierto para este socio.', $socio, $actividad, $horario);
        }

        return $resultado;
    }

    private function resolverCredencial(string $identificador, string $metodo): ?Socio
    {
        if ($identificador === '' || ! in_array($metodo, [self::METODO_PIN, self::METODO_QR], true)) {
            return null;
        }

        $consulta = $metodo === self::METODO_PIN
            ? Socio::query()->where('pin_hash', Socio::huellaCredencial($identificador))
            : Socio::query()->where('qr_token', $identificador);

        return $consulta->where('estado_credencial', 'activo')->first();
    }

    private function credencialActivaPerteneceAlSocio(Socio $socio, string $metodo): bool
    {
        return $socio->estado_credencial === 'activo'
            && ($metodo === self::METODO_PIN
                ? $socio->pin !== null
                : ($metodo === self::METODO_QR && $socio->qr_token !== null));
    }

    private function credencialRevocada(string $identificador, string $metodo): bool
    {
        if (! in_array($metodo, [self::METODO_PIN, self::METODO_QR], true) || $identificador === '') {
            return false;
        }

        $columna = $metodo === self::METODO_PIN ? 'pin_revocado_hash' : 'qr_token_revocado_hash';
        $hash = hash_hmac('sha256', $identificador, (string) config('app.key'));

        return Socio::query()->where($columna, $hash)->exists();
    }

    private function grupoHabilitado(?Grupo $grupo): bool
    {
        return $grupo?->estaHabilitado() ?? false;
    }

    private function horarioActual(?Grupo $grupo, Carbon $momento): ?array
    {
        if (! $grupo) {
            return null;
        }

        $hora = $momento->format('H:i:s');
        $horario = $this->turnosDelDia($grupo, $momento)->first(function (GrupoHorario $horario) use ($momento, $hora) {
            $finVentana = $momento->copy()->setTimeFromTimeString($horario->hora_inicio)
                ->addMinutes(self::LIMITE_TARDANZA_INGRESO_MINUTOS);

            return $horario->hora_fin > $hora
                && $momento->gte($this->inicioVentana($horario, $momento))
                && $momento->lte($finVentana);
        });

        if (! $horario) {
            return null;
        }

        return [
            'dia' => $this->diaSemana($momento),
            'hora_inicio' => substr($horario->hora_inicio, 0, 5),
            'hora_fin' => substr($horario->hora_fin, 0, 5),
        ];
    }

    private function turnosDelDia(Grupo $grupo, Carbon $momento): \Illuminate\Support\Collection
    {
        $dia = $this->diaSemana($momento);

        return $grupo->horarios
            ->filter(fn (GrupoHorario $horario) => $this->normalizarDia($horario->dia_semana) === $dia)
            ->sortBy('hora_inicio');
    }

    private function inicioVentana(GrupoHorario $horario, Carbon $momento): Carbon
    {
        return $momento->copy()->setTimeFromTimeString($horario->hora_inicio)
            ->subMinutes(self::ANTICIPACION_INGRESO_MINUTOS);
    }

    private function proximoHorario(?Grupo $grupo, Carbon $momento): ?array
    {
        if (! $grupo) {
            return null;
        }

        $dias = [
            'lunes' => 1,
            'martes' => 2,
            'miercoles' => 3,
            'jueves' => 4,
            'viernes' => 5,
            'sabado' => 6,
            'domingo' => 7,
        ];
        $hoy = (int) $momento->format('N');
        $hora = $momento->format('H:i:s');

        $horario = $grupo->horarios
            ->map(function (GrupoHorario $horario) use ($dias, $hoy, $hora) {
                $dia = $this->normalizarDia($horario->dia_semana);
                $numeroDia = $dias[$dia] ?? null;
                if ($numeroDia === null) {
                    return null;
                }

                $diasHasta = ($numeroDia - $hoy + 7) % 7;
                if ($diasHasta === 0 && $horario->hora_fin <= $hora) {
                    $diasHasta = 7;
                }

                return [
                    'dias_hasta' => $diasHasta,
                    'dia' => $dia,
                    'hora_inicio' => $horario->hora_inicio,
                    'hora_fin' => $horario->hora_fin,
                ];
            })
            ->filter()
            ->sortBy([['dias_hasta', 'asc'], ['hora_inicio', 'asc']])
            ->first();

        return $horario ? [
            'dia' => $horario['dia'],
            'hora_inicio' => substr($horario['hora_inicio'], 0, 5),
            'hora_fin' => substr($horario['hora_fin'], 0, 5),
        ] : null;
    }

    private function actividad(?Grupo $grupo): ?array
    {
        if (! $grupo) {
            return null;
        }

        return [
            'grupo_id' => $grupo->id,
            'grupo' => $grupo->nombre,
            'disciplina_id' => $grupo->disciplina?->id,
            'disciplina' => $grupo->disciplina?->nombre,
        ];
    }

    private function diaSemana(Carbon $momento): string
    {
        return [
            1 => 'lunes',
            2 => 'martes',
            3 => 'miercoles',
            4 => 'jueves',
            5 => 'viernes',
            6 => 'sabado',
            7 => 'domingo',
        ][(int) $momento->format('N')];
    }

    private function normalizarDia(string $dia): string
    {
        return strtr(mb_strtolower(trim($dia)), [
            'á' => 'a',
            'é' => 'e',
            'í' => 'i',
            'ó' => 'o',
            'ú' => 'u',
        ]);
    }

    private function momentoLocal(?Carbon $momento): Carbon
    {
        return $momento
            ? $momento->copy()->setTimezone(config('app.timezone'))
            : Carbon::now(config('app.timezone'));
    }

    private function metodoAsistencia(string $metodo, ?string $origen = null): string
    {
        return $origen ?? ($metodo === self::METODO_QR ? 'qr_movil' : 'pin_terminal');
    }

    private function denegar(
        string $codigo,
        string $mensaje,
        ?Socio $socio = null,
        ?array $actividad = null,
        ?array $horario = null
    ): array {
        return [
            'autorizado' => false,
            'codigo' => $codigo,
            'mensaje' => $mensaje,
            'socio' => $socio,
            'actividad' => $actividad,
            'dia' => null,
            'horario' => $horario,
            'asistencia' => null,
        ];
    }

    private function auditarAcceso(
        array $resultado,
        string $metodo,
        ?int $grupoId,
        ?int $operadorId,
        ?Socio $socio,
        ?string $origen = null,
        ?string $accion = null
    ): void {
        $actividad = $resultado['actividad'] ?? null;
        $grupoId ??= is_array($actividad) && isset($actividad['grupo_id'])
            ? (int) $actividad['grupo_id']
            : null;

        Auditoria::registrar(
            tipoEvento: 'acceso',
            accion: $accion ?? ($resultado['autorizado'] ? 'acceso_autorizado' : 'acceso_denegado'),
            entidad: $socio,
            datosAntes: null,
            datosDespues: [
                'resultado' => $resultado['codigo'],
                'metodo' => $metodo,
                'origen' => $origen,
                'grupo_id' => $grupoId,
                'disciplina_id' => is_array($actividad) && isset($actividad['disciplina_id'])
                    ? (int) $actividad['disciplina_id']
                    : null,
                'asistencia_id' => $resultado['asistencia']?->id,
                'asistencia_clase_id' => ($resultado['asistencia_clase'] ?? null)?->id,
                'operador_id' => $operadorId,
            ],
            userId: $operadorId
        );

    }
}
