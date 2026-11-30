<?php

namespace App\Support;

use App\Models\Cartero;
use App\Models\Estado;
use App\Models\Recojo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ContractDeliveryImage
{
    public const RETURN_STATES = ['DEVOLUCION', 'DEVOLUCIÓN', 'DEVOLUCIÃ“N'];

    public static function query(string $kind = 'entrega'): Builder
    {
        $column = self::column($kind);

        return DB::table('cartero as evidencia_contrato')
            ->select('evidencia_contrato.'.$column)
            ->whereNotNull('evidencia_contrato.'.$column)
            ->where('evidencia_contrato.'.$column, '<>', '');
    }

    public static function forPackageColumn(string $packageId, string $kind = 'entrega'): Builder
    {
        return self::latest(self::query($kind)
            ->whereColumn('evidencia_contrato.id_paquetes_contrato', $packageId));
    }

    public static function forPackage(int $packageId, string $kind = 'entrega'): ?string
    {
        return self::latest(self::query($kind)
            ->where('evidencia_contrato.id_paquetes_contrato', $packageId))
            ->value('evidencia_contrato.'.self::column($kind));
    }

    public static function forCode(string $code): ?object
    {
        if (! Schema::hasTable('paquetes_contrato') || ! Schema::hasTable('cartero')) {
            return null;
        }

        return DB::table('paquetes_contrato as p')
            ->whereRaw('UPPER(TRIM(p.codigo)) = UPPER(TRIM(?))', [$code])
            ->orderByDesc('p.id')
            ->selectSub(self::forPackageColumn('p.id'), 'entrega')
            ->selectSub(self::forPackageColumn('p.id', 'devolucion'), 'devolucion')
            ->first();
    }

    public static function store(Recojo $contract, ?string $image, string $kind = 'entrega'): void
    {
        $assignment = Cartero::query()
            ->where('id_paquetes_contrato', $contract->id)
            ->orderByRaw('updated_at DESC NULLS LAST')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        if ($assignment === null) {
            if ($image === null) {
                return;
            }

            $assignment = new Cartero([
                'id_paquetes_contrato' => $contract->id,
                'id_estados' => $contract->estados_id ?? Estado::query()
                    ->whereRaw('UPPER(TRIM(nombre_estado)) = ?', ['SOLICITUD'])
                    ->firstOrFail()->id,
            ]);
        }

        $assignment->setAttribute(self::column($kind), $image);
        $assignment->save();
    }

    private static function latest(Builder $query): Builder
    {
        return $query->orderByRaw('evidencia_contrato.updated_at DESC NULLS LAST')
            ->orderByDesc('evidencia_contrato.id')
            ->limit(1);
    }

    private static function column(string $kind): string
    {
        return strtolower($kind) === 'devolucion' ? 'imagen_devolucion' : 'imagen';
    }
}
