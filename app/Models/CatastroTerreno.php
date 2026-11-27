<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatastroTerreno extends Model
{
    protected $table = 'catastro_terrenos';

    protected $fillable = [
        'municipio', 'zona_id', 'zona_referencia', 'nombre', 'codigo_catastral', 'direccion', 'superficie_m2',
        'latitud', 'longitud', 'observaciones', 'geometria', 'campos',
    ];

    protected $casts = [
        'zona_id' => 'integer',
        'latitud' => 'float',
        'longitud' => 'float',
        'superficie_m2' => 'decimal:2',
        'geometria' => 'array',
        'campos' => 'array',
    ];

    protected $hidden = ['created_at', 'updated_at'];
}
