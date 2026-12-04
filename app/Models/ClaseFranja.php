<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClaseFranja extends Model
{
    protected $table = 'clase_franjas';

    public $timestamps = false;

    protected $fillable = ['grupo_id', 'dia_iso', 'hora_inicio', 'hora_fin'];
}
