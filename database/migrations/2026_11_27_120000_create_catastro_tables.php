<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catastro_zonas', function (Blueprint $table): void {
            $table->id();
            $table->string('municipio', 6);
            $table->string('nombre', 120);
            $table->text('descripcion')->nullable();
            $table->json('geometria')->nullable();
            $table->timestamps();
            $table->unique(['municipio', 'nombre']);
            $table->unique(['id', 'municipio']);
        });

        Schema::create('catastro_terrenos', function (Blueprint $table): void {
            $table->id();
            $table->string('municipio', 6);
            $table->foreignId('zona_id')->nullable();
            $table->string('nombre', 160);
            $table->string('codigo_catastral', 80)->nullable();
            $table->string('direccion', 250)->nullable();
            $table->decimal('superficie_m2', 14, 2)->nullable();
            $table->decimal('latitud', 9, 6)->nullable();
            $table->decimal('longitud', 9, 6)->nullable();
            $table->text('observaciones')->nullable();
            $table->json('geometria')->nullable();
            $table->json('campos')->nullable();
            $table->timestamps();
            $table->foreign(['zona_id', 'municipio'])->references(['id', 'municipio'])->on('catastro_zonas');
            $table->index(['municipio', 'zona_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catastro_terrenos');
        Schema::dropIfExists('catastro_zonas');
    }
};
