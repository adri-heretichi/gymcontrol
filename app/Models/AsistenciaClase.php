<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AsistenciaClase extends Model
{
    use HasFactory;

    public const ESTADO_PUNTUAL = 'puntual';
    public const ESTADO_TARDE = 'tarde';
    public const ESTADO_PENDIENTE = 'pendiente';
    public const ESTADO_AUSENCIA_CONFIRMADA = 'ausencia_confirmada';

    protected $table = 'asistencias_clases';

    protected $fillable = [
        'socio_id',
        'grupo_id',
        'fecha',
        'hora_inicio_programada',
        'hora_fin_heredada',
        'hora_marcado',
        'estado',
        'marcado_por',
        'origen_registro',
        'observaciones',
    ];

    protected $casts = [
        'fecha' => 'date',
    ];

    public static function registrar(array $datos): self
    {
        return DB::transaction(function () use ($datos): self {
            $fin = $datos['hora_fin_programada'] ?? null;
            $clase = self::create(Arr::except($datos, ['asistencia_id', 'inscripcion_id', 'hora_fin_programada']) + [
                'hora_fin_heredada' => isset($datos['hora_inicio_programada']) ? null : $fin,
            ]);

            if ($clase->hora_inicio_programada !== null && $fin !== null) {
                $franja = ClaseFranja::firstOrCreate([
                    'grupo_id' => $clase->grupo_id,
                    'dia_iso' => $clase->fecha->dayOfWeekIso,
                    'hora_inicio' => $clase->hora_inicio_programada,
                ], ['hora_fin' => $fin]);
                if ($franja->hora_fin !== $fin) {
                    throw new RuntimeException('El fin registrado no coincide con el horario fijo de la clase.');
                }
                DB::table('clase_horarios')->insert(['clase_id' => $clase->id, 'franja_id' => $franja->id]);
            }
            if (isset($datos['asistencia_id'])) {
                DB::table('clase_permanencias')->insert(['clase_id' => $clase->id, 'asistencia_id' => $datos['asistencia_id']]);
            }
            if (isset($datos['inscripcion_id'])) {
                DB::table('clase_inscripciones')->insert(['clase_id' => $clase->id, 'inscripcion_id' => $datos['inscripcion_id']]);
            }

            return $clase;
        });
    }

    /**
     * Relación de Muchos a Uno: Permanencia física en el gimnasio durante la cual se tomó la clase (opcional).
     */
    public function asistenciaFisica(): HasOneThrough
    {
        return $this->hasOneThrough(Asistencia::class, ClasePermanencia::class, 'clase_id', 'id', 'id', 'asistencia_id');
    }

    public function getAsistenciaIdAttribute(): ?int
    {
        return $this->asistenciaFisica?->id;
    }

    public function getInscripcionIdAttribute(): ?int
    {
        return $this->inscripcion?->id;
    }

    public function getHoraFinProgramadaAttribute(): ?string
    {
        return $this->franja?->hora_fin ?? $this->hora_fin_heredada;
    }

    public function franja(): HasOneThrough
    {
        return $this->hasOneThrough(ClaseFranja::class, ClaseHorario::class, 'clase_id', 'id', 'id', 'franja_id');
    }

    /**
     * Relación de Muchos a Uno: Socio que asiste a la clase.
     */
    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class, 'socio_id');
    }

    /**
     * Relación de Muchos a Uno: Grupo/clase al que asistió.
     */
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'grupo_id');
    }

    public function inscripcion(): HasOneThrough
    {
        return $this->hasOneThrough(Inscripcion::class, ClaseInscripcion::class, 'clase_id', 'id', 'id', 'inscripcion_id');
    }

    /**
     * Relación de Muchos a Uno: Usuario que registró el presente (profesor o recepcionista).
     */
    public function marcadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marcado_por');
    }
}
