<?php

namespace App\Livewire\Disciplinas;

use App\Livewire\Concerns\ReturnsToGymOrigin;
use App\Livewire\Concerns\SyncsGymState;
use App\Models\Auditoria;
use App\Models\Disciplina;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class EditarDisciplina extends Component
{
    use ReturnsToGymOrigin;
    use SyncsGymState;

    protected array $gymSyncResources = ['groups'];

    protected bool $gymSyncOwnerOnly = true;

    public Disciplina $disciplina;

    public $nombre = '';

    public $descripcion = '';

    public $precio = '';

    public $estado = '';

    public bool $volverAMembresias = false;

    public function mount(Disciplina $disciplina)
    {
        if (! auth()->check() || ! auth()->user()->esDuena()) {
            abort(403, 'No tienes los permisos necesarios para acceder a esta sección.');
        }

        $this->disciplina = $disciplina;
        $this->nombre = $disciplina->nombre;
        $this->descripcion = $disciplina->descripcion ?? '';
        $this->precio = $disciplina->precio ?? '';
        $this->estado = $disciplina->estado;
        $this->volverAMembresias = request()->query('origen') === 'membresias';
    }

    protected function rules()
    {
        return [
            'nombre' => 'required|string|min:2|max:100|unique:disciplinas,nombre,'.$this->disciplina->id,
            'descripcion' => 'nullable|string|max:500',
            'precio' => 'nullable|numeric|min:0|max:999999.99',
            'estado' => 'required|in:activo,inactivo',
        ];
    }

    protected $messages = [
        'nombre.required' => 'El nombre de la disciplina es obligatorio.',
        'nombre.unique' => 'Ya existe otra disciplina con ese nombre.',
        'nombre.min' => 'El nombre debe tener al menos 2 caracteres.',
        'nombre.max' => 'El nombre no puede superar los 100 caracteres.',
        'descripcion.max' => 'La descripción no puede superar los 500 caracteres.',
        'precio.numeric' => 'El precio debe ser un número válido.',
        'precio.min' => 'El precio no puede ser negativo.',
        'estado.required' => 'El estado es obligatorio.',
        'estado.in' => 'El estado seleccionado es inválido.',
    ];

    public function actualizar()
    {
        if (! auth()->check() || ! auth()->user()->esDuena()) {
            abort(403, 'No tienes permisos para modificar disciplinas.');
        }

        $this->validate();

        $antes = [
            'nombre' => $this->disciplina->nombre,
            'descripcion' => $this->disciplina->descripcion,
            'precio' => $this->disciplina->precio,
            'estado' => $this->disciplina->estado,
        ];
        DB::transaction(function () use ($antes) {
            $this->disciplina->update([
                'nombre' => trim($this->nombre),
                'descripcion' => $this->descripcion ? trim($this->descripcion) : null,
                'precio' => $this->precio === '' ? null : $this->precio,
                'estado' => $this->estado,
            ]);
            Auditoria::registrar(
                tipoEvento: 'administrativo',
                accion: 'disciplina_actualizada',
                entidad: $this->disciplina,
                datosAntes: $antes,
                datosDespues: [
                    'nombre' => $this->disciplina->nombre,
                    'descripcion' => $this->disciplina->descripcion,
                    'precio' => $this->disciplina->precio,
                    'estado' => $this->disciplina->estado,
                ],
                userId: auth()->id()
            );
        }, 3);

        session()->flash('message', "Disciplina '{$this->disciplina->nombre}' actualizada correctamente.");
        if ($this->volverAMembresias) {
            return $this->volverDespuesDeGuardar('membresias.index', ['disciplina' => $this->disciplina->id]);
        }

        return $this->volverDespuesDeGuardar('disciplinas.index');
    }

    public function render()
    {
        return view('livewire.disciplinas.editar-disciplina')
            ->layout('layouts.app');
    }
}
