<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PROTECCIONES_ANTERIORES = [
        'clases_vinculo_alta' => 'asistencias_clases',
        'clases_vinculo_edicion' => 'asistencias_clases',
        'permanencia_identidad_clase' => 'asistencias',
        'inscripcion_identidad_clase' => 'inscripciones',
    ];

    public function up(): void
    {
        $dia = $this->dia('fecha');
        $conflictos = DB::table('asistencias_clases')
            ->whereNotNull('hora_inicio_programada')->whereNotNull('hora_fin_programada')
            ->select('grupo_id', 'hora_inicio_programada')->selectRaw("$dia AS dia_iso")
            ->groupBy('grupo_id', 'hora_inicio_programada')->groupByRaw($dia)
            ->havingRaw('COUNT(DISTINCT hora_fin_programada) > 1')->limit(20)->get();
        if ($conflictos->isNotEmpty()) {
            throw new RuntimeException('Horarios históricos incompatibles con la regla fija (grupo, día ISO, inicio): '.$conflictos->toJson());
        }

        Schema::create('clase_franjas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grupo_id')->constrained('grupos')->cascadeOnDelete();
            $table->unsignedTinyInteger('dia_iso');
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->unique(['grupo_id', 'dia_iso', 'hora_inicio']);
        });
        foreach (['horarios' => ['franja_id', 'clase_franjas'], 'permanencias' => ['asistencia_id', 'asistencias'], 'inscripciones' => ['inscripcion_id', 'inscripciones']] as $tipo => [$columna, $tabla]) {
            Schema::create('clase_'.$tipo, function (Blueprint $table) use ($columna, $tabla) {
                $table->foreignId('clase_id')->primary()->constrained('asistencias_clases')->cascadeOnDelete();
                $fk = $table->foreignId($columna)->constrained($tabla);
                if ($columna === 'franja_id') {
                    $fk->restrictOnDelete();
                } else {
                    $fk->cascadeOnDelete();
                }
            });
        }
        Schema::table('asistencias_clases', function (Blueprint $table) {
            $table->time('hora_fin_heredada')->nullable();
        });
        DB::table('clase_franjas')->insertUsing(['grupo_id', 'dia_iso', 'hora_inicio', 'hora_fin'],
            DB::table('asistencias_clases')->whereNotNull('hora_inicio_programada')->whereNotNull('hora_fin_programada')
                ->select('grupo_id')->selectRaw("$dia, hora_inicio_programada, hora_fin_programada")->distinct());
        DB::table('clase_horarios')->insertUsing(['clase_id', 'franja_id'],
            DB::table('asistencias_clases as c')->join('clase_franjas as f', function ($join) {
                $join->on('f.grupo_id', '=', 'c.grupo_id')->on('f.hora_inicio', '=', 'c.hora_inicio_programada')
                    ->whereRaw('f.dia_iso = '.$this->dia('c.fecha'));
            })->whereNotNull('c.hora_fin_programada')->select('c.id', 'f.id'));
        foreach (['permanencias' => 'asistencia_id', 'inscripciones' => 'inscripcion_id'] as $tipo => $columna) {
            DB::table('clase_'.$tipo)->insertUsing(['clase_id', $columna],
                DB::table('asistencias_clases')->whereNotNull($columna)->select('id', $columna));
        }
        DB::table('asistencias_clases')->whereNull('hora_inicio_programada')->whereNotNull('hora_fin_programada')
            ->update(['hora_fin_heredada' => DB::raw('hora_fin_programada')]);

        $originales = DB::table('asistencias_clases');
        $vinculos = [
            'clase_permanencias' => (clone $originales)->whereNotNull('asistencia_id')->count(),
            'clase_inscripciones' => (clone $originales)->whereNotNull('inscripcion_id')->count(),
            'clase_horarios' => (clone $originales)->whereNotNull('hora_inicio_programada')->whereNotNull('hora_fin_programada')->count(),
        ];
        foreach ($vinculos as $tabla => $cantidad) {
            if (DB::table($tabla)->count() !== $cantidad) {
                throw new RuntimeException("La reconstrucción perdió vínculos en $tabla. Se conservaron las columnas originales.");
            }
        }

        foreach (self::PROTECCIONES_ANTERIORES as $nombre => $tabla) {
            $this->quitar($nombre, $tabla);
        }
        Schema::table('asistencias_clases', function (Blueprint $table) {
            $table->dropForeign(['asistencia_id']);
            $table->dropForeign(['inscripcion_id']);
        });
        Schema::table('asistencias_clases', function (Blueprint $table) {
            $table->dropColumn(['asistencia_id', 'inscripcion_id', 'hora_fin_programada']);
        });

        $this->proteger();
        DB::statement('CREATE VIEW asistencias_clases_reconstruidas AS
            SELECT c.id, p.asistencia_id, c.socio_id, i.inscripcion_id, c.grupo_id, c.fecha,
                c.hora_inicio_programada, COALESCE(f.hora_fin, c.hora_fin_heredada) AS hora_fin_programada,
                c.hora_marcado, c.estado, c.marcado_por, c.origen_registro, c.observaciones, c.created_at, c.updated_at
            FROM asistencias_clases c
            LEFT JOIN clase_permanencias p ON p.clase_id = c.id
            LEFT JOIN clase_inscripciones i ON i.clase_id = c.id
            LEFT JOIN clase_horarios h ON h.clase_id = c.id
            LEFT JOIN clase_franjas f ON f.id = h.franja_id');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW asistencias_clases_reconstruidas');
        foreach ($this->reglas() as $nombre => [$tabla, $evento, $condicion]) {
            $this->quitar($nombre, $tabla);
        }
        Schema::table('asistencias_clases', function (Blueprint $table) {
            $table->foreignId('asistencia_id')->nullable()->constrained('asistencias')->nullOnDelete();
            $table->foreignId('inscripcion_id')->nullable()->constrained('inscripciones')->nullOnDelete();
            $table->time('hora_fin_programada')->nullable();
        });
        DB::statement('UPDATE asistencias_clases SET
            asistencia_id = (SELECT p.asistencia_id FROM clase_permanencias p WHERE p.clase_id = asistencias_clases.id),
            inscripcion_id = (SELECT i.inscripcion_id FROM clase_inscripciones i WHERE i.clase_id = asistencias_clases.id),
            hora_fin_programada = COALESCE((SELECT f.hora_fin FROM clase_horarios h JOIN clase_franjas f ON f.id = h.franja_id
                WHERE h.clase_id = asistencias_clases.id), hora_fin_heredada)');
        foreach (['clase_horarios', 'clase_permanencias', 'clase_inscripciones', 'clase_franjas'] as $tabla) {
            Schema::drop($tabla);
        }
        Schema::table('asistencias_clases', fn (Blueprint $table) => $table->dropColumn('hora_fin_heredada'));
        $anterior = require __DIR__.'/2026_12_05_100000_validar_vinculos_historicos.php';
        $anterior->down();
        $anterior->up();
    }

    private function dia(string $columna): string
    {
        return match (DB::getDriverName()) {
            'sqlite' => "((CAST(strftime('%w', $columna) AS INTEGER) + 6) % 7 + 1)",
            'pgsql' => "EXTRACT(ISODOW FROM $columna)",
            default => "(WEEKDAY($columna) + 1)",
        };
    }

    private function reglas(): array
    {
        $lock = match (DB::getDriverName()) {
            'sqlite' => '',
            'pgsql' => ' FOR SHARE',
            default => ' FOR UPDATE',
        };
        $reglas = [];
        $padres = [
            'permanencias' => ['asistencias', 'asistencia_id', 'p.socio_id = c.socio_id'],
            'inscripciones' => ['inscripciones', 'inscripcion_id', 'p.socio_id = c.socio_id AND p.grupo_id = c.grupo_id'],
            'horarios' => ['clase_franjas', 'franja_id', 'p.grupo_id = c.grupo_id AND p.hora_inicio = c.hora_inicio_programada AND p.dia_iso = '.$this->dia('c.fecha')],
        ];
        foreach ($padres as $tipo => [$tabla, $columna, $regla]) {
            foreach (['INSERT' => 'alta', 'UPDATE' => 'edicion'] as $evento => $accion) {
                $reglas["clase_{$tipo}_$accion"] = ['clase_'.$tipo, $evento,
                    "NOT EXISTS (SELECT 1 FROM asistencias_clases c JOIN $tabla p ON p.id = NEW.$columna
                        WHERE c.id = NEW.clase_id AND $regla$lock)"];
            }
        }
        $reglas['clase_identidad_fija'] = ['asistencias_clases', 'UPDATE',
            'NEW.socio_id <> OLD.socio_id OR NEW.grupo_id <> OLD.grupo_id OR NEW.fecha <> OLD.fecha
                OR NEW.hora_inicio_programada <> OLD.hora_inicio_programada
                OR (NEW.hora_inicio_programada IS NULL) <> (OLD.hora_inicio_programada IS NULL)'];
        $reglas['clase_franja_fija'] = ['clase_franjas', 'UPDATE',
            'NEW.grupo_id <> OLD.grupo_id OR NEW.dia_iso <> OLD.dia_iso OR NEW.hora_inicio <> OLD.hora_inicio OR NEW.hora_fin <> OLD.hora_fin'];
        foreach (['INSERT' => 'alta', 'UPDATE' => 'edicion'] as $evento => $accion) {
            $reglas["clase_fin_heredado_$accion"] = ['asistencias_clases', $evento,
                'NEW.hora_inicio_programada IS NOT NULL AND NEW.hora_fin_heredada IS NOT NULL'];
        }
        $reglas['clase_padre_permanencia'] = ['asistencias', 'UPDATE',
            "NEW.socio_id <> OLD.socio_id AND EXISTS (SELECT 1 FROM clase_permanencias WHERE asistencia_id = OLD.id$lock)"];
        $reglas['clase_padre_inscripcion'] = ['inscripciones', 'UPDATE',
            "(NEW.socio_id <> OLD.socio_id OR NEW.grupo_id <> OLD.grupo_id)
                AND EXISTS (SELECT 1 FROM clase_inscripciones WHERE inscripcion_id = OLD.id$lock)"];

        return $reglas;
    }

    private function proteger(): void
    {
        foreach ($this->reglas() as $nombre => [$tabla, $evento, $condicion]) {
            $mensaje = "Vinculo historico invalido: $nombre";
            if (DB::getDriverName() === 'sqlite') {
                DB::unprepared("CREATE TRIGGER $nombre BEFORE $evento ON $tabla
                    FOR EACH ROW WHEN ($condicion) BEGIN SELECT RAISE(ABORT, '$mensaje'); END");
            } elseif (DB::getDriverName() === 'pgsql') {
                DB::unprepared("CREATE FUNCTION {$nombre}_validar() RETURNS trigger AS \$\$
                    BEGIN IF ($condicion) THEN RAISE EXCEPTION '$mensaje' USING ERRCODE = '23514'; END IF;
                    RETURN NEW; END; \$\$ LANGUAGE plpgsql");
                DB::unprepared("CREATE TRIGGER $nombre BEFORE $evento ON $tabla
                    FOR EACH ROW EXECUTE FUNCTION {$nombre}_validar()");
            } else {
                DB::unprepared("CREATE TRIGGER $nombre BEFORE $evento ON $tabla
                    FOR EACH ROW BEGIN IF ($condicion) THEN SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = '$mensaje'; END IF; END");
            }
        }
    }

    private function quitar(string $nombre, string $tabla): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared("DROP TRIGGER IF EXISTS $nombre ON $tabla");
            DB::unprepared("DROP FUNCTION IF EXISTS {$nombre}_validar()");
        } else {
            DB::unprepared("DROP TRIGGER IF EXISTS $nombre");
        }
    }
};
