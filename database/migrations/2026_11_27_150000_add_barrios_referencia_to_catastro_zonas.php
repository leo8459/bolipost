<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catastro_zonas', function (Blueprint $table): void {
            $table->json('barrios_referencia')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('catastro_zonas', function (Blueprint $table): void {
            $table->dropColumn('barrios_referencia');
        });
    }
};
