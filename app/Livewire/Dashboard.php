<?php

namespace App\Livewire;

use App\Livewire\Concerns\SyncsGymState;
use App\Models\AptoFisico;
use App\Models\Asistencia;
use App\Models\AsistenciaClase;
use App\Models\Auditoria;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Pago;
use App\Models\PagoDetalle;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Services\AccessActivityService;
use App\Services\AlertasSeguridadService;
use App\Support\FiltroAsistencias;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class Dashboard extends Component
{
    use SyncsGymState;

    protected array $gymSyncResources = ['members', 'groups', 'payments', 'medical', 'access', 'requests', 'clock'];

    #[Locked]
    public bool $esDuena = false;

    public int $totalSocios = 0;

    public int $sociosActivos = 0;

    public int $inscripcionesPendientes = 0;

    public int $inscripcionesAprobadas = 0;

    public int $sociosEnSala = 0;

    public int $ingresosHoy = 0;

    public float $recaudacionHoy = 0.0;

    public float $ingresosMes = 0.0;

    public int $asistenciasClasesHoy = 0;

    public int $cuotasVigentes = 0;

    public int $cuotasVencidas = 0;

    public int $solicitudesPendientes = 0;

    public int $decisionesMedicasPendientes = 0;

    public int $certificadosFaltantesOVencidos = 0;

    public int $certificadosPendientesRevision = 0;

    public int $accesosDenegadosRecientes = 0;

    public array $grupos = [];

    public $movimientosRecientes = [];

    public $permanenciasAbiertas = [];

    public $asistenciasClaseRecientes = [];

    public $solicitudesRecientes = [];

    public $sociosRecientes = [];

    public $accesosDenegados = [];

    /** Socios activos con la decisión médica sin definir (solo Panel administrativo). */
    public array $decisionesMedicasLista = [];

    /** Cantidad de filas de clase de hoy (una por socio y clase). */
    public int $filasClaseHoy = 0;

    public function mount(): void
    {
        $usuario = auth()->user();
        abort_unless($usuario && ($usuario->esDuena() || $usuario->esRecepcionista()), 403);
        $this->esDuena = $usuario->esDuena();
        $this->updateStats();
    }

    public function updateStats(): void
    {
        Gate::authorize('controlar-acceso');
        $this->esDuena = auth()->user()->esDuena();

        $ahora = now(config('app.timezone'));
        $hoy = $ahora->toDateString();
        $this->gruposPorPermanencia = [];
        $this->totalSocios = Socio::query()->count();
        $this->sociosActivos = Socio::query()->where('estado', 'activo')->count();
        $this->inscripcionesPendientes = Inscripcion::query()
            ->where('estado', Inscripcion::ESTADO_PENDIENTE)
            ->count();
        $this->inscripcionesAprobadas = Inscripcion::query()
            ->where('estado', Inscripcion::ESTADO_APROBADA)
            ->count();
        $this->sociosEnSala = Asistencia::query()->abierta()->count();
        // Socios distintos presentes hoy en alguna clase (puntual, tarde o pendiente de clasificar).
        $clasesHoy = AsistenciaClase::query()
            ->whereDate('fecha', $hoy)
            ->whereIn('estado', FiltroAsistencias::ESTADOS_PRESENTE);
        $this->asistenciasClasesHoy = (clone $clasesHoy)->distinct()->count('socio_id');
        $this->filasClaseHoy = (clone $clasesHoy)->count();
        $this->cuotasVigentes = $this->inscripcionesConCoberturaVigente($hoy);
        $this->cuotasVencidas = $this->inscripcionesConCoberturaVencida($hoy);
        $this->solicitudesPendientes = Solicitud::query()
            ->where('estado', Solicitud::ESTADO_PENDIENTE)
            ->when(! $this->esDuena, fn ($query) => $query->where('solicitante_id', auth()->id()))
            ->count();

        if ($this->esDuena) {
            $this->ingresosHoy = (int) Pago::activos()->whereDate('fecha_pago', $hoy)->count();
            $this->recaudacionHoy = (float) Pago::activos()
                ->whereDate('fecha_pago', $hoy)
                ->sum('importe');
            $this->ingresosMes = (float) Pago::activos()
                ->whereDate('fecha_pago', '>=', $ahora->copy()->startOfMonth()->toDateString())
                ->whereDate('fecha_pago', '<=', $ahora->copy()->endOfMonth()->toDateString())
                ->sum('importe');
            $pendientesMedicos = Socio::query()
                ->where('estado', 'activo')
                ->where('decision_medica', 'pendiente');
            $this->decisionesMedicasPendientes = (clone $pendientesMedicos)->count();
            $this->decisionesMedicasLista = (clone $pendientesMedicos)
                ->latest('id')
                ->limit(10)
                ->get(['id', 'nombre', 'apellido', 'dni', 'fecha_alta'])
                ->map(fn (Socio $socio) => [
                    'id' => $socio->id,
                    'nombre' => trim($socio->apellido.', '.$socio->nombre),
                    'dni' => $socio->dni,
                    'alta' => $socio->fecha_alta ? Carbon::parse($socio->fecha_alta)->format('d/m/Y') : '—',
                ])
                ->all();
            $this->certificadosFaltantesOVencidos = Socio::query()
                ->where('estado', 'activo')
                ->where('decision_medica', 'requerido')
                ->whereDoesntHave('aptosFisicos', fn ($query) => $query
                    ->where('estado', AptoFisico::ESTADO_VIGENTE)
                    ->whereDate('fecha_emision', '<=', $hoy)
                    ->whereDate('fecha_vencimiento', '>=', $hoy))
                ->count();
            $this->certificadosPendientesRevision = AptoFisico::where('estado', AptoFisico::ESTADO_PENDIENTE_REVISION)->count();
            $this->accesosDenegadosRecientes = Auditoria::query()
                ->where('tipo_evento', 'acceso')
                ->where('accion', 'acceso_denegado')
                ->where('created_at', '>=', $ahora->copy()->subDays(7))
                ->where('created_at', '<=', $ahora)
                ->count();
            $this->accesosDenegados = Auditoria::query()
                ->where('tipo_evento', 'acceso')
                ->where('accion', 'acceso_denegado')
                ->where('created_at', '<=', $ahora)
                ->with('usuario:id,name')
                ->latest('created_at')
                ->limit(5)
                ->get(['id', 'user_id', 'accion', 'created_at']);
            $this->sociosRecientes = Socio::query()
                ->select(['id', 'nombre', 'apellido', 'estado', 'fecha_alta'])
                ->latest('id')
                ->limit(5)
                ->get();
        } else {
            $this->ingresosHoy = 0;
            $this->recaudacionHoy = 0.0;
            $this->ingresosMes = 0.0;
            $this->decisionesMedicasPendientes = 0;
            $this->certificadosFaltantesOVencidos = 0;
            $this->certificadosPendientesRevision = 0;
            $this->accesosDenegadosRecientes = 0;
            $this->accesosDenegados = [];
            $this->sociosRecientes = [];
            $this->decisionesMedicasLista = [];
        }

        $this->grupos = Grupo::query()
            ->with('disciplina:id,nombre')
            ->withCount([
                'inscripciones as inscripciones_aprobadas_count' => fn ($query) => $query
                    ->where('estado', Inscripcion::ESTADO_APROBADA),
                'listasEspera as lista_espera_count' => fn ($query) => $query->where('estado', 'esperando'),
            ])
            ->orderBy('nombre')
            ->get()
            ->map(fn (Grupo $grupo) => [
                'id' => $grupo->id,
                'nombre' => $grupo->nombre,
                'disciplina' => $grupo->disciplina?->nombre,
                'ocupados' => $grupo->inscripciones_aprobadas_count,
                'cupo' => $grupo->cupo_maximo,
                'disponibles' => max(0, $grupo->cupo_maximo - $grupo->inscripciones_aprobadas_count),
                'en_espera' => $grupo->lista_espera_count,
            ])
            ->all();

        $this->movimientosRecientes = $this->ultimasOperaciones($ahora, $this->esDuena ? 10 : 20);
        $this->permanenciasAbiertas = Asistencia::query()
            ->with('socio:id,nombre,apellido')
            ->abierta()
            ->latest('fecha')
            ->latest('hora_ingreso')
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (Asistencia $asistencia) => [
                'id' => $asistencia->id,
                'socio' => $this->nombreSocio($asistencia),
                'fecha' => $asistencia->fecha?->format('d/m/Y'),
                'ingreso' => substr((string) $asistencia->hora_ingreso, 0, 8),
                'metodo' => AccessActivityService::etiquetaCanal($asistencia->metodo_acceso),
                'grupo' => $this->grupoDePermanencia($asistencia->id),
            ])
            ->all();
        $this->asistenciasClaseRecientes = AsistenciaClase::query()
            ->with(['socio:id,nombre,apellido', 'grupo:id,nombre,disciplina_id', 'grupo.disciplina:id,nombre'])
            ->whereDate('fecha', $hoy)
            ->orderByDesc('hora_marcado')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (AsistenciaClase $clase) => [
                'id' => $clase->id,
                'socio' => trim(($clase->socio?->apellido ?? '').', '.($clase->socio?->nombre ?? ''), ', '),
                'clase' => trim(($clase->grupo?->disciplina?->nombre ? $clase->grupo->disciplina->nombre.' · ' : '').($clase->grupo?->nombre ?? '—')),
                'horario' => $clase->hora_inicio_programada ? substr((string) $clase->hora_inicio_programada, 0, 5) : '—',
                'marca' => $clase->hora_marcado ? substr((string) $clase->hora_marcado, 0, 8) : '—',
                'estado' => FiltroAsistencias::etiquetaEstado((string) $clase->estado),
            ])
            ->all();
        $this->solicitudesRecientes = Solicitud::query()
            ->with('socio:id,nombre,apellido')
            ->when(! $this->esDuena, fn ($query) => $query->where('solicitante_id', auth()->id()))
            ->latest()
            ->limit(5)
            ->get(['id', 'socio_id', 'solicitante_id', 'tipo', 'estado', 'created_at', 'fecha_decision']);
    }

    #[On('gym-realtime-updated')]
    #[On('solicitudes-actualizadas')]
    public function refreshRealtimeStats(): void
    {
        $this->updateStats();
    }

    protected function refreshGymReadState(): void
    {
        $this->updateStats();
    }

    public function render()
    {
        Gate::authorize('controlar-acceso');
        $this->esDuena = auth()->user()->esDuena();
        if (! $this->esDuena) {
            $this->ingresosHoy = 0;
            $this->recaudacionHoy = 0.0;
            $this->ingresosMes = 0.0;
            $this->decisionesMedicasPendientes = 0;
            $this->certificadosFaltantesOVencidos = 0;
            $this->certificadosPendientesRevision = 0;
            $this->accesosDenegadosRecientes = 0;
            $this->accesosDenegados = [];
            $this->sociosRecientes = [];
            $this->decisionesMedicasLista = [];
        }

        return view('livewire.dashboard', [
            'ultimosEventosAcceso' => app(AccessActivityService::class)->recent(),
            'alertasSeguridad' => $this->esDuena ? app(AlertasSeguridadService::class)->paraPanel() : [],
        ])->layout('layouts.app');
    }

    /**
     * Ingresos, salidas y cierres ya ocurridos, del movimiento más reciente al más antiguo.
     * Un registro con fecha posterior al reloj local de GymControl no se muestra todavía.
     *
     * @return array<int, array<string, mixed>>
     */
    private function ultimasOperaciones(Carbon $ahora, int $limite): array
    {
        $zona = config('app.timezone');
        $momento = fn ($fecha, $hora) => $fecha && $hora
            ? Carbon::parse(Carbon::parse($fecha)->toDateString().' '.$hora, $zona)
            : null;

        return Asistencia::query()
            ->with('socio:id,nombre,apellido')
            ->whereDate('fecha', '<=', $ahora->toDateString())
            ->where(fn ($query) => $query
                ->whereDate('fecha', '>=', $ahora->copy()->subDays(7)->toDateString())
                ->orWhereNull('hora_salida'))
            ->orderByDesc('fecha')
            ->orderByDesc('hora_ingreso')
            ->limit(300)
            ->get()
            ->map(function (Asistencia $asistencia) use ($ahora, $momento) {
                $ingreso = $momento($asistencia->fecha, $asistencia->hora_ingreso);
                if (! $ingreso || $ingreso->gt($ahora)) {
                    return null;
                }
                $salida = $momento($asistencia->fecha_salida ?? $asistencia->fecha, $asistencia->hora_salida);
                $cierre = $asistencia->cierre_automatico_at?->copy()->setTimezone($ahora->getTimezone());
                $ultimo = collect([$ingreso, $salida, $cierre])->filter(fn ($m) => $m && $m->lte($ahora))->max();
                $estadoSalida = match (true) {
                    $cierre !== null && $cierre->lte($ahora) => 'Cierre automático · Sistema',
                    $salida !== null && $salida->lte($ahora) => $salida->format('H:i:s').' · '.AccessActivityService::etiquetaCanal($asistencia->metodo_salida),
                    default => 'Permanencia abierta',
                };

                return [
                    'id' => $asistencia->id,
                    'orden' => $ultimo->getTimestamp(),
                    'socio' => $this->nombreSocio($asistencia),
                    'fecha' => $ingreso->format('d/m/Y'),
                    'ingreso' => $ingreso->format('H:i:s').' · '.AccessActivityService::etiquetaCanal($asistencia->metodo_acceso),
                    'salida' => $estadoSalida,
                    'grupo' => $this->grupoDePermanencia($asistencia->id),
                ];
            })
            ->filter()
            ->sortByDesc(fn ($fila) => [$fila['orden'], $fila['id']])
            ->take($limite)
            ->values()
            ->all();
    }

    private function nombreSocio(Asistencia $asistencia): string
    {
        return $asistencia->socio ? trim($asistencia->socio->apellido.', '.$asistencia->socio->nombre) : 'Socio no disponible';
    }

    /** @var array<int, string|null> */
    private array $gruposPorPermanencia = [];

    private function grupoDePermanencia(int $asistenciaId): ?string
    {
        if (! array_key_exists($asistenciaId, $this->gruposPorPermanencia)) {
            $this->gruposPorPermanencia[$asistenciaId] = AsistenciaClase::query()
                ->join('clase_permanencias', 'clase_permanencias.clase_id', '=', 'asistencias_clases.id')
                ->join('grupos', 'grupos.id', '=', 'asistencias_clases.grupo_id')
                ->where('clase_permanencias.asistencia_id', $asistenciaId)
                ->value('grupos.nombre');
        }

        return $this->gruposPorPermanencia[$asistenciaId];
    }

    private function inscripcionesConCoberturaVigente(string $fecha): int
    {
        return Inscripcion::query()
            ->where('estado', Inscripcion::ESTADO_APROBADA)
            ->whereHas('pagoDetalles', fn ($query) => $query
                ->where('estado_cobertura', PagoDetalle::COBERTURA_VIGENTE)
                ->whereDate('fecha_inicio_cobertura', '<=', $fecha)
                ->whereDate('fecha_fin_cobertura', '>=', $fecha)
                ->whereHas('pago', fn ($pago) => $pago->where('estado', Pago::ESTADO_ACTIVO)))
            ->count();
    }

    private function inscripcionesConCoberturaVencida(string $fecha): int
    {
        return Inscripcion::query()
            ->where('estado', Inscripcion::ESTADO_APROBADA)
            ->whereHas('pagoDetalles', fn ($query) => $query
                ->where('estado_cobertura', PagoDetalle::COBERTURA_VIGENTE)
                ->whereDate('fecha_fin_cobertura', '<', $fecha)
                ->whereHas('pago', fn ($pago) => $pago->where('estado', Pago::ESTADO_ACTIVO)))
            ->whereDoesntHave('pagoDetalles', fn ($query) => $query
                ->where('estado_cobertura', PagoDetalle::COBERTURA_VIGENTE)
                ->whereDate('fecha_inicio_cobertura', '<=', $fecha)
                ->whereDate('fecha_fin_cobertura', '>=', $fecha)
                ->whereHas('pago', fn ($pago) => $pago->where('estado', Pago::ESTADO_ACTIVO)))
            ->count();
    }
}
