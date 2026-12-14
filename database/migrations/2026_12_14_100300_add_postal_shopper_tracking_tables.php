<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paquetes_int_postalshepper', function (Blueprint $table) {
            $table->foreignId('estados_id')
                ->nullable()
                ->constrained('estados')
                ->nullOnDelete();
        });

        Schema::create('eventos_postal_shopper', function (Blueprint $table) {
            $table->id();
            $table->string('codigo')->index();
            $table->foreignId('evento_id')->constrained('eventos')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eventos_postal_shopper');

        Schema::table('paquetes_int_postalshepper', function (Blueprint $table) {
            $table->dropConstrainedForeignId('estados_id');
        });
    }
};
