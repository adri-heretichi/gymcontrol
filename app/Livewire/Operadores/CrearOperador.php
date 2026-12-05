<?php

namespace App\Livewire\Operadores;

use App\Livewire\Concerns\ReturnsToGymOrigin;
use App\Livewire\Concerns\SyncsGymState;
use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

class CrearOperador extends Component
{
    use ReturnsToGymOrigin;
    use SyncsGymState;

    protected array $gymSyncResources = ['operators'];

    protected bool $gymSyncOwnerOnly = true;

    public $name = '';

    public $email = '';

    public $password = '';

    public $rol = 'recepcionista'; // Por defecto Recepcionista

    /**
     * Valida permisos administrativos.
     */
    public function mount()
    {
        Gate::authorize('create', User::class);
    }

    /**
     * Reglas de validación.
     */
    protected function rules()
    {
        return [
            'name' => 'required|string|min:2|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => ['required', 'string', Password::defaults()],
            'rol' => 'required|in:admin,recepcionista',
        ];
    }

    /**
     * Mensajes de error en español.
     */
    protected $messages = [
        'name.required' => 'El nombre es obligatorio.',
        'name.min' => 'El nombre debe tener al menos 2 caracteres.',
        'email.required' => 'El correo electrónico es obligatorio.',
        'email.email' => 'El formato del correo electrónico es inválido.',
        'email.unique' => 'Este correo electrónico ya se encuentra registrado.',
        'password.required' => 'La contraseña es obligatoria.',
        'password.min' => 'La contraseña debe tener al menos 10 caracteres.',
        'rol.required' => 'Debe seleccionar un rol de permisos.',
        'rol.in' => 'El rol seleccionado es inválido.',
    ];

    /**
     * Guarda el nuevo operador.
     */
    public function guardar()
    {
        Gate::authorize('administrar-operadores');
        $this->validate();

        DB::transaction(function () {
            $operador = User::create([
                'name' => trim($this->name),
                'email' => trim($this->email),
                'password' => Hash::make($this->password),
                'rol' => $this->rol,
            ]);
            Auditoria::registrar('administrativo', 'operador_creado', $operador, datosDespues: $operador->only(['id', 'name', 'email', 'rol']));
        });

        session()->flash('message', 'Operador registrado correctamente.');

        return $this->volverDespuesDeGuardar('operadores.index');
    }

    public function render()
    {
        return view('livewire.operadores.crear-operador')
            ->layout('layouts.app');
    }
}
