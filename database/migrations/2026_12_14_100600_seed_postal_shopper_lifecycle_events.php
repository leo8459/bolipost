<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $eventNames = [
            'Paquete Postal Shopper recibido por cartero para reparto.',
            'Paquete Postal Shopper enviado a provincia con guia.',
            'Paquete Postal Shopper devuelto a almacen con estado recibido.',
        ];

        foreach ($eventNames as $eventName) {
            $exists = DB::table('eventos')
                ->whereRaw('TRIM(UPPER(nombre_evento)) = ?', [mb_strtoupper($eventName)])
                ->exists();

            if (! $exists) {
                DB::table('eventos')->insert([
                    'nombre_evento' => $eventName,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Keep lifecycle event names because package history may reference them.
    }
};
