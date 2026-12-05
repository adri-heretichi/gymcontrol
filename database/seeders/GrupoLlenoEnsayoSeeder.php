<?php

namespace Database\Seeders;

use App\Models\Asistencia;
use App\Models\Auditoria;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Socio;
use App\Models\User;
use App\Services\AsistenciaClaseService;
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
 * a la defensa, generado con los servicios reales y un reloj de prueba.
 */
class GrupoLlenoEnsayoSeeder extends Seeder
{
    public const MARCA = 'ensayo_grupo_lleno_cargado';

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

    public function run(): void
    {
        self::confirmarBase();
        $zona = config('app.timezone');
        $defensa = Carbon::parse((string) config('gymcontrol-demo.fecha_defensa'), $zona)->startOfDay();
        $historia = $defensa->copy()->subDay();
        $hoy = Carbon::now($zona)->startOfDay();
        $alta = ($hoy->lt($historia) ? $hoy : $historia)->copy()->subDays(7)->setTime(10, 0);

        try {
            $cargada = DB::transaction(function () use ($defensa, $historia, $alta): bool {
                $duena = self::bloquearCarga();
                if (self::cargada()) {
                    $this->command?->info('El grupo de ensayo ya está cargado. Se conservaron los avances.');

                    return false;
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

                $permanencias = $this->historialDelDiaAnterior($socios, $grupo, $recepcion, $historia, $defensa);

                Carbon::setTestNow(null);
                Auditoria::registrar('sistema', self::MARCA, datosDespues: [
                    'grupo_id' => $grupo->id,
                    'fecha_historial' => $historia->toDateString(),
                    'socio_ids' => array_map(fn (Socio $socio) => $socio->id, array_values($socios)),
                    'permanencias' => $permanencias,
                ], userId: $duena->id);

                return true;
            });
        } finally {
            Carbon::setTestNow(null);
        }

        if (! $cargada) {
            return;
        }
        $this->command?->info(sprintf(
            'Grupo de ensayo: %s · %s, %s %s–%s, 15/15. Historial del %s.',
            self::DISCIPLINA,
            self::GRUPO,
            self::DIA,
            substr(self::INICIO, 0, 5),
            substr(self::FIN, 0, 5),
            $historia->format('d/m/Y')
        ));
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
     * Ingreso por PIN en la terminal, asistencia marcada por Recepción, una salida
     * real por PIN y el cierre automático de las 00:00 para el resto.
     *
     * @param  array<string, Socio>  $socios
     * @return array<string, int>
     */
    private function historialDelDiaAnterior(array $socios, Grupo $grupo, User $recepcion, Carbon $historia, Carbon $defensa): array
    {
        $acceso = app(ControlAccesoService::class);
        $clases = app(AsistenciaClaseService::class);
        $casos = [...self::CIERRE_AUTOMATICO, self::SALIDA_REAL];
        $permanencias = [];

        foreach ($casos as $indice => $nombre) {
            $momento = $historia->copy()->setTime(7, 55 + $indice);
            Carbon::setTestNow($momento);
            $ingreso = $acceso->registrarIngreso($socios[$nombre]->pin, ControlAccesoService::METODO_PIN, $grupo->id);
            if (! $ingreso['autorizado']) {
                throw new RuntimeException("Ingreso de $nombre rechazado: {$ingreso['codigo']}.");
            }
            $permanencias[$nombre] = $ingreso['asistencia']->id;
        }

        foreach ($casos as $nombre) {
            $momento = $historia->copy()->setTimeFromTimeString(self::INICIO);
            Carbon::setTestNow($momento);
            $clase = $clases->registrarAsistencia(
                $socios[$nombre],
                $grupo,
                $recepcion,
                $momento,
                Asistencia::findOrFail($permanencias[$nombre]),
                'recepcion'
            );
            if (! $clase['autorizado']) {
                throw new RuntimeException("Asistencia a clase de $nombre rechazada: {$clase['codigo']}.");
            }
        }

        Carbon::setTestNow($historia->copy()->setTime(9, 12));
        $salida = $acceso->registrarSalidaPorCredencial(
            $socios[self::SALIDA_REAL]->pin,
            ControlAccesoService::METODO_PIN,
            metodoSalida: 'pin_terminal'
        );
        if (! $salida['autorizado']) {
            throw new RuntimeException('Salida de '.self::SALIDA_REAL." rechazada: {$salida['codigo']}.");
        }

        Carbon::setTestNow($defensa->copy());
        $cerradas = app(CierrePermanenciasService::class)->cerrarPendientes();
        if ($cerradas !== count(self::CIERRE_AUTOMATICO)) {
            throw new RuntimeException("El cierre de las 00:00 cerró $cerradas permanencias en lugar de ".count(self::CIERRE_AUTOMATICO).'.');
        }

        return array_map('intval', $permanencias);
    }
}
