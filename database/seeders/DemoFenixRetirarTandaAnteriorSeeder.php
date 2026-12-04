<?php

namespace Database\Seeders;

use App\Models\Auditoria;
use App\Models\Socio;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoFenixRetirarTandaAnteriorSeeder extends Seeder
{
    public function run(): void
    {
        DemoFenixDefensaSeeder::confirmarBase();
        $total = DB::transaction(function (): int {
            $duena = DemoFenixDefensaSeeder::bloquearCarga();
            $socios = self::candidatos();
            foreach ($socios as $socio) {
                $codigo = (int) substr($socio->dni, 2);
                if (! in_array($codigo, range(1, 39), true)
                    || $socio->dni !== sprintf('99%06d', $codigo)
                    || $socio->correo !== sprintf('demo%04d@example.test', $codigo)) {
                    throw new RuntimeException("Conflicto en identificador de la tanda anterior: {$socio->dni}. No se retiró ningún socio.");
                }
            }

            if ($socios->isNotEmpty()) {
                // Las claves foráneas retiran las dependencias del socio y preservan el catálogo y la auditoría.
                Socio::whereKey($socios->modelKeys())->delete();
                Auditoria::registrar('sistema', 'demo_fenix_tanda_anterior_retirada', datosDespues: [
                    'cantidad' => $socios->count(),
                ], userId: $duena->id);
            }

            return $socios->count();
        });

        $this->command?->info("Socios de la tanda anterior retirados: $total.");
    }

    public static function verificarSinTandaAnterior(): void
    {
        if (self::candidatos()->isNotEmpty()) {
            throw new RuntimeException('Hay identificadores de la tanda anterior. Revisalos y ejecutá por separado DemoFenixRetirarTandaAnteriorSeeder.');
        }
    }

    private static function candidatos(): Collection
    {
        $codigos = range(1, 39);

        return Socio::whereIn('dni', array_map(fn (int $codigo) => sprintf('99%06d', $codigo), $codigos))
            ->orWhereIn('correo', array_map(fn (int $codigo) => sprintf('demo%04d@example.test', $codigo), $codigos))
            ->orderBy('id')->lockForUpdate()->get();
    }
}
