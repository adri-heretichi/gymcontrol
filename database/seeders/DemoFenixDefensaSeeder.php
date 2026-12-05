<?php

namespace Database\Seeders;

use App\Models\Asistencia;
use App\Models\Auditoria;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\PagoDetalle;
use App\Models\Socio;
use App\Models\User;
use App\Services\CertificadoMedicoService;
use App\Services\CredencialService;
use App\Services\HorarioGimnasioService;
use App\Services\InscripcionService;
use App\Services\PagoService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DemoFenixDefensaSeeder extends Seeder
{
    private const CARGA = 'demo_fenix_defensa_v2_cargada';

    public const TURNOS = [
        15 => ['Martina Duarte', 'Santiago Gómez'],
        16 => ['Florencia Luna', 'Facundo Arias'],
        17 => ['Agustina Costa', 'Joaquín Molina'],
        18 => ['Paula Ortiz', 'Ramiro Torres'],
        19 => ['Mariana Suárez', 'Diego Castro'],
    ];

    public function run(): void
    {
        self::confirmarBase();
        DB::transaction(function (): void {
            $duena = self::bloquearCarga();
            if (self::cargada()) {
                $this->command?->info('La demostración ya está cargada. Se conservó la práctica.');

                return;
            }

            DemoFenixRetirarTandaAnteriorSeeder::verificarSinTandaAnterior();
            if (Socio::where('dni', '99000040')->orWhere('correo', 'demo0040@example.test')->exists()) {
                throw new RuntimeException('S40 está ocupado. Se conservó el registro existente.');
            }

            $recepcion = User::where('email', 'recep@gymcontrol.com')->firstOrFail();
            if (! $recepcion->esRecepcionista() || ! $recepcion->activo) {
                throw new RuntimeException('Falta una cuenta original activa de Recepción.');
            }

            $grupos = Grupo::with('disciplina', 'horarios')->orderBy('id')->lockForUpdate()->get()
                ->filter(fn (Grupo $grupo) => $grupo->estaHabilitado()
                    && $grupo->disciplina->estado === 'activo' && $grupo->horarios->isNotEmpty());
            $parejas = [];
            foreach (self::TURNOS as $hora => $nombres) {
                $inicio = sprintf('%02d:00:00', $hora);
                $fin = sprintf('%02d:00:00', $hora + 1);
                $nombreGrupo = DemoFenixCatalogoEnsayoSeeder::nombreGrupo($hora);
                $grupo = $grupos->first(fn (Grupo $candidato) => $candidato->vacantesDisponibles() >= 2
                    && $candidato->nombre === $nombreGrupo
                    && $candidato->listasEspera()->doesntExist()
                    && $candidato->disciplina->precio > 0
                    && array_diff(array_keys(HorarioGimnasioService::DIAS_SEMANA), $candidato->horarios
                        ->where('hora_inicio', $inicio)->where('hora_fin', $fin)->pluck('dia_semana')->all()) === []);

                if (! $grupo) {
                    throw new RuntimeException(sprintf(
                        'Falta el grupo de demostración habilitado para el turno %02d:00–%02d:00.',
                        $hora,
                        $hora + 1
                    ));
                }

                foreach ($nombres as $indice => $nombre) {
                    $dni = sprintf('9801%02d%02d', $hora, $indice + 1);
                    $socio = $this->crearSocio($nombre, $dni, "fenix.defensa.$dni@gmail.com");
                    $this->prepararCuota($socio, $this->inscribir($socio, $grupo, $recepcion), $duena, $recepcion, $indice === 1);
                    $parejas[] = [$hora, $grupo->id, $nombre, $dni];
                    $this->command?->info("$inicio | {$grupo->nombre} | {$grupo->disciplina->nombre} | $nombre | $dni");
                }
            }

            $grupo15 = $grupos->firstWhere('nombre', DemoFenixCatalogoEnsayoSeeder::nombreGrupo(15));
            $grupo16 = $grupos->firstWhere('nombre', DemoFenixCatalogoEnsayoSeeder::nombreGrupo(16));
            $grupo17 = $grupos->firstWhere('nombre', DemoFenixCatalogoEnsayoSeeder::nombreGrupo(17));
            $grupo18 = $grupos->firstWhere('nombre', DemoFenixCatalogoEnsayoSeeder::nombreGrupo(18));
            $grupo19 = $grupos->firstWhere('nombre', DemoFenixCatalogoEnsayoSeeder::nombreGrupo(19));
            if (! $grupo15 || ! $grupo16 || ! $grupo17 || ! $grupo18 || ! $grupo19) {
                throw new RuntimeException('Faltan grupos de demostración para preparar los casos complementarios.');
            }

            $certificado = $this->crearSocio('Alma Certificada', '98020001', 'fenix.certificado@example.test');
            $inscripcionCertificado = $this->inscribir($certificado, $grupo16, $recepcion);
            $this->registrarCobertura($certificado, $inscripcionCertificado, $recepcion);
            app(CertificadoMedicoService::class)->definirDecision(
                $certificado,
                CertificadoMedicoService::ESTADO_REQUERIDO,
                $duena
            );
            $hoy = today(config('app.timezone'));
            app(CertificadoMedicoService::class)->registrarCertificado(
                $certificado,
                $hoy->toDateString(),
                $hoy->copy()->addYear()->toDateString(),
                $duena
            );
            app(CredencialService::class)->emitirPrimeraVez($certificado->refresh(), $duena);

            $revocado = $this->crearSocio('Nora Revocada', '98020002', 'fenix.revocada@example.test');
            $inscripcionRevocada = $this->inscribir($revocado, $grupo19, $recepcion);
            $this->prepararCuota($revocado, $inscripcionRevocada, $duena, $recepcion, false);
            app(CredencialService::class)->revocarCredenciales(
                $revocado->refresh(),
                $duena,
                'Credenciales ficticias revocadas para la demostración.'
            );

            $inactivo = $this->crearSocio('Leo Inactivo', '98020003', 'fenix.inactivo@example.test');
            $inscripcionInactiva = $this->inscribir($inactivo, $grupo18, $recepcion);
            $this->prepararCuota($inactivo, $inscripcionInactiva, $duena, $recepcion, false);
            $inactivo->update(['estado' => 'inactivo']);

            $doble = $this->crearSocio('Valeria Doble', '98020004', 'fenix.doble@example.test');
            $inscripcionFuncional = $this->inscribir($doble, $grupo15, $recepcion);
            $inscripcionKapap = $this->inscribir($doble, $grupo17, $recepcion);
            $this->registrarCobertura($doble, $inscripcionFuncional, $recepcion);
            $this->registrarCobertura($doble, $inscripcionKapap, $recepcion, true);
            app(CertificadoMedicoService::class)->definirDecision(
                $doble,
                CertificadoMedicoService::ESTADO_NO_REQUERIDO,
                $duena
            );
            app(CredencialService::class)->emitirPrimeraVez($doble->refresh(), $duena);
            $this->marcarCoberturaVencida($inscripcionKapap);

            $permanencia = $this->crearSocio('Mauro Permanencia', '98020005', 'fenix.permanencia@example.test');
            $inscripcionPermanencia = $this->inscribir($permanencia, $grupo19, $recepcion);
            $this->prepararCuota($permanencia, $inscripcionPermanencia, $duena, $recepcion, false);
            $permanencias = $this->crearPermanenciasDemo($permanencia);

            $solicitudMedica = $this->crearSocio('Pablo Solicitud', '98020006', 'fenix.solicitud@example.test');
            app(CertificadoMedicoService::class)->informarRevisionADuena($solicitudMedica, $recepcion);

            $grupoEspera = $grupo15;
            if ($grupoEspera->cupo_maximo !== 15 || $grupoEspera->listasEspera()->exists()) {
                throw new RuntimeException('El grupo reservado para la espera debe tener cupo 15 y lista vacía.');
            }

            $vacantes = $grupoEspera->vacantesDisponibles();
            for ($numero = 1; $numero <= $vacantes; $numero++) {
                $dni = sprintf('980190%02d', $numero);
                $socio = $this->crearSocio(sprintf('Alex Plaza%02d', $numero), $dni, "fenix.defensa.$dni@example.test");
                $this->inscribir($socio, $grupoEspera, $recepcion);
            }
            if ($grupoEspera->fresh()->vacantesDisponibles() !== 0) {
                throw new RuntimeException('No se pudo completar el grupo reservado hasta 15/15.');
            }

            $enEspera = $this->crearSocio('Rocío Espera', '98019101', 'fenix.espera@example.test');
            app(InscripcionService::class)->registrarEnListaEspera(
                $enEspera,
                $grupoEspera,
                $recepcion,
                'Caso ficticio de lista de espera para la defensa.'
            );

            $eduardo = $this->crearSocio('Eduardo Roy', '98019901', 'eduardo@gmail.com');
            if ($eduardo->listasEspera()->exists()) {
                throw new RuntimeException('Eduardo Roy debe permanecer fuera de la lista de espera.');
            }
            Auditoria::registrar('sistema', self::CARGA, datosDespues: [
                'parejas' => $parejas,
                'grupo_espera_id' => $grupoEspera->id,
                'socio_certificado_id' => $certificado->id,
                'socio_revocado_id' => $revocado->id,
                'socio_inactivo_id' => $inactivo->id,
                'socio_doble_id' => $doble->id,
                'socio_permanencia_id' => $permanencia->id,
                'permanencias' => $permanencias,
                'socio_espera_id' => $enEspera->id,
                'eduardo_roy_id' => $eduardo->id,
            ], userId: $duena->id);
            $this->command?->info("Lista de espera: {$grupoEspera->nombre} ({$grupoEspera->disciplina->nombre}), 15/15.");
        });
    }

    public static function confirmarBase(): void
    {
        $driver = DB::getDriverName();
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
            throw new RuntimeException('La base seleccionada no está autorizada para la carga de demostración.');
        }
    }

    public static function cargada(): bool
    {
        return Auditoria::where('tipo_evento', 'sistema')->where('accion', self::CARGA)->exists();
    }

    public static function bloquearCarga(): User
    {
        $duena = User::where('email', 'admin@gymcontrol.com')->lockForUpdate()->firstOrFail();
        if (! $duena->esDuena() || ! $duena->activo) {
            throw new RuntimeException('Falta una cuenta original activa de Administración.');
        }

        return $duena;
    }

    private function crearSocio(string $nombreCompleto, string $dni, string $correo): Socio
    {
        if (Socio::where('dni', $dni)->orWhere('correo', $correo)->exists()) {
            throw new RuntimeException("Identificador de demostración ocupado: $dni o $correo.");
        }

        [$nombre, $apellido] = explode(' ', $nombreCompleto, 2);

        return Socio::create([
            'nombre' => $nombre,
            'apellido' => $apellido,
            'dni' => $dni,
            'sexo' => in_array($nombre, [
                'Lucía', 'Valentina', 'Camila', 'Sofía', 'Martina', 'Florencia', 'Agustina',
                'Paula', 'Mariana', 'Alma', 'Nora', 'Valeria', 'Rocío',
            ], true) ? 'F' : 'M',
            'correo' => $correo,
            'celular' => '3704'.substr($dni, 2),
            'token' => Str::random(40),
            'estado_credencial' => CredencialService::ESTADO_SIN_EMITIR,
            'decision_medica' => CertificadoMedicoService::ESTADO_PENDIENTE,
            'fecha_alta' => today(config('app.timezone'))->toDateString(),
            'estado' => 'activo',
        ]);
    }

    private function inscribir(Socio $socio, Grupo $grupo, User $recepcion): Inscripcion
    {
        $resultado = app(InscripcionService::class)->solicitarInscripcion($socio, $grupo, $recepcion);
        $inscripcion = $resultado['modelo'] ?? null;
        if (! $inscripcion instanceof Inscripcion || ! $inscripcion->estaAprobada()) {
            throw new RuntimeException("No se confirmó la inscripción de demostración en {$grupo->nombre}.");
        }

        return $inscripcion;
    }

    private function prepararCuota(Socio $socio, Inscripcion $inscripcion, User $duena, User $recepcion, bool $vencida): void
    {
        $this->registrarCobertura($socio, $inscripcion, $recepcion, $vencida);
        app(CertificadoMedicoService::class)->definirDecision($socio, CertificadoMedicoService::ESTADO_NO_REQUERIDO, $duena);
        app(CredencialService::class)->emitirPrimeraVez($socio->refresh(), $duena);
        if ($vencida) {
            $this->marcarCoberturaVencida($inscripcion);
        }
    }

    private function registrarCobertura(
        Socio $socio,
        Inscripcion $inscripcion,
        User $recepcion,
        bool $vencida = false
    ): void {
        $hoy = today(config('app.timezone'));
        $disciplina = $inscripcion->grupo->disciplina;
        $referencia = 'FENIX-DEFENSA-'.$socio->dni.'-'.$inscripcion->id;
        app(PagoService::class)->registrarPago(
            socio: $socio,
            detalles: [[
                'inscripcion_id' => $inscripcion->id,
                'concepto' => 'Cuota - '.$disciplina->nombre,
                'fecha_inicio' => $hoy->copy()->subDays(10)->toDateString(),
                'fecha_fin' => $hoy->copy()->addDays(15)->toDateString(),
                'subtotal' => $disciplina->precio,
            ]],
            medioPago: 'transferencia',
            operador: $recepcion,
            referencia: $referencia,
            fechaPago: ($vencida ? $hoy->copy()->subDays(10) : $hoy)->toDateString(),
        );

    }

    private function marcarCoberturaVencida(Inscripcion $inscripcion): void
    {
        $inscripcion->pagoDetalles()->sole()->update([
            'fecha_fin_cobertura' => today(config('app.timezone'))->subDay()->toDateString(),
            'estado_cobertura' => PagoDetalle::COBERTURA_VENCIDA,
        ]);
    }

    /**
     * @return array{abierta_id: int, cerrada_id: int}
     */
    private function crearPermanenciasDemo(Socio $socio): array
    {
        $ahora = Carbon::now(config('app.timezone'));
        $salida = $ahora->copy()->subMinutes(30);
        $ingreso = $salida->copy()->subMinutes(25);
        $cerrada = Asistencia::create([
            'socio_id' => $socio->id,
            'fecha' => $ingreso->toDateString(),
            'hora_ingreso' => $ingreso->format('H:i:s'),
            'fecha_salida' => $salida->toDateString(),
            'hora_salida' => $salida->format('H:i:s'),
            'metodo_acceso' => 'pin_terminal',
            'dispositivo_origen' => 'pin_terminal',
            'metodo_salida' => 'pin_terminal',
        ]);
        $abierta = Asistencia::create([
            'socio_id' => $socio->id,
            'fecha' => $ahora->copy()->subMinutes(8)->toDateString(),
            'hora_ingreso' => $ahora->copy()->subMinutes(8)->format('H:i:s'),
            'metodo_acceso' => 'pin_terminal',
            'dispositivo_origen' => 'pin_terminal',
        ]);

        return ['abierta_id' => $abierta->id, 'cerrada_id' => $cerrada->id];
    }
}
