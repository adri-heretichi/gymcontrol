<?php

namespace App\Livewire;

use App\Livewire\Concerns\SyncsGymState;
use App\Models\Asistencia;
use App\Models\Socio;
use App\Services\AccessActivityService;
use App\Services\ControlAccesoService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class ControlAcceso extends Component
{
    use SyncsGymState;

    protected array $gymSyncResources = ['access', 'members', 'groups', 'payments', 'clock'];

    public string $identificador = '';

    public ?int $grupoSeleccionado = null;

    #[Locked]
    public ?int $grupoConfirmado = null;

    #[Locked]
    public ?string $pinConfirmado = null;

    public bool $puedeConfirmarIngreso = false;

    public bool $requiereSeleccionGrupo = false;

    public array $opcionesActividad = [];

    public $mensajeAcceso = null;

    public $estadoAcceso = null;

    public $socioInfo = null;

    public $motivosDenegacion = [];

    public $actividadAcceso = null;

    public $horarioAcceso = null;

    /** Salida manual pendiente de confirmación (Recepción confirma antes de cerrar la permanencia). */
    public ?int $salidaPorConfirmarId = null;

    public ?string $salidaPorConfirmarSocio = null;

    public function mount()
    {
        Gate::authorize('controlar-acceso');
    }

    public function procesar()
    {
        $this->consultar();
    }

    public function consultar(): void
    {
        Gate::authorize('operar-acceso-manual');

        $this->resetErrorBag();
        $pin = trim($this->identificador);
        if (! preg_match('/^\d{6}$/', $pin)) {
            $this->addError('identificador', 'Ingresá un PIN válido de seis números.');
            $this->identificador = '';
            $this->limpiarEvaluacion();

            return;
        }

        $resultado = app(ControlAccesoService::class)->consultarPinRecepcion(
            pin: $pin,
            grupoId: $this->requiereSeleccionGrupo ? $this->grupoSeleccionado : null,
            operadorId: auth()->id()
        );
        $this->identificador = '';

        $this->actualizarResultado($resultado);
        $this->puedeConfirmarIngreso = $resultado['autorizado'];
        $this->estadoAcceso = $resultado['autorizado'] ? 'preparado' : 'error';
        $this->requiereSeleccionGrupo = $resultado['codigo'] === 'actividad_ambigua';
        $this->opcionesActividad = $this->requiereSeleccionGrupo
            ? ($resultado['actividad']['opciones'] ?? [])
            : [];
        $this->grupoSeleccionado = null;
        $this->grupoConfirmado = $resultado['autorizado'] ? $resultado['actividad']['grupo_id'] : null;
        $this->pinConfirmado = $resultado['autorizado'] ? Socio::huellaCredencial($pin) : null;
    }

    public function confirmarIngreso(): void
    {
        Gate::authorize('operar-acceso-manual');

        $pin = trim($this->identificador);
        if (! preg_match('/^\d{6}$/', $pin)) {
            $this->addError('identificador', 'Volvé a ingresar el PIN de seis números para confirmar.');
            $this->identificador = '';

            return;
        }

        if ($this->grupoConfirmado === null || $this->pinConfirmado === null
            || ! hash_equals($this->pinConfirmado, Socio::huellaCredencial($pin))) {
            $this->addError('identificador', 'Consultá este PIN antes de confirmar el ingreso.');
            $this->identificador = '';

            return;
        }

        $resultado = app(ControlAccesoService::class)->registrarIngreso(
            identificador: $pin,
            metodo: ControlAccesoService::METODO_PIN,
            grupoId: $this->grupoConfirmado,
            operadorId: auth()->id(),
            origen: 'pin_recepcion'
        );

        $this->actualizarResultado($resultado);
        $this->identificador = '';
        $this->limpiarEvaluacion();
    }

    /**
     * Primer paso de la salida manual: pide confirmación mostrando a quién se le registra la salida.
     */
    public function registrarSalidaManual($asistenciaId): void
    {
        Gate::authorize('operar-acceso-manual');
        $asistencia = Asistencia::with('socio:id,nombre,apellido')->findOrFail($asistenciaId);
        $this->salidaPorConfirmarId = $asistencia->id;
        $this->salidaPorConfirmarSocio = $asistencia->socio?->nombre_completo ?? 'el socio';
    }

    public function cancelarSalidaManual(): void
    {
        $this->salidaPorConfirmarId = null;
        $this->salidaPorConfirmarSocio = null;
    }

    public function confirmarSalidaManual(): void
    {
        Gate::authorize('operar-acceso-manual');
        abort_if($this->salidaPorConfirmarId === null, 422);
        $asistencia = Asistencia::findOrFail($this->salidaPorConfirmarId);
        $this->cancelarSalidaManual();
        $resultado = app(ControlAccesoService::class)->registrarSalida(
            $asistencia->socio,
            auth()->id(),
            null,
            'pin_recepcion'
        );

        $this->actualizarResultado($resultado);
        $this->estadoAcceso = $resultado['autorizado'] ? 'salida' : 'error';
        $this->limpiarEvaluacion();
    }

    #[On('gym-realtime-updated')]
    public function refreshRealtimeMovements(): void {}

    public function render()
    {
        $ultimosMovimientos = Asistencia::query()
            ->with('socio')
            ->orderByDesc('fecha')
            ->orderByDesc('hora_ingreso')
            ->limit(12)
            ->get();

        return view('livewire.control-acceso', [
            'ultimosMovimientos' => $ultimosMovimientos,
            'ultimosEventosAcceso' => app(AccessActivityService::class)->recent(),
        ])->layout('layouts.app');
    }

    private function actualizarResultado(array $resultado): void
    {
        if (auth()->user()->esRecepcionista()) {
            $resultado = app(ControlAccesoService::class)->ocultarDetalleMedico($resultado);
        }

        $this->estadoAcceso = $resultado['autorizado'] ? 'exito' : 'error';
        $this->mensajeAcceso = $resultado['mensaje'];
        $this->socioInfo = $resultado['socio'];
        $this->motivosDenegacion = $resultado['autorizado'] ? [] : [$resultado['mensaje']];
        $this->actividadAcceso = $resultado['actividad'];
        $this->horarioAcceso = $resultado['horario'];
    }

    private function limpiarEvaluacion(): void
    {
        $this->puedeConfirmarIngreso = false;
        $this->requiereSeleccionGrupo = false;
        $this->opcionesActividad = [];
        $this->grupoSeleccionado = null;
        $this->grupoConfirmado = null;
        $this->pinConfirmado = null;
    }
}
