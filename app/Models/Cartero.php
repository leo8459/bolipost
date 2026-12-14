<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Cartero extends Model
{
    use HasFactory;

    protected $table = 'cartero';

    protected $fillable = [
        'id_paquetes_ems',
        'id_paquetes_certi',
        'id_paquetes_ordi',
        'id_paquetes_contrato',
        'id_paquetes_int_postalshepper',
        'id_solicitud_cliente',
        'id_estados',
        'id_estado_anterior',
        'id_user',
        'intento',
        'recibido_por',
        'descripcion',
        'imagen',
        'imagen_devolucion',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'id_user');
    }

    public function paqueteIntPostalShepper()
    {
        return $this->belongsTo(PaqueteIntPostalShepper::class, 'id_paquetes_int_postalshepper');
    }
}
