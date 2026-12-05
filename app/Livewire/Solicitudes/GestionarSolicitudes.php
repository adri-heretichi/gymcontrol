<?php

namespace App\Livewire\Solicitudes;

use App\Livewire\Concerns\SyncsGymState;
use App\Models\AptoFisico;
use App\Models\Asistencia;
use App\Models\AsistenciaClase;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Services\CertificadoMedicoService;
use App\Services\SolicitudService;
use DomainException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

class GestionarSolicitudes extends Component
{
    use SyncsGymState;

    protected array $gymSyncResources = ['requests', 'members', 'groups'];

    use WithPagination;

    #[Locked]
    public bool $integrado = false;

    /** Por defecto: lo que requiere acción arriba y el historial debajo. */
    public string $estadoFiltro = 'todas';

    public string $buscar = '';

    public string $socioId = '';

    public ?int $solicitudId = null;

    public string $respuesta = '';

    public string $decisionMedica = '';

    public string $correccionFechaIngreso = '';

    public string $correccionHoraIngreso = '';

    public string $correccionFechaSalida = '';

    public string $correccionHoraSalida = '';

    public string $correccionEstadoClase = '';

    public string $correccionHoraClase = '';

    protected $queryString = [
        'estadoFiltro' => ['except' => 'todas'],
        'buscar' => ['except' => ''],
    ];

    public function mount(bool $integrado = false): void
    {
        Gate::authorize('viewAny', Solicitud::class);
        $this->integrado = $integrado;
        $this->socioId = (string) request()->query('socio_id', '');
    }

    public function updatingEstadoFiltro(): void
    {
        $this->resetPage();
    }

    public function updatingBuscar(): void
    {
        $this->resetPage();
    }

    public function crearRevisionMedica(): void
    {
        Gate::authorize('create', Solicitud::class);
        $datos = $this->validate([
            'socioId' => ['required', 'integer', 'exists:socios,id'],
        ]);

        app(CertificadoMedicoService::class)->informarRevisionADuena(
            Socio::query()->findOrFail($datos['socioId']),
            auth()->user()
        );

        session()->flash('message', 'Solicitud de revisión médica enviada a la dueña. No modifica la decisión ni habilita el acceso.');
        $this->dispatch('solicitudes-actualizadas');
    }

    public function abrirResolucion(int $solicitudId): void
    {
        $solicitud = Solicitud::query()->findOrFail($solicitudId);
        Gate::authorize('resolver', $solicitud);
        abort_unless($solicitud->estaPendiente(), 409);

        $this->solicitudId = $solicitud->id;
        $this->respuesta = '';
        $this->decisionMedica = '';
        $this->correccionFechaIngreso = '';
        $this->correccionHoraIngreso = '';
        $this->correccionFechaSalida = '';
        $this->correccionHoraSalida = '';
        $this->correccionEstadoClase = '';
        $this->correccionHoraClase = '';

        $contexto = $solicitud->contextoCorreccion() ?? [];
        if (($contexto['recurso'] ?? null) === 'permanencia') {
            $registro = Asistencia::query()->find($contexto['registro_id'] ?? 0);
            if ($registro && $registro->socio_id === $solicitud->socio_id) {
                $this->correccionFechaIngreso = $registro->fecha?->toDateString() ?? '';
                $this->correccionHoraIngreso = $registro->hora_ingreso;
                $this->correccionFechaSalida = $registro->fecha_salida?->toDateString() ?? '';
                $this->correccionHoraSalida = $registro->hora_salida ?? '';
            }
        } elseif (($contexto['recurso'] ?? null) === 'clase') {
            $registro = AsistenciaClase::query()->find($contexto['registro_id'] ?? 0);
            if ($registro && $registro->socio_id === $solicitud->socio_id) {
                $this->correccionEstadoClase = $registro->estado;
                $this->correccionHoraClase = $registro->hora_marcado ?? '';
            }
        }
    }

    public function resolver(string $decision): void
    {
        abort_unless($this->solicitudId, 404);
        abort_unless(in_array($decision, [Solicitud::ESTADO_APROBADA, Solicitud::ESTADO_RECHAZADA], true), 422);
        $solicitud = Solicitud::query()->findOrFail($this->solicitudId);
        Gate::authorize('resolver', $solicitud);

        $rules = [
            'respuesta' => [
                $solicitud->tipo === Solicitud::TIPO_EXCEPCION_MEDICA ? 'nullable' : 'required',
                'string',
                'max:1000',
            ],
            'decisionMedica' => [
                $decision === Solicitud::ESTADO_APROBADA && $solicitud->tipo === Solicitud::TIPO_EXCEPCION_MEDICA
                    ? 'required'
                    : 'nullable',
                'in:requerido,no_requerido',
            ],
        ];

        $contextoCorreccion = $solicitud->contextoCorreccion();
        $recurso = $contextoCorreccion['recurso'] ?? null;
        if ($decision === Solicitud::ESTADO_APROBADA && $recurso === 'permanencia') {
            $rules += [
                'correccionFechaIngreso' => ['required', 'date'],
                'correccionHoraIngreso' => ['required', 'date_format:H:i:s'],
                'correccionFechaSalida' => ['nullable', 'required_with:correccionHoraSalida', 'date'],
                'correccionHoraSalida' => ['nullable', 'required_with:correccionFechaSalida', 'date_format:H:i:s'],
            ];
        } elseif ($decision === Solicitud::ESTADO_APROBADA && $recurso === 'clase') {
            $rules += [
                'correccionEstadoClase' => ['required', 'in:puntual,tarde,pendiente,ausencia_confirmada,ausente_justificado,cancelado'],
                'correccionHoraClase' => [
                    in_array($this->correccionEstadoClase, ['ausencia_confirmada'], true) ? 'nullable' : 'required',
                    'date_format:H:i:s',
                ],
            ];
        }

        $validated = $this->validate($rules);
        $correccion = match ($recurso) {
            'permanencia' => [
                'fecha_ingreso' => $validated['correccionFechaIngreso'],
                'hora_ingreso' => $validated['correccionHoraIngreso'],
                'fecha_salida' => $validated['correccionFechaSalida'] ?: null,
                'hora_salida' => $validated['correccionHoraSalida'] ?: null,
            ],
            'clase' => [
                'estado' => $validated['correccionEstadoClase'],
                'hora_marcado' => $validated['correccionHoraClase'] ?: null,
            ],
            default => null,
        };

        try {
            app(SolicitudService::class)->resolver(
                $solicitud,
                auth()->user(),
                $decision,
                (string) ($validated['respuesta'] ?? ''),
                $validated['decisionMedica'] ?: null,
                $correccion
            );
            $this->reset([
                'solicitudId',
                'respuesta',
                'decisionMedica',
                'correccionFechaIngreso',
                'correccionHoraIngreso',
                'correccionFechaSalida',
                'correccionHoraSalida',
                'correccionEstadoClase',
                'correccionHoraClase',
            ]);
            session()->flash('message', 'La solicitud se resolvió y quedó registrada en auditoría.');
            $this->dispatch('solicitudes-actualizadas');
        } catch (DomainException $exception) {
            $this->addError('respuesta', $exception->getMessage());
        }
    }

    #[On('gym-realtime-updated')]
    public function refreshRealtimeRequests(): void {}

    public function render()
    {
        Gate::authorize('viewAny', Solicitud::class);

        $usuario = auth()->user();
        $query = Solicitud::query()
            ->with(['socio:id,nombre,apellido', 'solicitante:id,name', 'revisadoPor:id,name', 'grupo:id,nombre', 'grupoDestino:id,nombre'])
            ->when(! $usuario->esDuena(), fn ($q) => $q->where('solicitante_id', $usuario->id))
            ->when($this->estadoFiltro !== 'todas', fn ($q) => $q->where('estado', $this->estadoFiltro))
            ->when($this->buscar !== '', function ($q) {
                $q->where(function ($sub) {
                    $sub->whereHas('socio', function ($socio) {
                        $socio->where('nombre', 'like', '%'.$this->buscar.'%')
                            ->orWhere('apellido', 'like', '%'.$this->buscar.'%');
                    })->orWhere('tipo', 'like', '%'.$this->buscar.'%');
                });
            });

        // Primero lo que requiere acción (pendientes, la más antigua arriba); después el historial reciente.
        $solicitudes = $query
            ->orderByRaw("CASE WHEN estado = 'pendiente' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN estado = 'pendiente' THEN created_at END ASC")
            ->orderByRaw('COALESCE(fecha_decision, created_at) DESC')
            ->orderBy('id')
            ->paginate(15);

        return view('livewire.solicitudes.gestionar-solicitudes', [
            'solicitudes' => $solicitudes,
            'aptosPorRevisar' => $usuario->esDuena() && in_array($this->estadoFiltro, ['todas', Solicitud::ESTADO_PENDIENTE], true)
                ? AptoFisico::query()->with('socio:id,nombre,apellido')
                    ->where('estado', AptoFisico::ESTADO_PENDIENTE_REVISION)
                    ->orderBy('created_at')->orderBy('id')->get()
                : collect(),
            'socios' => $usuario->esRecepcionista()
                ? Socio::query()->select(['id', 'nombre', 'apellido'])->where('estado', 'activo')->orderBy('apellido')->orderBy('nombre')->limit(300)->get()
                : collect(),
        ])->layout('layouts.app');
    }
}
