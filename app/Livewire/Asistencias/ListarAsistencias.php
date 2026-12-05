<?php

namespace App\Livewire\Asistencias;

use App\Livewire\Concerns\SyncsGymState;
use App\Models\Asistencia;
use App\Models\Disciplina;
use App\Models\Grupo;
use App\Services\AsistenciaClaseService;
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

    public ?int $grupoClaseSeleccionado = null;

    public ?int $grupoAusenciaSeleccionado = null;

    public string $horaInicioAusencia = '';

    public string $mensajeClase = '';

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
}
