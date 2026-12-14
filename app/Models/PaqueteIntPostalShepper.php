<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaqueteIntPostalShepper extends Model
{
    use HasFactory;

    protected $table = 'paquetes_int_postalshepper';

    protected $fillable = [
        'user_id',
        'estados_id',
        'codigo',
        'origen',
        'destino',
        'destino_original',
        'peso',
        'cantidad',
        'direccion_de_origen',
        'direccion_destinatario',
        'provincia',
        'observacion',
    ];

    protected $casts = [
        'peso' => 'decimal:3',
        'cantidad' => 'integer',
        'envio_cn33' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function asignacionCartero()
    {
        return $this->hasOne(Cartero::class, 'id_paquetes_int_postalshepper');
    }

    public function estadoRegistro()
    {
        return $this->belongsTo(Estado::class, 'estados_id');
    }
}
