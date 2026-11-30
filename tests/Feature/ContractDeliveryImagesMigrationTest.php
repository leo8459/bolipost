<?php

namespace Tests\Feature;

use App\Http\Controllers\DeliveryImageController;
use App\Models\Recojo;
use App\Support\ContractDeliveryImage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ContractDeliveryImagesMigrationTest extends TestCase
{
    public function test_migration_preserves_historical_and_distinct_contract_images(): void
    {
        Schema::create('estados', function (Blueprint $table) {
            $table->id();
            $table->string('nombre_estado');
        });
        Schema::create('paquetes_contrato', function (Blueprint $table) {
            $table->id();
            $table->string('codigo');
            $table->foreignId('estados_id')->nullable();
            $table->text('imagen')->nullable();
            $table->timestamps();
        });
        Schema::create('cartero', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_paquetes_contrato')->nullable()->unique();
            $table->foreignId('id_estados');
            $table->foreignId('id_user')->nullable();
            $table->text('foto')->nullable();
            $table->text('imagen')->nullable();
            $table->text('imagen_devolucion')->nullable();
            $table->timestamps();
        });
        DB::table('estados')->insert([
            ['id' => 1, 'nombre_estado' => 'ENTREGADO'],
            ['id' => 2, 'nombre_estado' => 'DEVOLUCION'],
            ['id' => 3, 'nombre_estado' => 'SOLICITUD'],
        ]);
        $deliveryImage = 'data:image/jpeg;base64,'.base64_encode('entrega-del-contrato');
        DB::table('paquetes_contrato')->insert([
            ['id' => 1, 'codigo' => 'C1', 'estados_id' => 1, 'imagen' => $deliveryImage],
            ['id' => 2, 'codigo' => 'C2', 'estados_id' => 1, 'imagen' => 'duplicada.jpg'],
            ['id' => 3, 'codigo' => 'C3', 'estados_id' => 2, 'imagen' => 'devolucion.jpg'],
            ['id' => 4, 'codigo' => 'C4', 'estados_id' => 1, 'imagen' => 'foto-anterior.jpg'],
            ['id' => 5, 'codigo' => 'C5', 'estados_id' => 2, 'imagen' => 'devolucion-sin-asignar.jpg'],
            ['id' => 6, 'codigo' => 'C6', 'estados_id' => 1, 'imagen' => null],
            ['id' => 7, 'codigo' => 'C7', 'estados_id' => 1, 'imagen' => null],
        ]);
        DB::table('cartero')->insert([
            ['id_paquetes_contrato' => 2, 'id_estados' => 1, 'imagen' => 'duplicada.jpg', 'foto' => null],
            ['id_paquetes_contrato' => 3, 'id_estados' => 2, 'imagen' => 'entrega-previa.jpg', 'foto' => null],
            ['id_paquetes_contrato' => 4, 'id_estados' => 1, 'imagen' => 'foto-cartero.jpg', 'foto' => null],
            ['id_paquetes_contrato' => 6, 'id_estados' => 1, 'imagen' => null, 'foto' => 'foto-campo-antiguo.jpg'],
        ]);

        $migration = require database_path('migrations/2026_11_30_100000_move_contract_delivery_images_to_cartero.php');
        $migration->up();

        $this->assertFalse(Schema::hasColumn('paquetes_contrato', 'imagen'));
        $this->assertDatabaseHas('cartero', ['id_paquetes_contrato' => 1, 'imagen' => $deliveryImage, 'id_user' => null]);
        $this->assertDatabaseHas('cartero', ['id_paquetes_contrato' => 2, 'imagen' => 'duplicada.jpg', 'imagen_contrato_anterior' => null]);
        $this->assertDatabaseHas('cartero', ['id_paquetes_contrato' => 3, 'imagen' => 'entrega-previa.jpg', 'imagen_devolucion' => 'devolucion.jpg']);
        $this->assertDatabaseHas('cartero', ['id_paquetes_contrato' => 4, 'imagen' => 'foto-cartero.jpg', 'imagen_contrato_anterior' => 'foto-anterior.jpg']);
        $this->assertDatabaseHas('cartero', ['id_paquetes_contrato' => 5, 'imagen_devolucion' => 'devolucion-sin-asignar.jpg', 'imagen' => null]);
        $this->assertDatabaseHas('cartero', ['id_paquetes_contrato' => 6, 'imagen' => 'foto-campo-antiguo.jpg']);
        $this->assertDatabaseMissing('cartero', ['id_paquetes_contrato' => 7]);

        $contract = Recojo::query()->withDeliveryImages()->findOrFail(1);
        $this->assertSame('C1', $contract->codigo);
        $this->assertSame(1, (int) $contract->imagen_entrega);
        $this->assertNull($contract->imagen_devolucion);

        $controller = app(DeliveryImageController::class);
        $this->assertSame('entrega-del-contrato', $controller->package('contrato', 1)->getContent());
        $this->assertSame('entrega-del-contrato', $controller->event('eventos_contrato', 'c1')->getContent());

        ContractDeliveryImage::store(Recojo::query()->findOrFail(7), 'nueva-foto.jpg');
        $this->assertDatabaseHas('cartero', ['id_paquetes_contrato' => 7, 'imagen' => 'nueva-foto.jpg', 'id_user' => null]);

        $migration->down();
        $this->assertDatabaseHas('paquetes_contrato', ['id' => 4, 'imagen' => 'foto-anterior.jpg']);
        $this->assertDatabaseHas('paquetes_contrato', ['id' => 7, 'imagen' => 'nueva-foto.jpg']);
    }
}
