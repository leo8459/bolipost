<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paquetes_int_postalshepper', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('codigo');
            $table->string('origen');
            $table->string('destino');
            $table->decimal('peso', 10, 3);
            $table->unsignedInteger('cantidad')->nullable();
            $table->string('direccion_de_origen')->nullable();
            $table->string('direccion_destinatario')->nullable();
            $table->string('provincia')->nullable();
            $table->timestamps();

            $table->index('codigo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paquetes_int_postalshepper');
    }
};
