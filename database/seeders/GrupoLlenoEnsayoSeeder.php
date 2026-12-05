<?php

namespace Database\Seeders;

use App\Models\Asistencia;
use App\Models\AsistenciaClase;
use App\Models\Auditoria;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Socio;
use App\Models\User;
use App\Services\CertificadoMedicoService;
use App\Services\CierrePermanenciasService;
use App\Services\ControlAccesoService;
use App\Services\CredencialService;
use App\Services\InscripcionService;
use App\Services\PagoService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Carga explícita del único grupo de ensayo: 15 socios ficticios que completan
 * el cupo de Kapap Krav Maga (martes 08:00–09:00) y el historial del día anterior
 * a la defensa (15 presentes, 12 salidas y 3 cierres automáticos), generado con los
 * servicios reales y un reloj de prueba.
 */
class GrupoLlenoEnsayoSeeder extends Seeder
{
    public const MARCA = 'ensayo_grupo_lleno_cargado';

    /** Marca de la segunda etapa: los 15 presentes del día anterior a la defensa. */
    public const MARCA_HISTORIAL = 'ensayo_historial_completo_cargado';

    public const DISCIPLINA = 'Kapap Krav Maga';

    public const GRUPO = 'DEMO FENIX - Grupo A';

    public const DIA = 'martes';

    public const INICIO = '08:00:00';

    public const FIN = '09:00:00';

    public const APELLIDO = 'Grupo Lleno';

    /** Nombre => sexo. Los tres primeros cierran por sistema; el cuarto marca su salida. */
    public const SOCIOS = [
        'Sofía' => 'F', 'Mateo' => 'M', 'Valentina' => 'F', 'Benjamín' => 'M', 'Camila' => 'F',
        'Joaquín' => 'M', 'Lucía' => 'F', 'Tomás' => 'M', 'Martina' => 'F', 'Bautista' => 'M',
        'Emma' => 'F', 'Thiago' => 'M', 'Julieta' => 'F', 'Lautaro' => 'M', 'Catalina' => 'F',
    ];

    public const CIERRE_AUTOMATICO = ['Sofía', 'Mateo', 'Valentina'];

    public const SALIDA_REAL = 'Benjamín';

    /**
     * Ingreso confirmado de cada socio el día anterior a la defensa (todos dentro de la
     * ventana de 07:55 a 08:30) y medio usado. Los tres de CIERRE_AUTOMATICO no marcan salida.
     *
     * @var array<string, array{0: string, 1: string, 2: ?string}> nombre => [ingreso, método, salida]
     */
    public const HISTORIAL = [
        'Sofía' => ['07:55:00', 'pin', null],
        'Camila' => ['07:55:30', 'qr', '09:02:00'],
        'Mateo' => ['07:56:00', 'pin', null],
        'Julieta' => ['07:56:15', 'qr', '09:04:00'],
        'Joaquín' => ['07:56:30', 'pin', '09:03:00'],
        'Valentina' => ['07:57:00', 'pin', null],
        'Lautaro' => ['07:57:15', 'pin', '09:05:00'],
        'Lucía' => ['07:57:30', 'qr', '09:06:00'],
        'Benjamín' => ['07:58:00', 'pin', '09:12:00'],
        'Catalina' => ['07:58:15', 'qr', '09:07:00'],
        'Tomás' => ['07:58:30', 'pin', '09:08:00'],
        'Martina' => ['07:59:00', 'qr', '09:09:00'],
        'Bautista' => ['07:59:20', 'pin', '09:10:00'],
        'Emma' => ['07:59:40', 'qr', '09:11:00'],
        'Thiago' => ['08:00:00', 'pin', '09:01:00'],
    ];

    public function run(): void
    {
        self::confirmarBase();
        $zona = config('app.timezone');
        $defensa = Carbon::parse((string) config('gymcontrol-demo.fecha_defensa'), $zona)->startOfDay();
        $historia = $defensa->copy()->subDay();
        $hoy = Carbon::now($zona)->startOfDay();
        $alta = ($hoy->lt($historia) ? $hoy : $historia)->copy()->subDays(7)->setTime(10, 0);

        try {
            $resultado = DB::transaction(function () use ($defensa, $historia, $alta): ?string {
                $duena = self::bloquearCarga();
                if (self::cargada()) {
                    if (self::historialCompleto()) {
                        $this->command?->info('El grupo de ensayo ya está cargado. Se conservaron los avances.');

                        return null;
                    }

                    // Carga anterior con cuatro presentes: se agregan solo los que faltan.
                    $grupo = $this->grupoDeEnsayo();
                    $agregadas = $this->registrarHistorial($this->sociosDeEnsayo(), $grupo, $historia);
                    $this->verificarHistorial($grupo, $historia);
                    Carbon::setTestNow(null);
                    $this->marcarHistorialCompleto($grupo, $historia, $agregadas, $duena);

                    return 'completado';
                }
                if (Socio::query()->exists()) {
                    throw new RuntimeException('La carga de ensayo requiere una base sin socios. No se modificó nada.');
                }
                $recepcion = User::where('email', 'recep@gymcontrol.com')->firstOrFail();
                if (! $recepcion->esRecepcionista() || ! $recepcion->activo) {
                    throw new RuntimeException('Falta la cuenta activa de Recepción recep@gymcontrol.com.');
                }

                $grupo = $this->grupo($historia);
                Carbon::setTestNow($alta);
                $socios = [];
                $numero = 0;
                foreach (self::SOCIOS as $nombre => $sexo) {
                    $socios[$nombre] = $this->altaCompleta(++$numero, $nombre, $sexo, $grupo, $duena, $recepcion);
                }
                if ($grupo->fresh()->vacantesDisponibles() !== 0 || $grupo->listasEspera()->exists()) {
                    throw new RuntimeException('El grupo de ensayo debe quedar en 15/15 y sin lista de espera.');
                }

                $permanencias = $this->registrarHistorial($socios, $grupo, $historia);
                Carbon::setTestNow($defensa->copy());
                $cerradas = app(CierrePermanenciasService::class)->cerrarPendientes();
                if ($cerradas !== count(self::CIERRE_AUTOMATICO)) {
                    throw new RuntimeException("El cierre de las 00:00 cerró $cerradas permanencias en lugar de ".count(self::CIERRE_AUTOMATICO).'.');
                }
                $this->verificarHistorial($grupo, $historia);

                Carbon::setTestNow(null);
                Auditoria::registrar('sistema', self::MARCA, datosDespues: [
                    'grupo_id' => $grupo->id,
                    'fecha_historial' => $historia->toDateString(),
                    'socio_ids' => array_map(fn (Socio $socio) => $socio->id, array_values($socios)),
                    'permanencias' => $permanencias,
                ], userId: $duena->id);
                $this->marcarHistorialCompleto($grupo, $historia, $permanencias, $duena);

                return 'cargado';
            });
        } finally {
            Carbon::setTestNow(null);
        }

        if ($resultado === null) {
            return;
        }
        $this->command?->info(sprintf(
            '%s: %s · %s, %s %s–%s, 15/15. Historial del %s: 15 presentes, 12 salidas y 3 cierres automáticos.',
            $resultado === 'cargado' ? 'Grupo de ensayo' : 'Historial completado',
            self::DISCIPLINA,
            self::GRUPO,
            self::DIA,
            substr(self::INICIO, 0, 5),
            substr(self::FIN, 0, 5),
            $historia->format('d/m/Y')
        ));
    }

    public static function historialCompleto(): bool
    {
        return Auditoria::where('tipo_evento', 'sistema')->where('accion', self::MARCA_HISTORIAL)->exists();
    }

    public static function confirmarBase(): void
    {
        $driver = DB::getDriverName();
        if ($driver === 'sqlite' && app()->environment('testing')) {
            return;
        }
        $consulta = match ($driver) {
            'mysql', 'mariadb' => 'select database() as nombre',
            'pgsql' => 'select current_database() as nombre',
            default => throw new RuntimeException('La carga requiere MariaDB, MySQL o PostgreSQL.'),
        };
        $actual = DB::selectOne($consulta)->nombre;
        $baseAislada = preg_match('/^gymcontrol_(?:demo|qa)(?:_[a-z0-9]+)*$/D', $actual) === 1;
        $baseLocalConfirmada = $actual === 'gymcontrol'
            && app()->runningInConsole()
            && app()->environment('local')
            && config('gymcontrol-demo.allow_current_database') === true;
        if (config('gymcontrol-demo.database') !== $actual || (! $baseAislada && ! $baseLocalConfirmada)) {
            throw new RuntimeException('La base seleccionada no está autorizada para la carga de ensayo.');
        }
    }

    public static function cargada(): bool
    {
        return Auditoria::where('tipo_evento', 'sistema')->where('accion', self::MARCA)->exists();
    }

    public static function bloquearCarga(): User
    {
        $duena = User::where('email', 'admin@gymcontrol.com')->lockForUpdate()->firstOrFail();
        if (! $duena->esDuena() || ! $duena->activo) {
            throw new RuntimeException('Falta la cuenta activa de Administración admin@gymcontrol.com.');
        }

        return $duena;
    }

    private function grupo(Carbon $historia): Grupo
    {
        $grupo = Grupo::with(['disciplina', 'horarios'])
            ->where('nombre', self::GRUPO)
            ->whereHas('disciplina', fn ($q) => $q->where('nombre', self::DISCIPLINA)->where('estado', 'activo'))
            ->lockForUpdate()
            ->first();
        if (! $grupo || ! $grupo->estaHabilitado() || $grupo->cupo_maximo !== 15 || $grupo->disciplina->precio <= 0) {
            throw new RuntimeException('Falta el grupo activo '.self::DISCIPLINA.' · '.self::GRUPO.' con cupo 15. Ejecutá antes la carga inicial.');
        }
        $tieneClase = $grupo->horarios->contains(fn ($h) => $h->dia_semana === self::DIA
            && $h->hora_inicio === self::INICIO && $h->hora_fin === self::FIN);
        if (! $tieneClase || (int) $historia->dayOfWeekIso !== 2) {
            throw new RuntimeException('El día anterior a la defensa debe ser martes, con la clase de '.substr(self::INICIO, 0, 5).'.');
        }
        if ($grupo->inscripciones()->where('estado', Inscripcion::ESTADO_APROBADA)->exists() || $grupo->listasEspera()->exists()) {
            throw new RuntimeException('El grupo de ensayo ya tiene inscriptos o lista de espera.');
        }

        return $grupo;
    }

    private function altaCompleta(int $numero, string $nombre, string $sexo, Grupo $grupo, User $duena, User $recepcion): Socio
    {
        $dni = sprintf('970800%02d', $numero);
        $socio = Socio::create([
            'nombre' => $nombre,
            'apellido' => self::APELLIDO,
            'dni' => $dni,
            'sexo' => $sexo,
            'correo' => Str::slug($nombre, '').'.grupolleno@example.test',
            'celular' => '370400'.substr($dni, -4),
            'token' => Str::random(40),
            'estado_credencial' => CredencialService::ESTADO_SIN_EMITIR,
            'decision_medica' => CertificadoMedicoService::ESTADO_PENDIENTE,
            'fecha_alta' => Carbon::now()->toDateString(),
            'estado' => 'activo',
        ]);
        Auditoria::registrar('administrativo', 'alta_socio', $socio, datosDespues: [
            'id' => $socio->id, 'nombre' => $socio->nombre, 'apellido' => $socio->apellido, 'dni' => $socio->dni, 'estado' => $socio->estado,
        ], userId: $recepcion->id);

        $resultado = app(InscripcionService::class)->solicitarInscripcion($socio, $grupo, $recepcion);
        $inscripcion = $resultado['modelo'] ?? null;
        if (! $inscripcion instanceof Inscripcion || ! $inscripcion->estaAprobada()) {
            throw new RuntimeException("No se confirmó la inscripción de $nombre.");
        }

        $inicio = Carbon::now()->startOfDay();
        app(PagoService::class)->registrarPago(
            socio: $socio,
            detalles: [[
                'inscripcion_id' => $inscripcion->id,
                'concepto' => 'Cuota - '.self::DISCIPLINA,
                'fecha_inicio' => $inicio->toDateString(),
                'fecha_fin' => $inicio->copy()->addMonthNoOverflow()->subDay()->toDateString(),
                'subtotal' => $grupo->disciplina->precio,
            ]],
            medioPago: 'transferencia',
            operador: $recepcion,
            referencia: 'ENSAYO-GRUPO-LLENO-'.$dni,
            fechaPago: $inicio->toDateString(),
        );
        app(CertificadoMedicoService::class)->definirDecision($socio, CertificadoMedicoService::ESTADO_NO_REQUERIDO, $duena);
        app(CredencialService::class)->emitirPrimeraVez($socio->refresh(), $duena);

        return $socio->refresh();
    }

    /**
     * Ingreso confirmado por PIN o QR (que registra la asistencia a la clase en la misma
     * operación) y salida por credencial para los que la marcaron. Omite a quien ya tiene
     * su ingreso de ese día, por lo que repetirlo no duplica nada.
     *
     * @param  array<string, Socio>  $socios
     * @return array<string, int> nombre => id de la permanencia creada
     */
    private function registrarHistorial(array $socios, Grupo $grupo, Carbon $historia): array
    {
        $acceso = app(ControlAccesoService::class);
        $creadas = [];
        $credencial = fn (Socio $socio, string $metodo) => $metodo === 'qr' ? $socio->qr_token : $socio->pin;
        $metodo = fn (string $valor) => $valor === 'qr' ? ControlAccesoService::METODO_QR : ControlAccesoService::METODO_PIN;
        $origen = fn (string $valor) => $valor === 'qr' ? 'qr_movil' : 'pin_terminal';

        foreach (self::HISTORIAL as $nombre => [$hora, $medio]) {
            $socio = $socios[$nombre]->refresh();
            if (Asistencia::where('socio_id', $socio->id)->whereDate('fecha', $historia->toDateString())->exists()) {
                continue;
            }
            Carbon::setTestNow($historia->copy()->setTimeFromTimeString($hora));
            $ingreso = $acceso->registrarIngreso($credencial($socio, $medio), $metodo($medio), $grupo->id, origen: $origen($medio));
            if (! $ingreso['autorizado'] || ! ($ingreso['asistencia_clase'] ?? null)) {
                throw new RuntimeException("Ingreso de $nombre rechazado: {$ingreso['codigo']}.");
            }
            $creadas[$nombre] = $ingreso['asistencia']->id;
        }

        $salidas = collect(self::HISTORIAL)->filter(fn ($datos) => $datos[2] !== null)->sortBy(fn ($datos) => $datos[2]);
        foreach ($salidas as $nombre => [, $medio, $hora]) {
            $socio = $socios[$nombre];
            $abierta = Asistencia::where('socio_id', $socio->id)->whereDate('fecha', $historia->toDateString())->abierta()->exists();
            if (! $abierta) {
                continue;
            }
            Carbon::setTestNow($historia->copy()->setTimeFromTimeString($hora));
            $salida = $acceso->registrarSalidaPorCredencial($credencial($socio, $medio), $metodo($medio), metodoSalida: $origen($medio));
            if (! $salida['autorizado']) {
                throw new RuntimeException("Salida de $nombre rechazada: {$salida['codigo']}.");
            }
        }

        return array_map('intval', $creadas);
    }

    /**
     * El día anterior a la defensa: 15 presentes en la clase, 12 salidas registradas y
     * 3 cierres automáticos que conservan la asistencia.
     */
    private function verificarHistorial(Grupo $grupo, Carbon $historia): void
    {
        $fecha = $historia->toDateString();
        $permanencias = Asistencia::query()->whereDate('fecha', $fecha)
            ->whereHas('socio', fn ($q) => $q->where('apellido', self::APELLIDO))->get();
        $presentes = AsistenciaClase::query()->where('grupo_id', $grupo->id)->whereDate('fecha', $fecha)
            ->where('hora_inicio_programada', self::INICIO)
            ->whereIn('estado', [AsistenciaClase::ESTADO_PUNTUAL, AsistenciaClase::ESTADO_TARDE, AsistenciaClase::ESTADO_PENDIENTE])
            ->count();
        $vinculadas = DB::table('clase_permanencias')->whereIn('asistencia_id', $permanencias->pluck('id'))->count();
        $salidas = $permanencias->whereNotNull('hora_salida')->count();
        $cierres = $permanencias->whereNotNull('cierre_automatico_at')->count();

        if ($permanencias->count() !== 15 || $presentes !== 15 || $vinculadas !== 15 || $salidas !== 12 || $cierres !== 3) {
            throw new RuntimeException(sprintf(
                'El historial del %s no quedó completo: %d ingresos, %d presentes, %d vínculos, %d salidas y %d cierres automáticos.',
                $historia->format('d/m/Y'), $permanencias->count(), $presentes, $vinculadas, $salidas, $cierres
            ));
        }
        if ($grupo->fresh()->vacantesDisponibles() !== 0 || $grupo->listasEspera()->exists()) {
            throw new RuntimeException('El grupo de ensayo debe seguir en 15/15 y sin lista de espera.');
        }
    }

    private function marcarHistorialCompleto(Grupo $grupo, Carbon $historia, array $permanencias, User $duena): void
    {
        Auditoria::registrar('sistema', self::MARCA_HISTORIAL, datosDespues: [
            'grupo_id' => $grupo->id,
            'fecha_historial' => $historia->toDateString(),
            'permanencias_agregadas' => $permanencias,
        ], userId: $duena->id);
    }

    private function grupoDeEnsayo(): Grupo
    {
        return Grupo::with(['disciplina', 'horarios'])
            ->where('nombre', self::GRUPO)
            ->whereHas('disciplina', fn ($q) => $q->where('nombre', self::DISCIPLINA))
            ->firstOrFail();
    }

    /**
     * @return array<string, Socio>
     */
    private function sociosDeEnsayo(): array
    {
        $socios = [];
        $numero = 0;
        foreach (array_keys(self::SOCIOS) as $nombre) {
            $socios[$nombre] = Socio::where('dni', sprintf('970800%02d', ++$numero))
                ->where('apellido', self::APELLIDO)
                ->firstOrFail();
        }

        return $socios;
    }
}
