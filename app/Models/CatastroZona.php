<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatastroZona extends Model
{
    protected $table = 'catastro_zonas';

    protected $fillable = ['municipio', 'nombre', 'descripcion', 'geometria'];

    protected $casts = ['geometria' => 'array'];

    protected $hidden = ['created_at', 'updated_at'];
}
