<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Asistencia extends Model
{
    use HasFactory;

    public const MAX_PERMANENCIA_AUTOMATICA_MINUTOS = 1440;

    public const MOTIVO_CIERRE_AUTOMATICO = 'Cierre automático · salida no registrada';

    public function estaAbierta(): bool
    {
        return $this->hora_salida === null && $this->cierre_automatico_at === null;
    }

    public function scopeAbierta($query)
    {
        return $query->whereNull('hora_salida')->whereNull('cierre_automatico_at');
    }

    public function scopeCerrada($query)
    {
        return $query->where(fn ($query) => $query->whereNotNull('hora_salida')->orWhereNotNull('cierre_automatico_at'));
    }

    public function getSalidaMostradaAttribute(): string
    {
        if ($this->cierre_automatico_at) {
            return self::MOTIVO_CIERRE_AUTOMATICO.' ('.$this->cierre_automatico_at->format('d/m/Y H:i:s').' · Sistema)';
        }

        return $this->hora_salida ?? 'En sala';
    }

    public function requiereRevision(?\Carbon\Carbon $momento = null): bool
    {
        if ($this->cierre_automatico_at) {
            return false;
        }
        if ($this->hora_salida) {
            return $this->tiempo_permanencia !== null
                && ($this->tiempo_permanencia < 0
                    || $this->tiempo_permanencia > self::MAX_PERMANENCIA_AUTOMATICA_MINUTOS);
        }

        $ingreso = \Carbon\Carbon::parse($this->fecha->toDateString() . ' ' . $this->hora_ingreso, config('app.timezone'));
        $momento ??= \Carbon\Carbon::now(config('app.timezone'));

        return $momento->lt($ingreso)
            || $ingreso->diffInMinutes($momento) > self::MAX_PERMANENCIA_AUTOMATICA_MINUTOS;
    }

    public function scopeConPermanenciaVerificable($query)
    {
        return $query->whereNotNull('hora_salida')
            ->whereNull('cierre_automatico_at')
            ->whereBetween('tiempo_permanencia', [0, self::MAX_PERMANENCIA_AUTOMATICA_MINUTOS]);
    }

    // Indicamos que la tabla correspondiente en MySQL es "asistencias"
    protected $table = 'asistencias';

    // Atributos asignables masivamente
    protected $fillable = [
        'socio_id',
        'fecha',
        'hora_ingreso',
        'hora_salida',
        'fecha_salida',
        'metodo_acceso',
        'dispositivo_origen',
        'operador_ingreso_id',
        'metodo_salida',
        'operador_salida_id',
        'cierre_automatico_at',
    ];

    // Indica cómo deben transformarse ciertos campos al acceder a ellos
    protected $casts = [
        'fecha' => 'date',
        'fecha_salida' => 'date',
        'cierre_automatico_at' => 'datetime',
    ];

    // Relación de Muchos a Uno: Una asistencia física pertenece a un socio
    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class, 'socio_id');
    }

    // Relación de Uno a Muchos: Clases tomadas durante esta permanencia física
    public function asistenciasClases(): HasManyThrough
    {
        return $this->hasManyThrough(AsistenciaClase::class, ClasePermanencia::class, 'asistencia_id', 'id', 'id', 'clase_id');
    }

    // Accessor para formatear el tiempo de permanencia de forma amigable
    public function getPermanenciaFormateadaAttribute(): string
    {
        if ($this->cierre_automatico_at) {
            return 'Desconocida';
        }

        if ($this->requiereRevision()) {
            return 'Permanencia pendiente de revisión';
        }

        if ($this->hora_salida) {
            $minutos = $this->tiempo_permanencia;
            if ($minutos === null) {
                return 'N/A';
            }
            if ($minutos < 60) {
                return "{$minutos} min";
            }
            $horas = intdiv($minutos, 60);
            $minsRestantes = $minutos % 60;
            return $minsRestantes > 0 ? "{$horas}h {$minsRestantes}m" : "{$horas}h";
        } else {
            try {
                $ingreso = \Carbon\Carbon::parse($this->fecha->format('Y-m-d') . ' ' . $this->hora_ingreso);
                $diferencia = max(0, (int) $ingreso->diffInMinutes(\Carbon\Carbon::now()));
                return "En sala (hace {$diferencia} min)";
            } catch (\Exception $e) {
                return 'En sala';
            }
        }
    }
}
