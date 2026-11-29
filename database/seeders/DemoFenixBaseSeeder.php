<?php

namespace Database\Seeders;

use App\Models\AptoFisico;
use App\Models\Auditoria;
use App\Models\Disciplina;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Socio;
use App\Models\User;
use App\Services\CertificadoMedicoService;
use App\Services\HorarioGimnasioService;
use App\Services\InscripcionService;
use App\Services\PagoService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Herramientas comunes para la carga de defensa: NO es un seeder de producción.
 * Los seeders operativos tienen sus propias comprobaciones de etapa.
 */
abstract class DemoFenixBaseSeeder extends Seeder
{
    protected const DIAS = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes'];

    protected function verificarEntorno(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            throw new RuntimeException('Se requiere MySQL para el entorno de defensa.');
        }
        if (! app()->isLocal() || DB::getDatabaseName() !== 'gymcontrol_fenix_demo'
            || ! in_array(DB::connection()->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)) {
            throw new RuntimeException('La carga requiere APP_ENV=local y la base MySQL local gymcontrol_fenix_demo.');
        }
        if (env('GYMCONTROL_DEMO_SEED') !== 'SI_SOLO_DEMO') {
            throw new RuntimeException('Falta GYMCONTROL_DEMO_SEED=SI_SOLO_DEMO en el entorno de defensa.');
        }
    }

    protected function duena(): User
    {
        $duena = User::where('email', 'admin@gymcontrol.com')->firstOrFail();
        if (! $duena->esDuena()) {
            throw new RuntimeException('El usuario administrador original no tiene su rol esperado.');
        }

        return $duena;
    }

    protected function recepcion(): User
    {
        $recepcion = User::where('email', 'recep@gymcontrol.com')->firstOrFail();
        if (! $recepcion->esRecepcionista()) {
            throw new RuntimeException('El usuario recepcionista original no tiene su rol esperado.');
        }

        return $recepcion;
    }

    protected function socio(int $codigo): Socio
    {
        return Socio::where('dni', sprintf('99%06d', $codigo))->firstOrFail();
    }

    protected function grupo(string $codigo): Grupo
    {
        $nombres = [
            'H15' => 'DEMO H15 - Funcional',
            'H16' => 'DEMO H16 - Kapap',
            'H17' => 'DEMO H17 - Kickboxing',
            'H18' => 'DEMO H18 - Kids',
            'H19' => 'DEMO H19 - Funcional',
            'HM' => 'DEMO HM - Fuera de horario',
            'HC' => 'DEMO HC - Cupo completo',
        ];
        if (! isset($nombres[$codigo])) {
            throw new RuntimeException('Grupo de demostración desconocido: '.$codigo);
        }

        return Grupo::where('nombre', $nombres[$codigo])->firstOrFail();
    }

    protected function inscripcion(int $codigo, string $grupo): Inscripcion
    {
        return Inscripcion::where('socio_id', $this->socio($codigo)->id)
            ->where('grupo_id', $this->grupo($grupo)->id)
            ->firstOrFail();
    }

    /** @return array<string, Grupo> */
    protected function crearGrupos(): array
    {
        $configuraciones = [
            'H15' => ['Funcional', 'DEMO H15 - Funcional', '15:00', '16:00'],
            'H16' => ['Kapap Krav Maga', 'DEMO H16 - Kapap', '16:00', '17:00'],
            'H17' => ['Kickboxing Muay Thai', 'DEMO H17 - Kickboxing', '17:00', '18:00'],
            'H18' => ['Krav Maga Kids', 'DEMO H18 - Kids', '18:00', '19:00'],
            'H19' => ['Funcional', 'DEMO H19 - Funcional', '19:00', '20:00'],
            'HM' => ['Funcional', 'DEMO HM - Fuera de horario', '09:00', '10:00'],
            'HC' => ['Kapap Krav Maga', 'DEMO HC - Cupo completo', '10:00', '11:00'],
        ];
        $grupos = [];
        foreach ($configuraciones as $codigo => [$disciplina, $nombre, $inicio, $fin]) {
            $horarios = array_map(fn (string $dia) => [
                'dia_semana' => $dia,
                'hora_inicio' => $inicio,
                'hora_fin' => $fin,
            ], self::DIAS);
            $error = HorarioGimnasioService::validarColeccionHorarios($horarios);
            if ($error !== null) {
                throw new RuntimeException("Horario invalido en {$codigo}: {$error}");
            }
            $grupo = Grupo::create([
                'disciplina_id' => Disciplina::where('nombre', $disciplina)->firstOrFail()->id,
                'nombre' => $nombre,
                'profesor' => 'Profesora de demostracion',
                'cupo_maximo' => 15,
                'estado' => 'activo',
            ]);
            foreach ($horarios as $horario) {
                $grupo->horarios()->create($horario);
            }
            $grupos[$codigo] = $grupo;
        }

        return $grupos;
    }

    protected function inscribir(Socio $socio, Grupo $grupo, User $recepcion): Inscripcion
    {
        $resultado = app(InscripcionService::class)->solicitarInscripcion($socio, $grupo, $recepcion);
        $inscripcion = $resultado['modelo'] ?? null;
        if (! $inscripcion instanceof Inscripcion || ! $inscripcion->estaAprobada()) {
            throw new RuntimeException('La inscripcion ficticia no fue confirmada correctamente.');
        }

        return $inscripcion;
    }

    protected function cobrar(Socio $socio, Inscripcion $inscripcion, User $recepcion, Carbon $hoy): void
    {
        $inscripcion->loadMissing('grupo.disciplina');
        $disciplina = $inscripcion->grupo->disciplina;
        app(PagoService::class)->registrarPago(
            socio: $socio,
            detalles: [[
                'inscripcion_id' => $inscripcion->id,
                'concepto' => 'Cuota - '.$disciplina->nombre,
                'fecha_inicio' => $hoy->copy()->subDays(2)->toDateString(),
                'fecha_fin' => $hoy->copy()->addDays(45)->toDateString(),
                'subtotal' => $disciplina->precio,
            ]],
            medioPago: 'efectivo',
            operador: $recepcion,
            referencia: 'DEMO-FENIX-'.$socio->dni.'-'.$inscripcion->grupo_id,
            fechaPago: $hoy->toDateString(),
        );
    }

    protected function decidirMedico(Socio $socio, string $decision, User $duena): void
    {
        app(CertificadoMedicoService::class)->definirDecision($socio, $decision, $duena, 'Datos ficticios de demostracion.');
    }

    protected function certificadoFicticio(Socio $socio, User $duena, Carbon $hoy, string $estado): void
    {
        $archivo = __DIR__.'/demo-assets/certificado_ficticio.pdf';
        if (! is_file($archivo)) {
            throw new RuntimeException('Falta el PDF ficticio incluido en el paquete de demostracion.');
        }
        $upload = new UploadedFile($archivo, 'certificado_ficticio.pdf', 'application/pdf', null, true);
        $apto = app(CertificadoMedicoService::class)->presentarCertificado(
            socio: $socio,
            fechaEmision: $hoy->copy()->subDays(2)->toDateString(),
            fechaVencimiento: $hoy->copy()->addDays(90)->toDateString(),
            operador: $duena,
            archivo: $upload,
        );
        if ($estado !== AptoFisico::ESTADO_PENDIENTE_REVISION) {
            $antes = ['estado' => $apto->estado];
            $apto->update(['estado' => $estado]);
            Auditoria::registrar(
                tipoEvento: 'medico',
                accion: $estado === AptoFisico::ESTADO_VIGENTE
                    ? 'certificado_medico_aprobado' : 'certificado_medico_rechazado',
                entidad: $apto,
                datosAntes: $antes,
                datosDespues: ['estado' => $estado],
                userId: $duena->id
            );
        }
    }

    /** @return array<int, array{string,string,string}> */
    protected function personas(): array
    {
        return [
            1 => ['Alma', 'Pendiente', 'F'],
            2 => ['Bruno', 'Cobertura', 'M'],
            3 => ['Clara', 'Revision', 'F'],
            4 => ['Damian', 'Certificado', 'M'],
            5 => ['Elena', 'Exenta', 'F'],
            6 => ['Fabio', 'Doble', 'M'],
            7 => ['Gala', 'Horario', 'F'],
            8 => ['Hugo', 'Revocable', 'M'],
            9 => ['Ines', 'Espera', 'F'],
            10 => ['Julia', 'Espera', 'F'],
            11 => ['Kevin', 'CodigoQR', 'M'],
            12 => ['Lola', 'Presente', 'F'],
            13 => ['Mara', 'Solicitud', 'F'],
            14 => ['Nico', 'Anulacion', 'M'],
            15 => ['Ana', 'FuncionalPIN', 'F'],
            16 => ['Abel', 'FuncionalQR', 'M'],
            17 => ['Bruno', 'KapapPIN', 'M'],
            18 => ['Belen', 'KapapQR', 'F'],
            19 => ['Carla', 'KickboxingPIN', 'F'],
            20 => ['Carlos', 'KickboxingQR', 'M'],
            21 => ['Diana', 'KidsPIN', 'F'],
            22 => ['David', 'KidsQR', 'M'],
            23 => ['Elena', 'Funcional19PIN', 'F'],
            24 => ['Esteban', 'Funcional19QR', 'M'],
            25 => ['Fenix', 'Cupo01', 'F'],
            26 => ['Fenix', 'Cupo02', 'M'],
            27 => ['Fenix', 'Cupo03', 'F'],
            28 => ['Fenix', 'Cupo04', 'M'],
            29 => ['Fenix', 'Cupo05', 'F'],
            30 => ['Fenix', 'Cupo06', 'M'],
            31 => ['Fenix', 'Cupo07', 'F'],
            32 => ['Fenix', 'Cupo08', 'M'],
            33 => ['Fenix', 'Cupo09', 'F'],
            34 => ['Fenix', 'Cupo10', 'M'],
            35 => ['Fenix', 'Cupo11', 'F'],
            36 => ['Fenix', 'Cupo12', 'M'],
            37 => ['Fenix', 'Cupo13', 'F'],
            38 => ['Fenix', 'Cupo14', 'M'],
            39 => ['Fenix', 'Cupo15', 'F'],
        ];
    }
}
