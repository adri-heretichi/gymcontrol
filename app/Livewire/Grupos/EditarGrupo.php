<?php

namespace App\Livewire\Grupos;

use App\Livewire\Concerns\ReturnsToGymOrigin;
use App\Livewire\Concerns\SyncsGymState;
use App\Models\Auditoria;
use App\Models\Disciplina;
use App\Models\Grupo;
use App\Models\GrupoHorario;
use App\Services\HorarioGimnasioService;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class EditarGrupo extends Component
{
    use ReturnsToGymOrigin;
    use SyncsGymState;

    protected array $gymSyncResources = ['groups'];

    protected bool $gymSyncOwnerOnly = true;

    public Grupo $grupo;

    public $disciplina_id = '';

    public $nombre = '';

    public $profesor = '';

    public $cupo_maximo = 15;

    public $estado = 'activo';

    public $horarios = [];

    public bool $volverAMembresias = false;

    public function mount(Grupo $grupo)
    {
        if (! auth()->check() || ! auth()->user()->esDuena()) {
            abort(403, 'No tienes los permisos necesarios para acceder a esta sección.');
        }

        $this->grupo = $grupo->load('horarios');
        $this->volverAMembresias = request()->query('origen') === 'membresias';
        $this->disciplina_id = $grupo->disciplina_id;
        $this->nombre = $grupo->nombre;
        $this->profesor = $grupo->profesor;
        $this->cupo_maximo = $grupo->cupo_maximo;
        $this->estado = $grupo->estado;

        $this->horarios = $grupo->horarios->map(function ($h) {
            return [
                'dia_semana' => $h->dia_semana,
                'hora_inicio' => substr($h->hora_inicio, 0, 5),
                'hora_fin' => substr($h->hora_fin, 0, 5),
            ];
        })->toArray();

        if (empty($this->horarios)) {
            $this->horarios = [$this->horarioVacio()];
        }
    }

    public function agregarHorario()
    {
        $this->horarios[] = $this->horarioVacio();
    }

    private function horarioVacio(): array
    {
        return [
            'dia_semana' => '',
            'hora_inicio' => '',
            'hora_fin' => '',
        ];
    }

    public function removerHorario(int $index)
    {
        if (isset($this->horarios[$index])) {
            unset($this->horarios[$index]);
            $this->horarios = array_values($this->horarios);
        }
    }

    protected function rules()
    {
        return [
            'disciplina_id' => 'required|exists:disciplinas,id',
            'nombre' => 'required|string|min:2|max:100',
            'profesor' => 'required|string|max:100',
            'cupo_maximo' => 'required|integer|min:1|max:15',
            'estado' => 'required|in:activo,inactivo',
            'horarios' => 'required|array|min:1',
            'horarios.*.dia_semana' => 'required|string|in:'.implode(',', array_keys(HorarioGimnasioService::DIAS_SEMANA)),
            'horarios.*.hora_inicio' => 'required|date_format:H:i',
            'horarios.*.hora_fin' => 'required|date_format:H:i',
        ];
    }

    protected $messages = [
        'disciplina_id.required' => 'Debe seleccionar una disciplina.',
        'disciplina_id.exists' => 'La disciplina seleccionada no existe.',
        'nombre.required' => 'El nombre del grupo es obligatorio.',
        'nombre.min' => 'El nombre debe tener al menos 2 caracteres.',
        'nombre.max' => 'El nombre no puede superar los 100 caracteres.',
        'profesor.required' => 'El profesor o profesora a cargo es obligatorio.',
        'cupo_maximo.required' => 'El cupo máximo es obligatorio.',
        'cupo_maximo.integer' => 'El cupo debe ser un número entero.',
        'cupo_maximo.min' => 'El cupo mínimo es de 1 alumno.',
        'cupo_maximo.max' => 'El cupo máximo no puede superar los 15 alumnos por grupo.',
        'estado.required' => 'El estado es obligatorio.',
        'estado.in' => 'El estado seleccionado es inválido.',
        'horarios.required' => 'Debe configurar al menos un horario de clase.',
        'horarios.min' => 'Debe configurar al menos un horario de clase.',
        'horarios.*.dia_semana.required' => 'Debe seleccionar el día de cada horario.',
        'horarios.*.hora_inicio.required' => 'Debe indicar la hora de inicio.',
        'horarios.*.hora_inicio.date_format' => 'La hora de inicio debe tener formato HH:MM.',
        'horarios.*.hora_fin.required' => 'Debe indicar la hora de fin.',
        'horarios.*.hora_fin.date_format' => 'La hora de fin debe tener formato HH:MM.',
    ];

    public function actualizar()
    {
        if (! auth()->check() || ! auth()->user()->esDuena()) {
            abort(403, 'No tienes permisos para modificar grupos.');
        }

        $this->validate();

        // 1. Validar reglas de la colección de horarios
        $errorHorarios = HorarioGimnasioService::validarColeccionHorarios($this->horarios);
        if ($errorHorarios) {
            $this->addError('horarios', $errorHorarios);

            return;
        }

        // 2. Si el grupo está activo, validar superposición con otros grupos activos (ignorando este grupo)
        if ($this->estado === 'activo') {
            foreach ($this->horarios as $h) {
                $conflicto = HorarioGimnasioService::buscarSuperposicionProfesora(
                    $h['dia_semana'],
                    $h['hora_inicio'],
                    $h['hora_fin'],
                    $this->grupo->id
                );

                if ($conflicto) {
                    $diaNombre = ucfirst($h['dia_semana']);
                    $this->addError(
                        'horarios',
                        "Existe superposición horaria con el grupo '{$conflicto->nombre}' de la disciplina '{$conflicto->disciplina->nombre}' el día {$diaNombre} en el rango indicado. La profesora no puede dictar dos clases a la vez."
                    );

                    return;
                }
            }
        }

        // 3. Serializar cambios de capacidad con aprobaciones que bloquean la fila del grupo.
        $inscriptosQueImpidenReducir = DB::transaction(function () {
            $grupo = Grupo::query()->lockForUpdate()->findOrFail($this->grupo->id);
            $inscriptos = $grupo->alumnosInscriptosCount();
            if ((int) $this->cupo_maximo < $inscriptos) {
                return $inscriptos;
            }

            $antes = [
                'disciplina_id' => $grupo->disciplina_id,
                'nombre' => $grupo->nombre,
                'profesor' => $grupo->profesor,
                'cupo_maximo' => $grupo->cupo_maximo,
                'estado' => $grupo->estado,
                'horarios' => $grupo->horarios()->get()->map(fn ($horario) => [
                    'dia_semana' => $horario->dia_semana,
                    'hora_inicio' => $horario->hora_inicio,
                    'hora_fin' => $horario->hora_fin,
                ])->all(),
            ];

            $grupo->update([
                'disciplina_id' => $this->disciplina_id,
                'nombre' => trim($this->nombre),
                'profesor' => trim($this->profesor),
                'cupo_maximo' => (int) $this->cupo_maximo,
                'estado' => $this->estado,
            ]);

            $grupo->horarios()->delete();

            foreach ($this->horarios as $h) {
                GrupoHorario::create([
                    'grupo_id' => $grupo->id,
                    'dia_semana' => strtolower(trim($h['dia_semana'])),
                    'hora_inicio' => HorarioGimnasioService::normalizarHora($h['hora_inicio']),
                    'hora_fin' => HorarioGimnasioService::normalizarHora($h['hora_fin']),
                ]);
            }

            Auditoria::registrar(
                tipoEvento: 'administrativo',
                accion: 'grupo_actualizado',
                entidad: $grupo,
                datosAntes: $antes,
                datosDespues: [
                    'disciplina_id' => $grupo->disciplina_id,
                    'nombre' => $grupo->nombre,
                    'profesor' => $grupo->profesor,
                    'cupo_maximo' => $grupo->cupo_maximo,
                    'estado' => $grupo->estado,
                    'horarios' => $grupo->horarios()->get(['dia_semana', 'hora_inicio', 'hora_fin'])->toArray(),
                ],
                userId: auth()->id()
            );

            return null;
        }, 3);

        if ($inscriptosQueImpidenReducir !== null) {
            $this->addError(
                'cupo_maximo',
                "No es posible reducir el cupo a {$this->cupo_maximo} porque el grupo cuenta actualmente con {$inscriptosQueImpidenReducir} alumnos con inscripción aprobada."
            );

            return;
        }

        session()->flash('message', "Grupo '{$this->grupo->nombre}' actualizado exitosamente.");
        if ($this->volverAMembresias) {
            return $this->volverDespuesDeGuardar('membresias.index', ['disciplina' => $this->disciplina_id]);
        }

        return $this->volverDespuesDeGuardar('grupos.index');
    }

    public function render()
    {
        $disciplinas = Disciplina::where('estado', 'activo')
            ->orWhere('id', $this->grupo->disciplina_id)
            ->orderBy('nombre')
            ->get();
        $diasSemana = HorarioGimnasioService::DIAS_SEMANA;

        return view('livewire.grupos.editar-grupo', [
            'disciplinas' => $disciplinas,
            'diasSemana' => $diasSemana,
        ])->layout('layouts.app');
    }
}
