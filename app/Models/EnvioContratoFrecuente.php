<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EnvioContratoFrecuente extends Model
{
    protected $table = 'paquetes_contrato_envios_frecuentes';

    protected $fillable = [
        'user_id',
        'paquetes_contrato_id',
        'tipo_envio',
        'nombre_r',
        'telefono_r',
        'contenido',
        'direccion_r',
        'cantidad',
        'peso',
        'nombre_d',
        'telefono_d',
        'destino',
        'direccion_d',
        'provincia',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'paquetes_contrato_id' => 'integer',
        'cantidad' => 'integer',
        'peso' => 'decimal:3',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function paqueteContrato()
    {
        return $this->belongsTo(Recojo::class, 'paquetes_contrato_id');
    }
}
