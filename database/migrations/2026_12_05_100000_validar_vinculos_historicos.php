<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $conflictos = DB::table('asistencias_clases as clase')
            ->leftJoin('asistencias as fisica', 'fisica.id', '=', 'clase.asistencia_id')
            ->leftJoin('inscripciones as inscripcion', 'inscripcion.id', '=', 'clase.inscripcion_id')
            ->where(fn ($q) => $q
                ->whereColumn('clase.socio_id', '!=', 'fisica.socio_id')
                ->orWhereColumn('clase.socio_id', '!=', 'inscripcion.socio_id')
                ->orWhereColumn('clase.grupo_id', '!=', 'inscripcion.grupo_id'))
            ->orderBy('clase.id')->limit(20)->pluck('clase.id');

        if ($conflictos->isNotEmpty()) {
            throw new RuntimeException('Revisar vínculos históricos de asistencias_clases. IDs de ejemplo: '.$conflictos->implode(', '));
        }

        $bloqueo = match (DB::getDriverName()) {
            'sqlite' => '',
            'pgsql' => ' FOR SHARE',
            default => ' FOR UPDATE',
        };
        $permanencia = "NEW.asistencia_id IS NOT NULL AND NOT EXISTS (
            SELECT 1 FROM asistencias WHERE id = NEW.asistencia_id AND socio_id = NEW.socio_id{$bloqueo}
        )";
        $inscripcion = "NEW.inscripcion_id IS NOT NULL AND NOT EXISTS (
            SELECT 1 FROM inscripciones WHERE id = NEW.inscripcion_id
                AND socio_id = NEW.socio_id AND grupo_id = NEW.grupo_id{$bloqueo}
        )";

        // La baja del padre sigue quitando solamente el vínculo opcional mediante SET NULL.
        $this->proteger('clases_vinculo_alta', 'asistencias_clases', 'INSERT', "($permanencia) OR ($inscripcion)");
        $this->proteger('clases_vinculo_edicion', 'asistencias_clases', 'UPDATE', "($permanencia) OR ($inscripcion)");
        $this->proteger('permanencia_identidad_clase', 'asistencias', 'UPDATE',
            "NEW.socio_id <> OLD.socio_id AND EXISTS (
                SELECT 1 FROM asistencias_clases WHERE asistencia_id = OLD.id{$bloqueo}
            )");
        $this->proteger('inscripcion_identidad_clase', 'inscripciones', 'UPDATE',
            "(NEW.socio_id <> OLD.socio_id OR NEW.grupo_id <> OLD.grupo_id) AND EXISTS (
                SELECT 1 FROM asistencias_clases WHERE inscripcion_id = OLD.id{$bloqueo}
            )");
        // Una solicitud guarda una instantánea validada al crearla. Puede conservarse al desvincularla.
        $this->proteger('solicitud_origen_alta', 'solicitudes', 'INSERT', $inscripcion);
        $this->proteger('solicitud_origen_inmutable', 'solicitudes', 'UPDATE', "
            NEW.socio_id <> OLD.socio_id
            OR (NEW.grupo_id IS NOT NULL AND (OLD.grupo_id IS NULL OR NEW.grupo_id <> OLD.grupo_id))
            OR (NEW.inscripcion_id IS NOT NULL AND (OLD.inscripcion_id IS NULL OR NEW.inscripcion_id <> OLD.inscripcion_id))
        ");
    }

    public function down(): void
    {
        foreach ([
            'clases_vinculo_alta' => 'asistencias_clases',
            'clases_vinculo_edicion' => 'asistencias_clases',
            'permanencia_identidad_clase' => 'asistencias',
            'inscripcion_identidad_clase' => 'inscripciones',
            'solicitud_origen_alta' => 'solicitudes',
            'solicitud_origen_inmutable' => 'solicitudes',
        ] as $nombre => $tabla) {
            if (DB::getDriverName() === 'pgsql') {
                DB::unprepared("DROP TRIGGER IF EXISTS $nombre ON $tabla");
                DB::unprepared("DROP FUNCTION IF EXISTS {$nombre}_validar()");
            } else {
                DB::unprepared("DROP TRIGGER IF EXISTS $nombre");
            }
        }
    }

    private function proteger(string $nombre, string $tabla, string $operacion, string $condicion): void
    {
        $mensaje = "Vinculo historico invalido: $nombre";
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER $nombre BEFORE $operacion ON $tabla
                FOR EACH ROW WHEN ($condicion) BEGIN SELECT RAISE(ABORT, '$mensaje'); END");

            return;
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared("CREATE OR REPLACE FUNCTION {$nombre}_validar() RETURNS trigger AS \$\$
                BEGIN
                    IF ($condicion) THEN RAISE EXCEPTION '$mensaje' USING ERRCODE = '23514'; END IF;
                    RETURN NEW;
                END;
                \$\$ LANGUAGE plpgsql");
            DB::unprepared("DROP TRIGGER IF EXISTS $nombre ON $tabla");
            DB::unprepared("CREATE TRIGGER $nombre BEFORE $operacion ON $tabla
                FOR EACH ROW EXECUTE FUNCTION {$nombre}_validar()");

            return;
        }

        DB::unprepared("DROP TRIGGER IF EXISTS $nombre");
        DB::unprepared("CREATE TRIGGER $nombre BEFORE $operacion ON $tabla
            FOR EACH ROW BEGIN
                IF ($condicion) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '$mensaje'; END IF;
            END");
    }
};
