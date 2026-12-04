<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $expresion = $this->duracion();
        $conflictos = DB::table('asistencias')
            ->whereRaw("(tiempo_permanencia IS NOT NULL AND (($expresion) IS NULL OR tiempo_permanencia <> ($expresion)))
                OR ({$this->segundos()}) < 0 AND cierre_automatico_at IS NULL")
            ->orderBy('id')->limit(20)->pluck('id');

        if ($conflictos->isNotEmpty()) {
            throw new RuntimeException('Revisar duraciones contradictorias sin modificar. IDs de asistencias de ejemplo: '.$conflictos->implode(', '));
        }

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE asistencias DROP COLUMN tiempo_permanencia,
                ADD COLUMN tiempo_permanencia INTEGER GENERATED ALWAYS AS ($expresion) VIRTUAL");

            return;
        }

        $tipo = $driver === 'pgsql' ? 'STORED' : 'VIRTUAL';
        DB::statement('ALTER TABLE asistencias DROP COLUMN tiempo_permanencia');
        DB::statement("ALTER TABLE asistencias ADD COLUMN tiempo_permanencia INTEGER GENERATED ALWAYS AS ($expresion) $tipo");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE asistencias ADD COLUMN duracion_revertida INTEGER NULL');
        DB::statement('UPDATE asistencias SET duracion_revertida = tiempo_permanencia');
        DB::statement('ALTER TABLE asistencias DROP COLUMN tiempo_permanencia');
        DB::statement('ALTER TABLE asistencias RENAME COLUMN duracion_revertida TO tiempo_permanencia');
    }

    private function duracion(): string
    {
        $segundos = $this->segundos();
        $minutos = DB::getDriverName() === 'sqlite'
            ? "CAST(($segundos) / 60 AS INTEGER)"
            : "FLOOR(($segundos) / 60.0)";

        return "CASE WHEN cierre_automatico_at IS NULL AND hora_salida IS NOT NULL
            THEN $minutos ELSE NULL END";
    }

    private function segundos(): string
    {
        // La fecha de ingreso es el día de salida implícito en los registros antiguos del mismo día.
        return match (DB::getDriverName()) {
            'sqlite' => "(CAST(strftime('%s', date(COALESCE(fecha_salida, fecha)) || ' ' || hora_salida) AS INTEGER)
                - CAST(strftime('%s', date(fecha) || ' ' || hora_ingreso) AS INTEGER))",
            'pgsql' => 'EXTRACT(EPOCH FROM ((COALESCE(fecha_salida, fecha) + hora_salida) - (fecha + hora_ingreso)))',
            'mysql', 'mariadb' => 'TIMESTAMPDIFF(SECOND, TIMESTAMP(fecha, hora_ingreso),
                TIMESTAMP(COALESCE(fecha_salida, fecha), hora_salida))',
            default => throw new RuntimeException('Motor no soportado para calcular permanencias.'),
        };
    }
};
