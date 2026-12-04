<?php

namespace Database\Seeders;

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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DemoFenixDefensaSeeder extends Seeder
{
    private const CARGA = 'demo_fenix_defensa_v2_cargada';

    public const TURNOS = [
        8 => ['Lucía Medina', 'Tomás Ríos'],
        9 => ['Valentina Vera', 'Mateo Acosta'],
        10 => ['Camila Silva', 'Julián Núñez'],
        11 => ['Sofía Méndez', 'Nicolás Leiva'],
        15 => ['Martina Duarte', 'Santiago Gómez'],
        16 => ['Florencia Luna', 'Facundo Arias'],
        17 => ['Agustina Costa', 'Joaquín Molina'],
        18 => ['Paula Ortiz', 'Ramiro Torres'],
        19 => ['Mariana Suárez', 'Diego Castro'],
        20 => ['Natalia Paz', 'Lucas Benítez'],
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
                $grupo = $grupos->first(fn (Grupo $candidato) => $candidato->vacantesDisponibles() >= 2
                    && $candidato->listasEspera()->doesntExist()
                    && $candidato->disciplina->precio > 0
                    && array_diff(array_keys(HorarioGimnasioService::DIAS_SEMANA), $candidato->horarios
                        ->where('hora_inicio', $inicio)->where('hora_fin', $fin)->pluck('dia_semana')->all()) === []);

                if (! $grupo) {
                    $this->command?->warn(sprintf('Turno %02d:00–%02d:00 sin grupo hábil con dos plazas, cuota y horario de lunes a viernes.', $hora, $hora + 1));

                    continue;
                }

                foreach ($nombres as $indice => $nombre) {
                    $dni = sprintf('9801%02d%02d', $hora, $indice + 1);
                    $socio = $this->crearSocio($nombre, $dni, "fenix.defensa.$dni@gmail.com");
                    $this->prepararCuota($socio, $this->inscribir($socio, $grupo, $recepcion), $duena, $recepcion, $indice === 1);
                    $parejas[] = [$hora, $grupo->id, $nombre, $dni];
                    $this->command?->info("$inicio | {$grupo->nombre} | {$grupo->disciplina->nombre} | $nombre | $dni");
                }
            }

            if ($parejas === []) {
                throw new RuntimeException('El catálogo actual no permite preparar ninguna pareja de ingreso.');
            }

            $grupoEspera = $grupos->filter(fn (Grupo $grupo) => $grupo->cupo_maximo === 15
                && $grupo->alumnosInscriptosCount() <= 15 && $grupo->listasEspera()->doesntExist())
                ->sortByDesc(fn (Grupo $grupo) => $grupo->alumnosInscriptosCount())->first();
            if (! $grupoEspera) {
                throw new RuntimeException('Falta un grupo de 15 plazas con lista de espera vacía.');
            }

            $vacantes = $grupoEspera->vacantesDisponibles();
            for ($numero = 1; $numero <= $vacantes; $numero++) {
                $dni = sprintf('980190%02d', $numero);
                $socio = $this->crearSocio(sprintf('Alex Plaza%02d', $numero), $dni, "fenix.defensa.$dni@gmail.com");
                $this->inscribir($socio, $grupoEspera, $recepcion);
            }

            $this->crearSocio('Eduardo Roy', '98019901', 'eduardo@gmail.com');
            Auditoria::registrar('sistema', self::CARGA, datosDespues: [
                'parejas' => $parejas,
                'grupo_espera_id' => $grupoEspera->id,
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
        if (config('gymcontrol-demo.database') !== $actual
            || ! preg_match('/^gymcontrol_(?:demo|qa)(?:_[a-z0-9]+)*$/D', $actual)) {
            throw new RuntimeException('Confirmá la base aislada con GYMCONTROL_DEMO_DATABASE. Debe llamarse gymcontrol_demo o gymcontrol_qa, con sufijo opcional.');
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
            'sexo' => in_array($nombre, ['Lucía', 'Valentina', 'Camila', 'Sofía', 'Martina', 'Florencia', 'Agustina', 'Paula', 'Mariana'], true) ? 'F' : 'M',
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
        $hoy = today(config('app.timezone'));
        $disciplina = $inscripcion->grupo->disciplina;
        $referencia = 'FENIX-DEFENSA-'.$socio->dni;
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
        app(CertificadoMedicoService::class)->definirDecision($socio, CertificadoMedicoService::ESTADO_NO_REQUERIDO, $duena);
        app(CredencialService::class)->emitirPrimeraVez($socio->refresh(), $duena);

        if ($vencida) {
            $inscripcion->pagoDetalles()->sole()->update([
                'fecha_fin_cobertura' => $hoy->copy()->subDay()->toDateString(),
                'estado_cobertura' => PagoDetalle::COBERTURA_VENCIDA,
            ]);
        }
    }
}
