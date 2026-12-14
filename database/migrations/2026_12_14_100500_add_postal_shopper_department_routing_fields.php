<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paquetes_int_postalshepper', function (Blueprint $table) {
            $table->string('destino_original')->nullable()->after('destino');
            $table->string('cod_especial')->nullable()->index();
            $table->timestamp('envio_cn33')->nullable();
        });

        DB::table('paquetes_int_postalshepper')
            ->whereNull('destino_original')
            ->update(['destino_original' => DB::raw('destino')]);
    }

    public function down(): void
    {
        Schema::table('paquetes_int_postalshepper', function (Blueprint $table) {
            $table->dropColumn(['destino_original', 'cod_especial', 'envio_cn33']);
        });
    }
};
