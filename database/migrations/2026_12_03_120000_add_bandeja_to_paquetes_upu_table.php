<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paquetes_upu', function (Blueprint $table): void {
            $table->string('bandeja', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('paquetes_upu', function (Blueprint $table): void {
            $table->dropColumn('bandeja');
        });
    }
};
