<?php

namespace App\Models;

use App\Services\ContratoCodigoService;
use App\Support\ContractDeliveryImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Recojo extends Model
{
    use HasFactory;

    protected $table = 'paquetes_contrato';

    protected $fillable = [
        'user_id',
        'empresa_id',
        'codigo',
        'codigo_madre',
        'cod_especial',
        'envio_cn33',
        'estados_id',
        'origen',
        'provincia_origen',
        'destino',
        'destino_registrado',
        'nombre_r',
        'telefono_r',
        'contenido',
        'cantidad',
        'direccion_r',
        'nombre_d',
        'telefono_d',
        'direccion_d',
        'mapa',
        'provincia',
        'peso',
        'precio',
        'tarifa_contrato_id',
        'fecha_recojo',
        'observacion',
        'justificacion',
    ];

    protected $casts = [
        'peso' => 'decimal:3',
        'precio' => 'decimal:2',
        'fecha_recojo' => 'datetime',
        'envio_cn33' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::created(function (Recojo $recojo) {
            if (Schema::hasTable('correlativos_contrato')) {
                app(ContratoCodigoService::class)->sincronizarDesdeCodigo((string) $recojo->codigo);
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function empresa()
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function estadoRegistro()
    {
        return $this->belongsTo(Estado::class, 'estados_id');
    }

    public function scopeWithDeliveryImages(Builder $query, bool $includeImage = false): Builder
    {
        $delivery = ContractDeliveryImage::forPackageColumn('paquetes_contrato.id');
        $return = ContractDeliveryImage::forPackageColumn('paquetes_contrato.id', 'devolucion');

        return $query->addSelect([
            'imagen_entrega' => $includeImage ? $delivery : $delivery->select(DB::raw('1')),
            'imagen_devolucion' => $includeImage ? $return : $return->select(DB::raw('1')),
        ]);
    }

    public function esDevolucion(): bool
    {
        return in_array(mb_strtoupper(trim((string) $this->estadoRegistro?->nombre_estado)), ContractDeliveryImage::RETURN_STATES, true);
    }

    public function imagenParaReporte(): ?string
    {
        return ContractDeliveryImage::forPackage($this->id, $this->esDevolucion() ? 'devolucion' : 'entrega');
    }

    public function tarifaContrato()
    {
        return $this->belongsTo(TarifaContrato::class, 'tarifa_contrato_id');
    }

    public function destinoParaMostrar(): string
    {
        $destinoRegistrado = trim((string) $this->destino_registrado);

        if ($destinoRegistrado !== '') {
            return $destinoRegistrado;
        }

        return trim((string) $this->destino) ?: '-';
    }

    public function bitacoras()
    {
        return $this->hasMany(Bitacora::class, 'paquetes_contrato_id');
    }

    public function malencaminados()
    {
        return $this->hasMany(Malencaminado::class, 'paquetes_contrato_id');
    }
}
