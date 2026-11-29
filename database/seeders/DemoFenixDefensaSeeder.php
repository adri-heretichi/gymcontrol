<?php

namespace Database\Seeders;

use App\Models\AptoFisico;
use App\Models\Auditoria;
use App\Models\Pago;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/** Carga una sola vez los escenarios ficticios en la base local. */
class DemoFenixDefensaSeeder extends DemoFenixBaseSeeder
{
    private const ACCION_CARGA = 'demo_fenix_carga_completada';

    private bool $cargando = false;

    private array $archivos = [];

    public function run(): void
    {
        $this->verificarEntorno();
        $duena = $this->duena();
        $this->recepcion();
        $this->archivos = [];

        try {
            $cargada = DB::transaction(function () use ($duena): bool {
                // Serializa ejecuciones de la carga aunque todavía no exista su registro de auditoría.
                User::query()->lockForUpdate()->findOrFail($duena->id);

                if ($this->yaCargada()) {
                    return false;
                }

                $this->verificarIdentificadores();
                $this->call(DisciplinaSeeder::class);

                $this->cargando = true;
                try {
                    $this->callWith([
                        DemoFenixGruposSeeder::class,
                        DemoFenixSociosSeeder::class,
                        DemoFenixInscripcionesSeeder::class,
                        DemoFenixPagosSeeder::class,
                        DemoFenixDecisionesMedicasSeeder::class,
                        DemoFenixCertificadosSeeder::class,
                        DemoFenixCredencialesSeeder::class,
                        DemoFenixVencimientosSeeder::class,
                        DemoFenixVerificarSeeder::class,
                    ], ['carga' => $this]);
                } finally {
                    $this->cargando = false;
                }

                Auditoria::registrar('sistema', self::ACCION_CARGA, userId: $duena->id);

                return true;
            });
        } catch (Throwable $exception) {
            if ($this->archivos !== []) {
                // Un error de una notificación posterior al commit no invalida los certificados guardados.
                $guardados = AptoFisico::query()->useWritePdo()
                    ->whereIn('archivo', $this->archivos)->pluck('archivo')->all();
                Storage::disk('local')->delete(array_diff($this->archivos, $guardados));
            }

            throw $exception;
        }

        $this->command?->info($cargada
            ? 'Datos de exposición cargados. S40 queda disponible para el alta en vivo.'
            : 'La exposición Fénix ya fue cargada. Se conservó el estado actual de la práctica.');
    }

    public function verificarEtapa(): void
    {
        if (! $this->cargando) {
            throw new RuntimeException('Ejecutá la carga completa con php artisan db:seed --class=DemoFenixDefensaSeeder.');
        }
    }

    public function registrarArchivo(string $archivo): void
    {
        $this->archivos[] = $archivo;
    }

    private function yaCargada(): bool
    {
        if (Auditoria::where('tipo_evento', 'sistema')->where('accion', self::ACCION_CARGA)->exists()) {
            return true;
        }

        // La versión anterior no escribía una marca final. Sus 22 cobros quedaron en la auditoría inmutable.
        $referencias = Auditoria::where('accion', 'pago_creado')
            ->where('auditable_type', Pago::class)
            ->where('datos_despues->referencia', 'like', 'DEMO-FENIX-%')
            ->pluck('datos_despues')
            ->map(fn (array $datos) => $datos['referencia']);

        foreach (array_keys(self::INSCRIPCIONES_PAGAS) as $codigo) {
            $patron = '/^DEMO-FENIX-'.$this->dniDemo($codigo).'-[1-9][0-9]*$/D';
            if (! $referencias->contains(fn (string $referencia) => preg_match($patron, $referencia) === 1)) {
                return false;
            }
        }

        return true;
    }

    private function verificarIdentificadores(): void
    {
        $codigos = [...array_keys($this->personas()), 40];
        $ocupados = [
            'DNI' => Socio::whereIn('dni', array_map($this->dniDemo(...), $codigos))
                ->lockForUpdate()->pluck('dni'),
            'correo' => Socio::whereIn('correo', array_map($this->correoDemo(...), $codigos))
                ->lockForUpdate()->pluck('correo'),
            'grupo' => $this->gruposDemo()->lockForUpdate()->pluck('nombre'),
        ];
        $conflictos = [];
        foreach ($ocupados as $campo => $valores) {
            if ($valores->isNotEmpty()) {
                $conflictos[] = $campo.' '.$valores->unique()->implode(', ');
            }
        }

        if ($conflictos !== []) {
            throw new RuntimeException('Identificadores reservados ocupados: '.implode(' | ', $conflictos).'.');
        }
    }
}
