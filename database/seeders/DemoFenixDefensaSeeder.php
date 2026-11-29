<?php

namespace Database\Seeders;

use App\Models\AptoFisico;
use App\Models\Disciplina;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Pago;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Carga los escenarios ficticios en la base de la exposición.
 */
class DemoFenixDefensaSeeder extends DemoFenixBaseSeeder
{
    public function run(): void
    {
        $this->verificarEntorno();
        $duena = $this->duena();
        $this->recepcion();

        $archivos = [];

        try {
            DB::transaction(function () use ($duena, &$archivos): void {
                User::query()->lockForUpdate()->findOrFail($duena->id);

                if (User::count() !== 2
                    || Grupo::query()->exists() || Socio::query()->exists()
                    || Inscripcion::query()->exists() || Pago::query()->exists()
                    || AptoFisico::query()->exists()) {
                    throw new RuntimeException('La carga requiere una base de exposición sin datos operativos y con las dos cuentas originales.');
                }

                $this->call(DisciplinaSeeder::class);
                if (Disciplina::count() !== 4) {
                    throw new RuntimeException('El catálogo debe contener las cuatro disciplinas de Fénix.');
                }

                try {
                    $this->call([
                        DemoFenixGruposSeeder::class,
                        DemoFenixSociosSeeder::class,
                        DemoFenixInscripcionesSeeder::class,
                        DemoFenixPagosSeeder::class,
                        DemoFenixDecisionesMedicasSeeder::class,
                        DemoFenixCertificadosSeeder::class,
                        DemoFenixCredencialesSeeder::class,
                        DemoFenixVencimientosSeeder::class,
                        DemoFenixVerificarSeeder::class,
                    ]);
                } finally {
                    $archivos = AptoFisico::query()->whereNotNull('archivo')->pluck('archivo')->all();
                }
            });
        } catch (Throwable $exception) {
            if ($archivos !== []) {
                Storage::disk('local')->delete($archivos);
            }

            throw $exception;
        }

        $this->command?->info('Datos de exposición cargados. S40 queda disponible para el alta en vivo.');
    }
}
