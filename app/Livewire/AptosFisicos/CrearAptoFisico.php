<?php

namespace App\Livewire\AptosFisicos;

use App\Rules\ArchivoCertificadoMedico;
use App\Livewire\Concerns\ReturnsToGymOrigin;
use App\Livewire\Concerns\SyncsGymState;
use App\Models\AptoFisico;
use App\Models\Socio;
use App\Services\CertificadoMedicoService;
use Carbon\Carbon;
use Livewire\Component;
use Livewire\WithFileUploads;

class CrearAptoFisico extends Component
{
    use ReturnsToGymOrigin;
    use SyncsGymState;

    protected array $gymSyncResources = ['medical', 'members'];

    protected bool $gymSyncOwnerOnly = true;

    use WithFileUploads;

    public Socio $socio;

    public $fecha_emision = '';

    public $fecha_vencimiento = '';

    public $archivo_cargado;

    /**
     * Inicializa datos del socio.
     */
    public function mount(Socio $socio)
    {
        $this->authorize('create', AptoFisico::class);

        $this->socio = $socio;
        $this->fecha_emision = Carbon::today()->format('Y-m-d');
        $this->fecha_vencimiento = Carbon::today()->addYear()->format('Y-m-d');
    }

    /**
     * Autocompleta automáticamente sumando 1 año al actualizar la fecha de emisión.
     */
    public function updatedFechaEmision($value)
    {
        if ($value) {
            try {
                $this->fecha_vencimiento = Carbon::parse($value)->addYear()->format('Y-m-d');
            } catch (\Exception $e) {
                // Silenciar errores de casteo de fechas incompletas
            }
        }
    }

    /**
     * Reglas de validación.
     */
    protected function rules()
    {
        return [
            'fecha_emision' => 'required|date',
            'fecha_vencimiento' => 'required|date|after_or_equal:fecha_emision',
            'archivo_cargado' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096', new ArchivoCertificadoMedico], // Máx 4MB
        ];
    }

    /**
     * Mensajes de validación en español.
     */
    protected $messages = [
        'fecha_emision.required' => 'La fecha de emisión es obligatoria.',
        'fecha_emision.date' => 'La fecha de emisión debe ser una fecha válida.',
        'fecha_vencimiento.required' => 'La fecha de vencimiento es obligatoria.',
        'fecha_vencimiento.date' => 'La fecha de vencimiento debe ser una fecha válida.',
        'fecha_vencimiento.after_or_equal' => 'La fecha de vencimiento no puede ser anterior a la de emisión.',
        'archivo_cargado.file' => 'Debe cargar un archivo válido.',
        'archivo_cargado.mimes' => 'El certificado debe ser de tipo: PDF, JPG, JPEG o PNG.',
        'archivo_cargado.max' => 'El tamaño máximo permitido es de 4 MB.',
    ];

    /**
     * Guarda el certificado médico a través de CertificadoMedicoService.
     */
    public function guardar()
    {
        $this->authorize('create', AptoFisico::class);
        $this->validate();

        $service = app(CertificadoMedicoService::class);
        $apto = $service->presentarCertificado(
            socio: $this->socio,
            fechaEmision: $this->fecha_emision,
            fechaVencimiento: $this->fecha_vencimiento,
            operador: auth()->user(),
            archivo: $this->archivo_cargado
        );

        session()->flash(
            'message',
            $apto->estado === AptoFisico::ESTADO_PENDIENTE_REVISION
                ? 'Certificado registrado. Quedó pendiente de aprobación de la dueña.'
                : 'Certificado registrado y aprobado por la dueña.'
        );

        return $this->volverDespuesDeGuardar('socios.show', $this->socio->id);
    }

    public function render()
    {
        $this->authorize('create', AptoFisico::class);

        return view('livewire.aptos-fisicos.crear-apto-fisico')
            ->layout('layouts.app');
    }
}
