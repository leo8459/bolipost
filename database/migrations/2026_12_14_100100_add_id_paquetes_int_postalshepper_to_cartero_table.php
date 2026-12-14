<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cartero', function (Blueprint $table) {
            $table->foreignId('id_paquetes_int_postalshepper')
                ->nullable()
                ->constrained('paquetes_int_postalshepper')
                ->nullOnDelete();
            $table->unique('id_paquetes_int_postalshepper');
        });
    }

    public function down(): void
    {
        Schema::table('cartero', function (Blueprint $table) {
            $table->dropUnique(['id_paquetes_int_postalshepper']);
            $table->dropConstrainedForeignId('id_paquetes_int_postalshepper');
        });
    }
};
