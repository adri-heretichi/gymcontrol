<?php

namespace App\Livewire\Socios;

use App\Livewire\Concerns\SyncsGymState;
use App\Models\Auditoria;
use App\Models\Inscripcion;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Services\HabilitacionSocioService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class ListarSocios extends Component
{
    use SyncsGymState;

    /** Etiquetas de habilitación que revelan la situación médica y solo ve la dueña. */
    private const ETIQUETAS_MEDICAS = [
        'Revisión pendiente',
        'Pendiente de decisión médica',
        'Documentación médica pendiente',
    ];

    protected array $gymSyncResources = ['members', 'groups', 'payments', 'medical', 'access', 'requests', 'clock'];

    use WithPagination;

    // Propiedad enlazada al input del buscador
    public $buscar = '';

    // Propiedades preparadas para el futuro ordenamiento
    public $ordenarPor = 'apellido';

    public $ordenarDireccion = 'asc';

    // Fuerza a Livewire a usar el tema de paginación de Tailwind CSS
    protected $paginationTheme = 'tailwind';

    // Mantiene el filtro de búsqueda en la URL del navegador
    protected $queryString = [
        'buscar' => ['except' => ''],
        'ordenarPor' => ['except' => 'apellido'],
        'ordenarDireccion' => ['except' => 'asc'],
    ];

    // Reinicia a la página 1 al escribir una nueva búsqueda
    public function updatingBuscar()
    {
        $this->resetPage();
    }

    /**
     * Inactiva o activa lógicamente a un socio.
     * Acción restringida únicamente para Administradores.
     */
    public function alternarEstado($socioId)
    {
        // 1. Validación de sesión activa (Seguridad)
        if (! auth()->check()) {
            abort(403, 'Sesión no activa.');
        }

        // 2. Validación estricta de rol en backend
        if (auth()->user()->rol !== 'admin') {
            session()->flash('error', 'No tienes permisos para modificar el estado del socio.');

            return;
        }

        // 3. Modificación del registro
        $socio = DB::transaction(function () use ($socioId) {
            $socio = Socio::lockForUpdate()->findOrFail($socioId);
            $antes = $socio->estado;
            $socio->estado = $antes === 'activo' ? 'inactivo' : 'activo';
            $socio->save();
            Auditoria::registrar('administrativo', 'estado_socio_modificado', $socio, datosAntes: ['estado' => $antes], datosDespues: ['estado' => $socio->estado]);

            return $socio;
        });

        session()->flash('message', "El estado del socio {$socio->nombre} {$socio->apellido} ha sido actualizado a: ".strtoupper($socio->estado));
    }

    public function render()
    {
        $usuario = auth()->user();
        $esDuena = $usuario->esDuena();
        $desde = now()->subDay();
        $socios = Socio::withCount('inscripciones')
            ->with('inscripciones.grupo.disciplina')
            ->where(function ($query) {
                $query->where('nombre', 'like', '%'.$this->buscar.'%')
                    ->orWhere('apellido', 'like', '%'.$this->buscar.'%')
                    ->orWhere('dni', 'like', '%'.$this->buscar.'%')
                    ->orWhere('correo', 'like', '%'.$this->buscar.'%')
                    ->orWhere('celular', 'like', '%'.$this->buscar.'%')
                    ->orWhere('token', 'like', '%'.$this->buscar.'%');
            });

        if ($esDuena) {
            $socios->withExists(['solicitudes as revision_pendiente' => fn ($query) => $query
                ->where('tipo', Solicitud::TIPO_EXCEPCION_MEDICA)
                ->where('estado', Solicitud::ESTADO_PENDIENTE)])
                ->orderByRaw("CASE WHEN decision_medica IS NULL OR decision_medica = 'pendiente' OR revision_pendiente = 1 THEN 1 ELSE 0 END DESC")
                ->orderByRaw("CASE WHEN decision_medica IS NULL OR decision_medica = 'pendiente' OR revision_pendiente = 1 THEN socios.id ELSE 0 END DESC");
        } else {
            $solicitudes = fn ($query) => $query->where('solicitante_id', $usuario->id)
                ->whereIn('estado', [Solicitud::ESTADO_APROBADA, Solicitud::ESTADO_RECHAZADA])
                ->whereNotNull('revisado_por')->where('fecha_decision', '>=', $desde);
            $aprobaciones = fn ($query) => $query->where('estado', Inscripcion::ESTADO_APROBADA)
                ->whereNotNull('aprobado_por')->where('aprobado_at', '>=', $desde);
            $socios->withMax(['solicitudes as ultima_resolucion' => $solicitudes], 'fecha_decision')
                ->withMax(['inscripciones as ultima_aprobacion' => $aprobaciones], 'aprobado_at')
                ->with(['solicitudes' => $solicitudes])
                ->orderByRaw('CASE WHEN ultima_aprobacion IS NULL OR ultima_resolucion >= ultima_aprobacion THEN ultima_resolucion ELSE ultima_aprobacion END DESC');
        }

        $socios = $socios->orderBy($this->ordenarPor, $this->ordenarDireccion)->orderBy('socios.id')->paginate(10);
        $novedades = [];
        $habilitaciones = $socios->getCollection()->mapWithKeys(function (Socio $socio) use ($esDuena) {
            $estado = app(HabilitacionSocioService::class)->evaluar($socio);
            $inscripciones = collect($estado['por_inscripcion']);
            $habilitadas = $inscripciones->where('habilitado', true)->pluck('disciplina')->unique()->count();
            $total = $inscripciones->pluck('disciplina')->unique()->count();
            $etiqueta = match (true) {
                $habilitadas > 0 && $habilitadas < $total => "$habilitadas de $total disciplinas habilitadas",
                $estado['habilitado'] => 'Habilitado',
                $inscripciones->contains('estado_cobertura', 'vencida') => 'Cuota vencida',
                $inscripciones->containsStrict('cobertura_vigente', false) => 'Cobertura pendiente',
                $inscripciones->containsStrict('requisito_medico_cumplido', false) => 'Revisión pendiente',
                default => $estado['etiqueta'],
            };

            // Recepción no recibe detalles médicos: cualquier etiqueta vinculada al requisito médico se reemplaza.
            if (! $esDuena && in_array($etiqueta, self::ETIQUETAS_MEDICAS, true)) {
                $etiqueta = 'Consultar con la dueña';
            }

            return [$socio->id => $etiqueta];
        });

        foreach ($socios as $socio) {
            $novedades[$socio->id] = $esDuena
                ? array_filter([
                    in_array($socio->decision_medica, [null, 'pendiente'], true) ? 'Decisión médica pendiente' : null,
                    $socio->revision_pendiente ? 'Revisión administrativa pendiente' : null,
                ])
                : $this->resoluciones($socio, $desde);
        }

        return view('livewire.socios.listar-socios', [
            'socios' => $socios,
            'estadosAcceso' => $habilitaciones,
            'novedades' => $novedades,
            'esDuena' => $esDuena,
        ])->layout('layouts.app');
    }

    private function resoluciones(Socio $socio, Carbon $desde): array
    {
        $etiquetas = $socio->solicitudes->toBase()->map->etiquetaResolucion();

        if ($socio->inscripciones->contains(fn (Inscripcion $inscripcion) => $inscripcion->estaAprobada()
            && $inscripcion->aprobado_por && $inscripcion->aprobado_at?->gte($desde))) {
            $etiquetas->push('Inscripción aprobada');
        }

        return $etiquetas->unique()->values()->all();
    }
}
