<?php

namespace App\Livewire\Asistencias;

use App\Support\ReglasCorreccion;
use App\Livewire\Concerns\SyncsGymState;
use App\Models\Asistencia;
use App\Models\AsistenciaClase;
use App\Models\Disciplina;
use App\Models\Grupo;
use App\Services\AsistenciaClaseService;
use App\Services\ControlAccesoService;
use App\Services\SolicitudService;
use App\Support\FiltroAsistencias;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

class ListarAsistencias extends Component
{
    use SyncsGymState;

    protected array $gymSyncResources = ['access', 'members', 'groups', 'requests', 'clock'];

    use WithPagination;

    // Filtros: los mismos que usa el PDF (App\Support\FiltroAsistencias).
    public $search = '';

    /** dia | mes | rango */
    public string $periodo = 'mes';

    public string $dia = '';

    public string $mes = '';

    public $fechaDesde = '';

    public $fechaHasta = '';

    public string $disciplina = '';

    public string $grupo = '';

    /** "diaIso|HH:MM:SS", por ejemplo "2|08:00:00" para martes 08:00–09:00. */
    public string $franja = '';

    public $estado = 'todos'; // 'todos', 'en_sala', 'finalizados'

    public string $estadoClase = 'todos';

    // Propiedades para modal de edición (Solo Admin)
    public $showEditModal = false;

    public $editingId = null;

    public $fecha = '';

    public $hora_ingreso = '';

    public $fecha_salida = '';

    public $hora_salida = '';

    public $socioNombre = '';

    /** Datos de solo lectura del registro que se está corrigiendo o cuya corrección se solicita. */
    public array $registroSeleccionado = [];

    public bool $showClassEditModal = false;

    /** Motivo obligatorio de las correcciones directas (igual que en las solicitudes). */
    public string $motivoCorreccion = '';

    /** Registros de más de 30 días: confirmación extra antes de corregir. */
    public bool $correccionRequiereConfirmacion = false;

    public bool $confirmoCorreccionAntigua = false;

    public ?int $editingClassId = null;

    public string $classAttendanceStatus = AsistenciaClaseService::ESTADO_PUNTUAL;

    public ?string $classAttendanceTime = null;

    public ?int $grupoClaseSeleccionado = null;

    public ?int $grupoAusenciaSeleccionado = null;

    public string $horaInicioAusencia = '';

    public string $mensajeClase = '';

    public string $mensajeCorreccion = '';

    public string $tipoCorreccion = '';

    public ?int $registroCorreccionId = null;

    public string $descripcionCorreccion = '';

    // Propiedades para la consulta del clima
    public $temperatura;

    public $humedad;

    public $viento;

    public $iconoClima;

    public $descripcionClima;

    public $climaCargado = false;

    protected $queryString = [
        'search' => ['except' => ''],
        'periodo' => ['except' => 'mes'],
        'dia' => ['except' => ''],
        'mes' => ['except' => ''],
        'fechaDesde' => ['except' => ''],
        'fechaHasta' => ['except' => ''],
        'disciplina' => ['except' => ''],
        'grupo' => ['except' => ''],
        'franja' => ['except' => ''],
        'estado' => ['except' => 'todos'],
        'estadoClase' => ['except' => 'todos'],
    ];

    /**
     * Cualquier cambio de filtro vuelve a la primera página de ambos listados.
     */
    public function updating($propiedad): void
    {
        if (in_array($propiedad, ['search', 'periodo', 'dia', 'mes', 'fechaDesde', 'fechaHasta', 'disciplina', 'grupo', 'franja', 'estado', 'estadoClase'], true)) {
            $this->resetPage();
            $this->resetPage('clasesPage');
        }
    }

    public function updatedDia(): void
    {
        $this->periodo = 'dia';
    }

    public function updatedMes(): void
    {
        $this->periodo = 'mes';
    }

    public function updatedFechaDesde(): void
    {
        $this->periodo = 'rango';
    }

    public function updatedFechaHasta(): void
    {
        $this->periodo = 'rango';
    }

    public function updatedDisciplina(): void
    {
        $this->grupo = '';
        $this->franja = '';
    }

    public function updatedGrupo(): void
    {
        if ($this->franja !== '' && ! array_key_exists($this->franja, $this->filtro()->opcionesFranja())) {
            $this->franja = '';
        }
    }

    public function limpiarFiltros(): void
    {
        $this->reset(['search', 'dia', 'fechaDesde', 'fechaHasta', 'disciplina', 'grupo', 'franja', 'estado', 'estadoClase']);
        $hoy = Carbon::now(config('app.timezone'));
        $this->periodo = 'mes';
        $this->mes = $hoy->format('Y-m');
        $this->dia = $hoy->format('Y-m-d');
        $this->resetPage();
        $this->resetPage('clasesPage');
    }

    public function filtro(): FiltroAsistencias
    {
        return new FiltroAsistencias(
            periodo: in_array($this->periodo, ['dia', 'mes', 'rango'], true) ? $this->periodo : 'mes',
            dia: (string) $this->dia,
            mes: (string) $this->mes,
            fechaDesde: (string) $this->fechaDesde,
            fechaHasta: (string) $this->fechaHasta,
            disciplina: ctype_digit((string) $this->disciplina) ? (string) $this->disciplina : '',
            grupo: ctype_digit((string) $this->grupo) ? (string) $this->grupo : '',
            franja: (string) $this->franja,
            search: trim((string) $this->search),
            estado: (string) $this->estado,
            estadoClase: (string) $this->estadoClase,
        );
    }

    #[On('gym-realtime-updated')]
    public function refreshRealtimeAttendance(): void {}

    public function mount()
    {
        if (! auth()->check()) {
            return redirect()->route('login');
        }
        Gate::authorize('controlar-acceso');

        $hoy = Carbon::now(config('app.timezone'));
        $this->mes = $this->mes !== '' ? $this->mes : $hoy->format('Y-m');
        $this->dia = $this->dia !== '' ? $this->dia : $hoy->format('Y-m-d');
        $this->cargarClima();
    }

    /**
     * Consulta la API del clima de Open-Meteo para Formosa, Argentina.
     */
    public function cargarClima()
    {
        try {
            $response = Http::timeout(5)->get('https://api.open-meteo.com/v1/forecast?latitude=-26.18&longitude=-58.18&current=temperature_2m,relative_humidity_2m,weather_code,wind_speed_10m&timezone=America%2FArgentina%2FSalta');

            if ($response->successful()) {
                $data = $response->json();
                $current = $data['current'] ?? null;

                if ($current) {
                    $this->temperatura = $current['temperature_2m'] ?? null;
                    $this->humedad = $current['relative_humidity_2m'] ?? null;
                    $this->viento = $current['wind_speed_10m'] ?? null;
                    $code = $current['weather_code'] ?? null;

                    $this->mapearClima($code);
                    $this->climaCargado = true;
                } else {
                    $this->climaCargado = false;
                }
            } else {
                $this->climaCargado = false;
            }
        } catch (\Exception $e) {
            $this->climaCargado = false;
        }
    }

    /**
     * Mapea el código del clima (weather_code) a su respectivo ícono y descripción.
     */
    private function mapearClima($code)
    {
        if ($code === 0) {
            $this->iconoClima = '☀️';
            $this->descripcionClima = 'Despejado';
        } elseif (in_array($code, [1, 2, 3])) {
            $this->iconoClima = '🌤️';
            $this->descripcionClima = 'Parcialmente nublado';
        } elseif (in_array($code, [45, 48])) {
            $this->iconoClima = '🌫️';
            $this->descripcionClima = 'Neblina';
        } elseif (in_array($code, [51, 53, 55, 61, 63, 65])) {
            $this->iconoClima = '🌧️';
            $this->descripcionClima = 'Lluvia';
        } elseif (in_array($code, [71, 73, 75])) {
            $this->iconoClima = '🌨️';
            $this->descripcionClima = 'Nieve';
        } elseif (in_array($code, [80, 81, 82])) {
            $this->iconoClima = '🌦️';
            $this->descripcionClima = 'Lluvias dispersas';
        } elseif (in_array($code, [95, 96, 99])) {
            $this->iconoClima = '⛈️';
            $this->descripcionClima = 'Tormenta';
        } else {
            $this->iconoClima = '🌡️';
            $this->descripcionClima = 'Variable';
        }
    }

    /**
     * Abre la corrección del ingreso físico seleccionado (recibe su id o el modelo).
     */
    public function edit($asistencia)
    {
        Gate::authorize('gestionar-asistencias');
        $asistencia = Asistencia::with(['socio', 'asistenciasClases.grupo.disciplina', 'asistenciasClases.franja'])
            ->findOrFail($asistencia instanceof Asistencia ? $asistencia->id : (int) $asistencia);

        $this->closeClassEdit();
        $this->editingId = $asistencia->id;
        $this->fecha = $asistencia->fecha->format('Y-m-d');
        $this->hora_ingreso = $asistencia->hora_ingreso;
        $this->fecha_salida = $asistencia->hora_salida
            ? ($asistencia->fecha_salida?->format('Y-m-d') ?? $asistencia->fecha->format('Y-m-d'))
            : '';
        $this->hora_salida = $asistencia->hora_salida;
        $this->socioNombre = $asistencia->socio->nombre.' '.$asistencia->socio->apellido;
        $this->registroSeleccionado = $this->detallePermanencia($asistencia);
        $this->prepararCorreccion($asistencia->fecha);
        $this->resetValidation();
        $this->showEditModal = true;
    }

    public function closeEdit()
    {
        $this->showEditModal = false;
        $this->reset(['editingId', 'fecha', 'hora_ingreso', 'fecha_salida', 'hora_salida', 'socioNombre', 'registroSeleccionado']);
        $this->prepararCorreccion(null);
        $this->resetValidation();
    }

    public function save()
    {
        Gate::authorize('gestionar-asistencias');
        if ($this->hora_salida && ! $this->fecha_salida) {
            $this->fecha_salida = $this->fecha;
        }

        $this->validate([
            'fecha' => 'required|date|before_or_equal:today',
            'hora_ingreso' => 'required|date_format:H:i:s',
            'fecha_salida' => 'nullable|required_with:hora_salida|date|before_or_equal:today',
            'hora_salida' => 'nullable|required_with:fecha_salida|date_format:H:i:s',
        ]);

        $asistencia = Asistencia::findOrFail($this->editingId);
        app(ControlAccesoService::class)->corregirPermanencia(
            $asistencia,
            $this->fecha,
            $this->hora_ingreso,
            $this->fecha_salida ?: null,
            $this->hora_salida ?: null,
            auth()->user(),
            $this->motivoCorreccion,
            $this->confirmoCorreccionAntigua
        );

        $this->showEditModal = false;
        $this->reset(['editingId', 'fecha', 'hora_ingreso', 'fecha_salida', 'hora_salida', 'socioNombre', 'registroSeleccionado']);
        $this->prepararCorreccion(null);
        session()->flash('message', 'Permanencia corregida y auditada.');
    }

    public function marcarAsistenciaClase(int $asistenciaId, int $grupoId): void
    {
        Gate::authorize('registrar-asistencia-clase');
        $permanencia = Asistencia::query()
            ->abierta()
            ->with('socio')
            ->findOrFail($asistenciaId);
        $grupo = Grupo::findOrFail($grupoId);
        $resultado = app(AsistenciaClaseService::class)->registrarAsistencia(
            $permanencia->socio,
            $grupo,
            auth()->user(),
            Carbon::now(config('app.timezone')),
            $permanencia,
            auth()->user()->esRecepcionista() ? 'recepcion' : 'administracion'
        );

        if (! $resultado['autorizado']) {
            $this->addError('grupoClaseSeleccionado', $resultado['mensaje']);

            return;
        }

        $this->resetErrorBag('grupoClaseSeleccionado');
        $this->mensajeClase = $resultado['mensaje'];
    }

    public function confirmarAusencias(int $grupoId, string $horaInicio): void
    {
        Gate::authorize('gestionar-asistencias');
        $grupo = Grupo::findOrFail($grupoId);
        $cantidad = app(AsistenciaClaseService::class)->confirmarAusencias(
            $grupo,
            Carbon::now(config('app.timezone'))->toDateString(),
            $horaInicio,
            auth()->user()
        );
        session()->flash('message', "Se confirmaron {$cantidad} ausencias para la clase finalizada.");
    }

    public function editarAsistenciaClase(int $asistenciaClaseId): void
    {
        Gate::authorize('gestionar-asistencias');
        $registro = AsistenciaClase::with(['socio', 'grupo.disciplina', 'franja', 'asistenciaFisica'])
            ->findOrFail($asistenciaClaseId);
        $this->closeEdit();
        $this->editingClassId = $registro->id;
        $this->classAttendanceStatus = $registro->estado;
        $this->classAttendanceTime = $registro->hora_marcado;
        $this->registroSeleccionado = $this->detalleClase($registro);
        $this->prepararCorreccion($registro->fecha);
        $this->resetValidation();
        $this->showClassEditModal = true;
    }

    public function closeClassEdit(): void
    {
        $this->showClassEditModal = false;
        $this->reset(['editingClassId', 'classAttendanceTime', 'registroSeleccionado']);
        $this->classAttendanceStatus = AsistenciaClaseService::ESTADO_PUNTUAL;
        $this->prepararCorreccion(null);
        $this->resetValidation();
    }

    /**
     * Corrige solo la marca de clase (estado y hora de presentación). La entrada y la
     * salida físicas se corrigen aparte, desde el historial general.
     */
    public function guardarCorreccionClase(): void
    {
        Gate::authorize('gestionar-asistencias');
        $this->validate([
            'classAttendanceStatus' => 'required|in:puntual,tarde,pendiente,ausencia_confirmada,ausente_justificado,cancelado',
            'classAttendanceTime' => 'nullable|date_format:H:i:s,H:i',
        ]);
        $hora = $this->classAttendanceTime ?: null;
        if ($hora !== null && strlen($hora) === 5) {
            $hora .= ':00';
        }
        $registro = AsistenciaClase::findOrFail($this->editingClassId);
        app(AsistenciaClaseService::class)->corregirAsistencia(
            $registro,
            $this->classAttendanceStatus,
            $hora,
            auth()->user(),
            $this->motivoCorreccion,
            $this->confirmoCorreccionAntigua
        );
        $this->closeClassEdit();
        session()->flash('message', 'Asistencia a clase corregida y auditada.');
    }

    public function solicitarCorreccion(string $tipo, int $registroId, string $descripcion): void
    {
        Gate::authorize('crear-solicitud');
        $validated = validator(
            compact('tipo', 'descripcion'),
            ['tipo' => 'required|in:permanencia,clase', 'descripcion' => 'required|string|min:10|max:1000']
        )->validate();

        app(SolicitudService::class)->crearCorreccion(
            $validated['tipo'],
            $registroId,
            auth()->user(),
            $validated['descripcion']
        );
        $this->mensajeCorreccion = 'La solicitud de corrección fue enviada a la dueña.';
        $this->reset(['tipoCorreccion', 'registroCorreccionId', 'descripcionCorreccion', 'registroSeleccionado']);
    }

    public function enviarSolicitudCorreccion(): void
    {
        Gate::authorize('crear-solicitud');
        if ($this->tipoCorreccion === '' || $this->registroCorreccionId === null) {
            abort(404);
        }
        $this->solicitarCorreccion(
            $this->tipoCorreccion,
            $this->registroCorreccionId,
            $this->descripcionCorreccion
        );
    }

    public function prepararSolicitudCorreccion(string $tipo, int $registroId): void
    {
        Gate::authorize('crear-solicitud');
        abort_unless(in_array($tipo, ['permanencia', 'clase'], true), 404);
        $this->registroSeleccionado = $tipo === 'permanencia'
            ? $this->detallePermanencia(Asistencia::with(['socio', 'asistenciasClases.grupo.disciplina', 'asistenciasClases.franja'])->findOrFail($registroId))
            : $this->detalleClase(AsistenciaClase::with(['socio', 'grupo.disciplina', 'franja', 'asistenciaFisica'])->findOrFail($registroId));
        $this->tipoCorreccion = $tipo;
        $this->registroCorreccionId = $registroId;
        $this->descripcionCorreccion = '';
        $this->mensajeCorreccion = '';
        $this->resetValidation();
    }

    public function cancelarSolicitudCorreccion(): void
    {
        $this->reset(['tipoCorreccion', 'registroCorreccionId', 'descripcionCorreccion', 'registroSeleccionado']);
        $this->resetValidation();
    }

    public function render()
    {
        $filtro = $this->filtro();
        $errorFiltro = $filtro->error();
        $sinResultados = fn ($consulta) => $errorFiltro ? $consulta->whereRaw('1 = 0') : $consulta;

        return view('livewire.asistencias.listar-asistencias', [
            'asistencias' => $sinResultados($filtro->permanencias())->paginate(10),
            'permanenciasAbiertas' => Asistencia::query()
                ->with(['socio.inscripciones.grupo.disciplina', 'asistenciasClases.grupo.disciplina'])
                ->abierta()
                ->orderByDesc('fecha')
                ->orderByDesc('hora_ingreso')
                ->limit(30)
                ->get(),
            'asistenciasClases' => $sinResultados($filtro->clases())->paginate(20, ['*'], 'clasesPage'),
            'resumen' => $errorFiltro ? null : $filtro->resumen(),
            'errorFiltro' => $errorFiltro,
            'filtroAplicado' => $filtro,
            'disciplinas' => Disciplina::query()->orderBy('nombre')->get(['id', 'nombre']),
            'gruposFiltro' => Grupo::query()
                ->with('disciplina')
                ->when($this->disciplina !== '', fn ($q) => $q->where('disciplina_id', $this->disciplina))
                ->orderBy('nombre')
                ->get(),
            'opcionesFranja' => $filtro->opcionesFranja(),
            'gruposActivos' => Grupo::query()
                ->with(['disciplina', 'horarios'])
                ->where('estado', 'activo')
                ->orderBy('nombre')
                ->get(),
        ])->layout('layouts.app');
    }

    /** @return array<string, string> */
    private function detallePermanencia(Asistencia $asistencia): array
    {
        $clases = $asistencia->asistenciasClases;

        return [
            'tipo' => 'Ingreso físico',
            'socio' => $asistencia->socio->nombre.' '.$asistencia->socio->apellido.' · DNI '.$asistencia->socio->dni,
            'fecha' => $asistencia->fecha->format('d/m/Y'),
            'clase' => $clases->isEmpty()
                ? 'Grupo no registrado'
                : $clases->map(fn (AsistenciaClase $c) => ($c->grupo?->disciplina?->nombre ?? '').' · '.($c->grupo?->nombre ?? 'Grupo no registrado')
                    .' · '.(new FiltroAsistencias)->etiquetaHorarioDeMarca($c))->implode(' / '),
            'entrada' => substr((string) $asistencia->hora_ingreso, 0, 8),
            'salida' => $asistencia->cierre_automatico_at
                ? Asistencia::MOTIVO_CIERRE_AUTOMATICO
                : ($asistencia->hora_salida ? ($asistencia->fecha_salida ?? $asistencia->fecha)->format('d/m/Y').' '.$asistencia->hora_salida : 'En sala'),
        ];
    }

    /** @return array<string, string> */
    private function detalleClase(AsistenciaClase $registro): array
    {
        $fisica = $registro->asistenciaFisica;

        return [
            'tipo' => 'Asistencia a clase',
            'socio' => $registro->socio->nombre.' '.$registro->socio->apellido.' · DNI '.$registro->socio->dni,
            'fecha' => $registro->fecha->format('d/m/Y'),
            'clase' => ($registro->grupo?->disciplina?->nombre ?? '').' · '.($registro->grupo?->nombre ?? 'Grupo no registrado')
                .' · '.(new FiltroAsistencias)->etiquetaHorarioDeMarca($registro),
            'estado' => FiltroAsistencias::etiquetaEstado($registro->estado),
            'entrada' => $fisica ? substr((string) $fisica->hora_ingreso, 0, 8) : 'Sin ingreso vinculado',
            'salida' => ! $fisica ? '—' : ($fisica->cierre_automatico_at
                ? Asistencia::MOTIVO_CIERRE_AUTOMATICO
                : ($fisica->hora_salida ?? 'En sala')),
        ];
    }

    private function prepararCorreccion($fecha): void
    {
        $this->motivoCorreccion = '';
        $this->confirmoCorreccionAntigua = false;
        $this->correccionRequiereConfirmacion = $fecha !== null && ReglasCorreccion::requiereConfirmacion($fecha);
    }
}
