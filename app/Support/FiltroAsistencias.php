<?php

namespace App\Support;

use App\Models\Asistencia;
use App\Models\AsistenciaClase;
use App\Models\Disciplina;
use App\Models\Grupo;
use App\Models\GrupoHorario;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * Filtros del historial de asistencias. La pantalla y el PDF usan esta misma clase,
 * de modo que el reporte exportado coincide siempre con lo que se ve en /asistencias.
 */
class FiltroAsistencias
{
    /** Estados de una marca de clase que cuentan como presente. */
    public const ESTADOS_PRESENTE = [
        AsistenciaClase::ESTADO_PUNTUAL,
        AsistenciaClase::ESTADO_TARDE,
        AsistenciaClase::ESTADO_PENDIENTE,
    ];

    public const DIAS = [
        'lunes' => 1, 'martes' => 2, 'miercoles' => 3, 'jueves' => 4,
        'viernes' => 5, 'sabado' => 6, 'domingo' => 7,
    ];

    public const MAXIMO_DIAS = 366;

    public function __construct(
        public string $periodo = 'mes',
        public string $dia = '',
        public string $mes = '',
        public string $fechaDesde = '',
        public string $fechaHasta = '',
        public string $disciplina = '',
        public string $grupo = '',
        public string $franja = '',
        public string $search = '',
        public string $estado = 'todos',
        public string $estadoClase = 'todos',
    ) {}

    /**
     * @param  array<string, mixed>  $datos  parámetros de la URL o propiedades del componente
     */
    public static function desdeArreglo(array $datos): self
    {
        $texto = fn (string $clave, string $porDefecto = '') => is_scalar($datos[$clave] ?? null)
            ? trim((string) $datos[$clave])
            : $porDefecto;

        $filtro = new self(
            periodo: in_array($texto('periodo'), ['dia', 'mes', 'rango'], true) ? $texto('periodo') : 'rango',
            dia: $texto('dia'),
            mes: $texto('mes'),
            fechaDesde: $texto('fechaDesde') ?: $texto('fecha_desde'),
            fechaHasta: $texto('fechaHasta') ?: $texto('fecha_hasta'),
            disciplina: ctype_digit($texto('disciplina')) ? $texto('disciplina') : '',
            grupo: ctype_digit($texto('grupo')) ? $texto('grupo') : '',
            franja: $texto('franja'),
            search: mb_substr($texto('search') ?: $texto('buscar'), 0, 100),
            estado: in_array($texto('estado'), ['en_sala', 'finalizados'], true) ? $texto('estado') : 'todos',
            estadoClase: $texto('estadoClase') !== '' ? $texto('estadoClase') : 'todos',
        );

        return $filtro;
    }

    /** Parámetros para la URL del PDF: los mismos filtros que la pantalla. */
    public function aParametros(): array
    {
        return array_filter([
            'periodo' => $this->periodo,
            'dia' => $this->periodo === 'dia' ? $this->dia : '',
            'mes' => $this->periodo === 'mes' ? $this->mes : '',
            'fechaDesde' => $this->periodo === 'rango' ? $this->fechaDesde : '',
            'fechaHasta' => $this->periodo === 'rango' ? $this->fechaHasta : '',
            'disciplina' => $this->disciplina,
            'grupo' => $this->grupo,
            'franja' => $this->franja,
            'search' => $this->search,
            'estado' => $this->estado !== 'todos' ? $this->estado : '',
            'estadoClase' => $this->estadoClase !== 'todos' ? $this->estadoClase : '',
        ], fn ($valor) => $valor !== '');
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public function rango(): array
    {
        $zona = config('app.timezone');
        $fecha = function (string $valor) use ($zona): ?Carbon {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) !== 1) {
                return null;
            }
            $resultado = Carbon::createFromFormat('!Y-m-d', $valor, $zona);

            return $resultado && $resultado->format('Y-m-d') === $valor ? $resultado : null;
        };

        return match ($this->periodo) {
            'dia' => [$fecha($this->dia), $fecha($this->dia)],
            'mes' => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->mes) === 1
                ? [
                    Carbon::createFromFormat('!Y-m', $this->mes, $zona)->startOfMonth(),
                    Carbon::createFromFormat('!Y-m', $this->mes, $zona)->endOfMonth()->startOfDay(),
                ]
                : [null, null],
            default => [$fecha($this->fechaDesde), $fecha($this->fechaHasta)],
        };
    }

    public function error(): ?string
    {
        [$desde, $hasta] = $this->rango();
        if ($desde && $hasta && $desde->gt($hasta)) {
            return 'La fecha desde no puede ser posterior a la fecha hasta.';
        }
        if ($desde && $hasta && $desde->diffInDays($hasta) > self::MAXIMO_DIAS) {
            return 'El rango máximo de búsqueda para reportes no puede superar 1 año.';
        }

        return null;
    }

    public function descripcionPeriodo(): string
    {
        [$desde, $hasta] = $this->rango();
        $meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

        return match (true) {
            $this->periodo === 'dia' && $desde !== null => 'Día '.$desde->format('d/m/Y').' ('.array_search($desde->dayOfWeekIso, self::DIAS, true).')',
            $this->periodo === 'mes' && $desde !== null => 'Mes de '.$meses[$desde->month].' de '.$desde->year
                .' ('.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y').')',
            $desde !== null && $hasta !== null => 'Del '.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y'),
            $desde !== null => 'Desde el '.$desde->format('d/m/Y'),
            $hasta !== null => 'Hasta el '.$hasta->format('d/m/Y'),
            default => 'Todo el historial',
        };
    }

    /**
     * Descripción legible de los filtros aplicados, para la pantalla y el PDF.
     *
     * @return array<string, string>
     */
    public function descripcionFiltros(): array
    {
        $franja = $this->franjaSeleccionada();

        return array_filter([
            'Período' => $this->descripcionPeriodo(),
            'Disciplina' => $this->disciplina !== '' ? (Disciplina::find($this->disciplina)?->nombre ?? '—') : 'Todas',
            'Grupo' => $this->grupo !== '' ? (Grupo::find($this->grupo)?->nombre ?? '—') : 'Todos',
            'Día y horario' => $franja ? self::etiquetaFranja($franja['dia_iso'], $franja['hora_inicio'], $franja['hora_fin']) : 'Todos',
            'Socio' => $this->search !== '' ? '"'.$this->search.'"' : 'Todos',
            'Permanencia' => match ($this->estado) {
                'en_sala' => 'En sala',
                'finalizados' => 'Completadas',
                default => '',
            },
            'Estado de clase' => $this->estadoClase !== 'todos' ? self::etiquetaEstado($this->estadoClase) : '',
        ], fn ($valor) => $valor !== '');
    }

    public function hayFiltroDeClase(): bool
    {
        return $this->disciplina !== '' || $this->grupo !== '' || $this->franjaSeleccionada() !== null
            || $this->estadoClase !== 'todos';
    }

    /**
     * Historial general de ingresos físicos con su clase vinculada.
     */
    public function permanencias(): Builder
    {
        $consulta = Asistencia::query()
            ->with([
                'socio',
                'asistenciasClases' => fn ($q) => $this->restringirClase($q)->with(['grupo.disciplina', 'franja']),
            ]);
        $this->restringirFechas($consulta, 'asistencias.fecha');
        $this->restringirSocio($consulta);
        if ($this->estado === 'en_sala') {
            $consulta->abierta();
        } elseif ($this->estado === 'finalizados') {
            $consulta->cerrada();
        }
        if ($this->hayFiltroDeClase()) {
            $consulta->whereHas('asistenciasClases', fn ($q) => $this->restringirClase($q));
        }

        return $consulta->orderByDesc('fecha')->orderByDesc('hora_ingreso')->orderByDesc('id');
    }

    /**
     * Marcas de asistencia por clase (presentes, tardanzas, pendientes y ausencias).
     */
    public function clases(): Builder
    {
        $consulta = AsistenciaClase::query()
            ->with(['socio', 'grupo.disciplina', 'marcadoPor', 'franja', 'asistenciaFisica']);
        $this->restringirFechas($consulta, 'asistencias_clases.fecha');
        $this->restringirSocio($consulta);
        $this->restringirClase($consulta);

        return $consulta->orderByDesc('fecha')->orderByDesc('hora_inicio_programada')->orderBy('hora_marcado')->orderBy('id');
    }

    /**
     * Totales diarios y mensuales del historial filtrado y desglose por disciplina,
     * grupo y horario de las marcas de clase.
     *
     * @return array<string, mixed>
     */
    public function resumen(): array
    {
        $filas = $this->permanencias()->setEagerLoads([])->get(['asistencias.id', 'asistencias.fecha', 'asistencias.socio_id']);
        $agrupar = fn (Collection $grupo) => [
            'asistencias' => $grupo->count(),
            'socios' => $grupo->pluck('socio_id')->unique()->count(),
        ];

        $marcas = $this->clases()->setEagerLoads([])->with(['grupo.disciplina', 'franja'])
            ->when($this->estadoClase === 'todos', fn ($q) => $q->whereIn('asistencias_clases.estado', self::ESTADOS_PRESENTE))
            ->get();
        $desglose = $marcas
            ->groupBy(fn (AsistenciaClase $m) => $m->grupo?->disciplina?->nombre ?? 'Sin disciplina')
            ->sortKeys()
            ->map(fn (Collection $deDisciplina) => [
                'total' => $agrupar($deDisciplina),
                'grupos' => $deDisciplina
                    ->groupBy(fn (AsistenciaClase $m) => ($m->grupo?->nombre ?? 'Grupo no registrado').'|'.$this->etiquetaHorarioDeMarca($m))
                    ->sortKeys()
                    ->map(function (Collection $deFranja, string $clave) use ($agrupar) {
                        [$grupo, $horario] = explode('|', $clave, 2);

                        return ['grupo' => $grupo, 'horario' => $horario] + $agrupar($deFranja);
                    })
                    ->values()
                    ->all(),
            ])
            ->all();

        return [
            'total' => $agrupar($filas),
            'por_dia' => $filas->groupBy(fn ($fila) => $fila->fecha->format('Y-m-d'))->sortKeys()
                ->map(fn (Collection $grupo, string $fecha) => ['fecha' => Carbon::parse($fecha)] + $agrupar($grupo))
                ->values()->all(),
            'por_mes' => $filas->groupBy(fn ($fila) => $fila->fecha->format('Y-m'))->sortKeys()
                ->map(fn (Collection $grupo, string $mes) => ['mes' => Carbon::createFromFormat('!Y-m', $mes)] + $agrupar($grupo))
                ->values()->all(),
            'desglose' => $desglose,
            'cupo' => $this->cupoYPresentes($marcas),
        ];
    }

    /**
     * Franjas configuradas en los horarios de los grupos, según disciplina y grupo elegidos.
     *
     * @return array<string, string> clave "diaIso|HH:MM:SS" => «martes 08:00–09:00»
     */
    public function opcionesFranja(): array
    {
        return GrupoHorario::query()
            ->whereHas('grupo', function ($q) {
                $q->when($this->disciplina !== '', fn ($g) => $g->where('disciplina_id', $this->disciplina))
                    ->when($this->grupo !== '', fn ($g) => $g->whereKey($this->grupo));
            })
            ->get(['dia_semana', 'hora_inicio', 'hora_fin'])
            ->map(fn (GrupoHorario $h) => [
                'dia_iso' => self::DIAS[self::normalizarDia($h->dia_semana)] ?? null,
                'hora_inicio' => $h->hora_inicio,
                'hora_fin' => $h->hora_fin,
            ])
            ->filter(fn ($h) => $h['dia_iso'] !== null)
            ->sortBy(fn ($h) => $h['dia_iso'].$h['hora_inicio'])
            ->mapWithKeys(fn ($h) => [
                $h['dia_iso'].'|'.$h['hora_inicio'] => self::etiquetaFranja($h['dia_iso'], $h['hora_inicio'], $h['hora_fin']),
            ])
            ->all();
    }

    /**
     * @return array{dia_iso: int, hora_inicio: string, hora_fin: string}|null
     */
    public function franjaSeleccionada(): ?array
    {
        if (preg_match('/^([1-7])\|(\d{2}:\d{2}:\d{2})$/', $this->franja, $partes) !== 1) {
            return null;
        }
        $horario = GrupoHorario::query()->where('hora_inicio', $partes[2])->get()
            ->first(fn (GrupoHorario $h) => (self::DIAS[self::normalizarDia($h->dia_semana)] ?? null) === (int) $partes[1]);

        return [
            'dia_iso' => (int) $partes[1],
            'hora_inicio' => $partes[2],
            'hora_fin' => $horario?->hora_fin ?? $partes[2],
        ];
    }

    public static function etiquetaFranja(int $diaIso, string $inicio, string $fin): string
    {
        $dia = array_search($diaIso, self::DIAS, true) ?: '';
        $dia = str_replace(['miercoles', 'sabado'], ['miércoles', 'sábado'], $dia);

        return $dia.' '.substr($inicio, 0, 5).'–'.substr($fin, 0, 5);
    }

    public static function etiquetaEstado(?string $estado): string
    {
        return match ($estado) {
            AsistenciaClase::ESTADO_PUNTUAL => 'Presente · puntual',
            AsistenciaClase::ESTADO_TARDE => 'Presente · tarde',
            AsistenciaClase::ESTADO_PENDIENTE => 'Presente · tardanza sin determinar',
            AsistenciaClase::ESTADO_AUSENCIA_CONFIRMADA => 'Ausencia confirmada',
            'ausente_justificado' => 'Ausencia justificada',
            'cancelado' => 'Cancelada',
            null, '' => '—',
            default => ucfirst(str_replace('_', ' ', $estado)),
        };
    }

    public function etiquetaHorarioDeMarca(AsistenciaClase $marca): string
    {
        if ($marca->hora_inicio_programada === null) {
            return 'Horario no registrado';
        }

        return self::etiquetaFranja(
            $marca->franja?->dia_iso ?? $marca->fecha->dayOfWeekIso,
            $marca->hora_inicio_programada,
            $marca->hora_fin_programada ?? $marca->hora_inicio_programada
        );
    }

    /**
     * Restricción de clase: disciplina, grupo, día y horario y estado de la marca.
     */
    public function restringirClase(Builder|Relation $consulta): Builder|Relation
    {
        $franja = $this->franjaSeleccionada();

        return $consulta
            ->when($this->grupo !== '', fn ($q) => $q->where('asistencias_clases.grupo_id', $this->grupo))
            ->when($this->disciplina !== '', fn ($q) => $q->whereHas('grupo', fn ($g) => $g->where('disciplina_id', $this->disciplina)))
            ->when($franja !== null, fn ($q) => $q
                ->where('asistencias_clases.hora_inicio_programada', $franja['hora_inicio'])
                ->whereHas('franja', fn ($f) => $f->where('clase_franjas.dia_iso', $franja['dia_iso'])))
            ->when($this->estadoClase !== 'todos', fn ($q) => $q->where('asistencias_clases.estado', $this->estadoClase));
    }

    private function restringirFechas(Builder $consulta, string $columna): void
    {
        [$desde, $hasta] = $this->rango();
        if ($desde) {
            $consulta->whereDate($columna, '>=', $desde->toDateString());
        }
        if ($hasta) {
            $consulta->whereDate($columna, '<=', $hasta->toDateString());
        }
    }

    /**
     * Cada palabra debe coincidir con el nombre, el apellido o el DNI (con o sin puntos).
     */
    private function restringirSocio(Builder $consulta): void
    {
        $terminos = preg_split('/[\s,]+/u', $this->search, -1, PREG_SPLIT_NO_EMPTY);
        if ($terminos === []) {
            return;
        }
        $consulta->whereHas('socio', function ($q) use ($terminos) {
            foreach ($terminos as $termino) {
                $dni = preg_replace('/\D/', '', $termino);
                $q->where(function ($t) use ($termino, $dni) {
                    $t->where('nombre', 'like', '%'.$termino.'%')
                        ->orWhere('apellido', 'like', '%'.$termino.'%');
                    if ($dni !== '') {
                        $t->orWhere('dni', 'like', '%'.$dni.'%');
                    }
                });
            }
        });
    }

    /**
     * Con un grupo elegido, el cupo (inscripciones confirmadas) se informa aparte de
     * los presentes de las clases filtradas: son dos números distintos.
     */
    private function cupoYPresentes(Collection $marcas): ?array
    {
        if ($this->grupo === '') {
            return null;
        }
        $grupo = Grupo::with('disciplina')->find($this->grupo);
        if (! $grupo) {
            return null;
        }
        $presentes = $marcas->where('grupo_id', $grupo->id)
            ->whereIn('estado', self::ESTADOS_PRESENTE);

        return [
            'grupo' => ($grupo->disciplina?->nombre ?? '').' · '.$grupo->nombre,
            'inscriptos' => $grupo->alumnosInscriptosCount(),
            'cupo' => $grupo->limiteCupo(),
            'presentes' => $presentes->pluck('socio_id')->unique()->count(),
            'clases' => $presentes->map(fn ($m) => $m->fecha->format('Y-m-d').$m->hora_inicio_programada)->unique()->count(),
        ];
    }

    private static function normalizarDia(string $dia): string
    {
        return strtr(mb_strtolower(trim($dia)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
    }
}
