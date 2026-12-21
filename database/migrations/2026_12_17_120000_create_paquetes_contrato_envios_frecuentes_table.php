<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paquetes_contrato_envios_frecuentes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('paquetes_contrato_id')
                ->nullable()
                ->constrained('paquetes_contrato')
                ->nullOnDelete();
            $table->string('tipo_envio', 30);
            $table->string('nombre_r', 255);
            $table->string('telefono_r', 50);
            $table->text('contenido');
            $table->string('direccion_r', 255);
            $table->unsignedInteger('cantidad');
            $table->decimal('peso', 10, 3)->nullable();
            $table->string('nombre_d', 255);
            $table->string('telefono_d', 50);
            $table->string('destino', 255);
            $table->string('direccion_d', 255);
            $table->string('provincia', 255)->nullable();
            $table->timestamps();

            $table->index(
                ['user_id', 'tipo_envio', 'created_at'],
                'pc_envios_freq_user_tipo_created_idx'
            );
            $table->index(
                ['user_id', 'tipo_envio', 'nombre_r'],
                'pc_envios_freq_user_tipo_remitente_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paquetes_contrato_envios_frecuentes');
    }
};
