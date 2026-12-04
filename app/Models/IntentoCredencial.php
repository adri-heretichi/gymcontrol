<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Intento de uso de una credencial (PIN o QR). Guarda solo la huella HMAC.
 */
class IntentoCredencial extends Model
{
    protected $table = 'intentos_credencial';

    public const UPDATED_AT = null;

    protected $fillable = ['huella', 'metodo', 'canal', 'exitoso', 'codigo', 'socio_id', 'ip', 'created_at'];

    protected $hidden = ['huella'];

    protected $casts = [
        'exitoso' => 'boolean',
        'created_at' => 'datetime',
    ];

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class);
    }
}
