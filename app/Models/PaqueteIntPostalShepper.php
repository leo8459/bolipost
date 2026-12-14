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
        'codigo',
        'origen',
        'destino',
        'peso',
        'cantidad',
        'direccion_de_origen',
        'direccion_destinatario',
        'provincia',
    ];

    protected $casts = [
        'peso' => 'decimal:3',
        'cantidad' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function asignacionCartero()
    {
        return $this->hasOne(Cartero::class, 'id_paquetes_int_postalshepper');
    }
}
