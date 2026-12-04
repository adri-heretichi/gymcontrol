<?php

namespace App\Livewire\Pagos;

use App\Livewire\Concerns\SyncsGymState;
use App\Models\Pago;
use App\Services\PagoService;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * ListarPagos – Fase 5.
 *
 * Pantalla de pagos adaptada para coberturas independientes por disciplina.
 *
 * Dueña (admin): ve recaudación general, puede filtrar, ver detalles y anular.
 * Recepcionista: puede filtrar, registrar pagos y consultar coberturas. NO ve recaudación total.
 */
class ListarPagos extends Component
{
    use SyncsGymState;

    protected array $gymSyncResources = ['payments', 'members', 'groups', 'clock'];

    use WithPagination;

    public string $buscar = '';

    public string $filtroMetodo = '';

    public string $filtroEstado = '';  // '' | 'activo' | 'anulado'

    public string $filtroDesde = '';

    public string $filtroHasta = '';

    // Anulación modal (solo dueña)
    public bool $modalAnular = false;

    public ?int $pagoAnularId = null;

    public string $motivoAnulacion = '';

    public ?string $errorAnulacion = null;

    /** El pago a anular tiene más de 30 días: se pide confirmación extra y motivo detallado. */
    public bool $anulacionRequiereConfirmacionExtra = false;

    public bool $confirmoAnulacionAntigua = false;

    protected $paginationTheme = 'tailwind';

    protected $queryString = [
        'buscar' => ['except' => ''],
        'filtroMetodo' => ['except' => ''],
        'filtroEstado' => ['except' => ''],
    ];

    public function mount(): void
    {
        $this->authorize('viewAny', Pago::class);
    }

    public function updatingBuscar(): void
    {
        $this->resetPage();
    }

    public function updatingFiltroMetodo(): void
    {
        $this->resetPage();
    }

    public function updatingFiltroEstado(): void
    {
        $this->resetPage();
    }

    // ── Anulación ───────────────────────────────────────────────────────────────

    public function abrirModalAnular(int $pagoId): void
    {
        $pago = Pago::findOrFail($pagoId);
        $this->authorize('anular', $pago);
        $this->pagoAnularId = $pagoId;
        $this->motivoAnulacion = '';
        $this->errorAnulacion = null;
        $this->confirmoAnulacionAntigua = false;
        $this->anulacionRequiereConfirmacionExtra = app(PagoService::class)->requiereConfirmacionExtraParaAnular($pago);
        $this->modalAnular = true;
    }

    public function cerrarModalAnular(): void
    {
        $this->modalAnular = false;
        $this->pagoAnularId = null;
        $this->motivoAnulacion = '';
        $this->errorAnulacion = null;
        $this->confirmoAnulacionAntigua = false;
        $this->anulacionRequiereConfirmacionExtra = false;
    }

    public function confirmarAnulacion(): void
    {
        $pago = Pago::findOrFail($this->pagoAnularId);
        $this->authorize('anular', $pago);
        $service = app(PagoService::class);
        $this->anulacionRequiereConfirmacionExtra = $service->requiereConfirmacionExtraParaAnular($pago);
        $minimo = $this->anulacionRequiereConfirmacionExtra ? PagoService::MINIMO_MOTIVO_DETALLADO : 10;

        $this->validate([
            'motivoAnulacion' => "required|string|min:{$minimo}|max:500",
            'confirmoAnulacionAntigua' => $this->anulacionRequiereConfirmacionExtra ? 'accepted' : 'boolean',
        ], [
            'motivoAnulacion.required' => 'El motivo de anulación es obligatorio.',
            'motivoAnulacion.min' => $this->anulacionRequiereConfirmacionExtra
                ? "Este pago tiene más de 30 días: detallá el motivo (al menos {$minimo} caracteres)."
                : 'El motivo debe tener al menos 10 caracteres.',
            'confirmoAnulacionAntigua.accepted' => 'Confirmá que querés anular un pago de más de 30 días.',
        ]);

        try {
            $service->anularPago($pago, auth()->user(), $this->motivoAnulacion, $this->confirmoAnulacionAntigua);
            session()->flash('message', "Pago #{$pago->id} anulado internamente.");
            $this->cerrarModalAnular();
        } catch (\InvalidArgumentException|\DomainException $e) {
            $this->errorAnulacion = $e->getMessage();
        }
    }

    // ── Render ──────────────────────────────────────────────────────────────────

    public function render(): View
    {
        $user = auth()->user();

        $query = Pago::with([
            'socio',
            'operador',
            'detalles.inscripcion.grupo.disciplina',
            'anuladoPor',
        ]);

        if ($this->buscar !== '') {
            $query->whereHas('socio', function ($q) {
                $q->where('nombre', 'like', "%{$this->buscar}%")
                    ->orWhere('apellido', 'like', "%{$this->buscar}%")
                    ->orWhere('dni', 'like', "%{$this->buscar}%");
            });
        }

        if ($this->filtroMetodo !== '') {
            $query->where('metodo_pago', $this->filtroMetodo);
        }

        if ($this->filtroEstado !== '') {
            $query->where('estado', $this->filtroEstado);
        }

        if ($this->filtroDesde !== '') {
            $query->where('fecha_pago', '>=', $this->filtroDesde);
        }

        if ($this->filtroHasta !== '') {
            $query->where('fecha_pago', '<=', $this->filtroHasta);
        }

        // Recaudación: solo pagos activos, solo la dueña puede ver el total general
        $sumaTotal = null;
        if ($user->can('verRecaudacion', Pago::class)) {
            $sumaTotal = (float) (clone $query)->where('estado', Pago::ESTADO_ACTIVO)->sum('importe');
        }

        $pagos = $query->orderByDesc('fecha_pago')->orderByDesc('id')->paginate(15);

        return view('livewire.pagos.listar-pagos', [
            'pagos' => $pagos,
            'sumaTotal' => $sumaTotal,
            'mediosPago' => Pago::MEDIOS_PAGO,
            'esDuena' => $user->esDuena(),
        ])->layout('layouts.app');
    }
}
