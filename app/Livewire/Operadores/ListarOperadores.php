<?php

namespace App\Livewire\Operadores;

use App\Livewire\Concerns\SyncsGymState;
use App\Models\User;
use App\Services\OperadorService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class ListarOperadores extends Component
{
    use SyncsGymState;

    protected array $gymSyncResources = ['operators'];

    protected bool $gymSyncOwnerOnly = true;

    use WithPagination;

    // Propiedad para el buscador
    public $buscar = '';

    // Filtro por rol ('', 'admin', 'recepcionista')
    public $filtroRol = '';

    // Paginación tema Tailwind
    protected $paginationTheme = 'tailwind';

    // Query strings en URL
    protected $queryString = [
        'buscar' => ['except' => ''],
        'filtroRol' => ['except' => ''],
    ];

    /**
     * Valida permisos de administrador al montar.
     */
    public function mount()
    {
        Gate::authorize('viewAny', User::class);
    }

    /**
     * Activa o desactiva la cuenta de un operador (solo administración).
     * Al desactivarla se cierran sus sesiones y se revocan sus tokens de API.
     */
    public function cambiarEstado(int $userId, bool $activo, OperadorService $operadores): void
    {
        Gate::authorize('administrar-operadores');
        $operador = User::query()->findOrFail($userId);

        try {
            $operadores->cambiarEstado($operador, $activo, auth()->user());
        } catch (ValidationException $e) {
            session()->flash('error', collect($e->errors())->flatten()->first());

            return;
        }

        session()->flash('message', $activo
            ? "La cuenta de {$operador->name} quedó activa."
            : "La cuenta de {$operador->name} quedó desactivada: se cerraron sus sesiones y se revocaron sus tokens.");
    }

    // Reinicia página al actualizar filtros
    public function updatingBuscar()
    {
        $this->resetPage();
    }

    public function updatingFiltroRol()
    {
        $this->resetPage();
    }

    public function render()
    {
        $query = User::query();

        // Aplicamos buscador por nombre o email
        if ($this->buscar !== '') {
            $query->where(function ($q) {
                $q->where('name', 'like', '%'.$this->buscar.'%')
                    ->orWhere('email', 'like', '%'.$this->buscar.'%');
            });
        }

        // Aplicamos filtro de rol si está seleccionado
        if ($this->filtroRol !== '') {
            $query->where('rol', $this->filtroRol);
        }

        $operadores = $query->orderBy('name', 'asc')->paginate(10);

        return view('livewire.operadores.listar-operadores', [
            'operadores' => $operadores,
        ])->layout('layouts.app');
    }
}
