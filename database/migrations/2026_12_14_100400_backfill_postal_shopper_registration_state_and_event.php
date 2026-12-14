<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $warehouseStateId = DB::table('estados')
            ->whereRaw('TRIM(UPPER(nombre_estado)) = ?', ['ALMACEN'])
            ->value('id');

        if ($warehouseStateId) {
            DB::table('paquetes_int_postalshepper')
                ->whereNull('estados_id')
                ->update([
                    'estados_id' => (int) $warehouseStateId,
                    'updated_at' => now(),
                ]);
        }

        $registrationEventId = DB::table('eventos')
            ->whereRaw('TRIM(UPPER(nombre_evento)) = ?', ['REGISTRO POSTAL SHOPPER'])
            ->value('id');

        if (! $registrationEventId) {
            $registrationEventId = DB::table('eventos')->insertGetId([
                'nombre_evento' => 'REGISTRO POSTAL SHOPPER',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('paquetes_int_postalshepper')
            ->select(['id', 'codigo', 'user_id', 'created_at'])
            ->whereNotExists(function ($query) use ($registrationEventId): void {
                $query->selectRaw('1')
                    ->from('eventos_postal_shopper as evento_paquete')
                    ->whereColumn('evento_paquete.codigo', 'paquetes_int_postalshepper.codigo')
                    ->where('evento_paquete.evento_id', (int) $registrationEventId);
            })
            ->orderBy('id')
            ->chunkById(500, function ($packages) use ($registrationEventId): void {
                $now = now();
                $events = $packages->map(fn ($package) => [
                    'codigo' => (string) $package->codigo,
                    'evento_id' => (int) $registrationEventId,
                    'user_id' => (int) $package->user_id,
                    'created_at' => $package->created_at ?? $now,
                    'updated_at' => $package->created_at ?? $now,
                ])->all();

                if ($events !== []) {
                    DB::table('eventos_postal_shopper')->insert($events);
                }
            });
    }

    public function down(): void
    {
        // Preserve event history and package statuses if this migration is rolled back.
    }
};
