<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'rol',
        'activo',
        'desactivado_at',
    ];

    /**
     * Cambios de cuenta que invalidan todas las sesiones y tokens abiertos del operador.
     */
    public const CAMPOS_QUE_INVALIDAN_SESIONES = ['rol', 'email', 'password', 'activo'];

    protected $attributes = [
        'activo' => true,
        'sesion_version' => 0,
    ];

    protected static function booted(): void
    {
        static::updating(function (User $user) {
            if ($user->isDirty(self::CAMPOS_QUE_INVALIDAN_SESIONES)) {
                $user->sesion_version = (int) $user->getOriginal('sesion_version') + 1;
                // Un recordatorio de sesión ("Recordarme") viejo deja de servir.
                $user->setRememberToken(Str::random(60));
            }
        });

        static::updated(function (User $user) {
            if ($user->wasChanged('sesion_version')) {
                $user->tokens()->delete();
            }
        });
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
            'sesion_version' => 'integer',
            'desactivado_at' => 'datetime',
        ];
    }

    /**
     * Solicitudes generadas por este usuario (recepcionista).
     */
    public function solicitudesCreadas(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'solicitante_id');
    }

    /**
     * Solicitudes revisadas o aprobadas por este usuario (dueña).
     */
    public function solicitudesRevisadas(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'revisado_por');
    }

    /**
     * Inscripciones aprobadas por este usuario (dueña).
     */
    public function inscripcionesAprobadas(): HasMany
    {
        return $this->hasMany(Inscripcion::class, 'aprobado_por');
    }

    /**
     * Decisiones médicas dictadas por este usuario (dueña).
     */
    public function decisionesMedicasTomadas(): HasMany
    {
        return $this->hasMany(Socio::class, 'decision_medica_por');
    }

    /**
     * Eventos de auditoría realizados por este operador.
     */
    public function auditorias(): HasMany
    {
        return $this->hasMany(Auditoria::class, 'user_id');
    }

    /**
     * Determina si el usuario tiene rol de Dueña / Administradora.
     */
    public function esDuena(): bool
    {
        return in_array($this->rol, ['admin', 'duena', 'dueña']);
    }

    /**
     * Determina si el usuario tiene rol de Recepcionista.
     */
    public function esRecepcionista(): bool
    {
        return $this->rol === 'recepcionista';
    }

    public function estaActivo(): bool
    {
        return (bool) ($this->activo ?? true);
    }

    /**
     * Cuenta los administradores activos, opcionalmente excluyendo uno.
     */
    public static function administradoresActivos(?int $exceptoId = null): int
    {
        return static::query()
            ->whereIn('rol', ['admin', 'duena', 'dueña'])
            ->where('activo', true)
            ->when($exceptoId, fn ($q) => $q->whereKeyNot($exceptoId))
            ->count();
    }

    /**
     * Obtiene el nombre de la profesora a cargo desde la cuenta de la dueña.
     */
    public static function nombreProfesora(): string
    {
        return static::where('rol', 'admin')->value('name') ?? 'Profesora a cargo';
    }
}
