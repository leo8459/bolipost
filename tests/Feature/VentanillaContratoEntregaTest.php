<?php

namespace Tests\Feature;

use App\Livewire\PaquetesEms;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Mockery;
use Tests\TestCase;

class VentanillaContratoEntregaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('estados', function (Blueprint $table) {
            $table->id();
            $table->string('nombre_estado');
        });
        Schema::create('eventos', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('eventos_contrato', function (Blueprint $table) {
            $table->id();
            $table->string('codigo');
            $table->foreignId('evento_id');
            $table->foreignId('user_id');
            $table->timestamps();
        });
        Schema::create('paquetes_contrato', function (Blueprint $table) {
            $table->id();
            $table->string('codigo');
            $table->foreignId('estados_id');
            foreach (['nombre_d', 'telefono_d', 'destino', 'direccion_d', 'peso'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });
        foreach (['paquetes_ems', 'solicitud_clientes'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table) {
                $table->id();
                foreach (['codigo', 'codigo_solicitud', 'barcode', 'nombre_destinatario', 'telefono_destinatario', 'ciudad', 'direccion', 'peso'] as $column) {
                    $table->string($column)->nullable();
                }
            });
        }
        Schema::create('cartero', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_paquetes_contrato')->unique();
            $table->foreignId('id_estados');
            $table->foreignId('id_user')->nullable();
            $table->string('recibido_por')->nullable();
            $table->text('descripcion')->nullable();
            $table->text('imagen')->nullable();
            $table->text('imagen_devolucion')->nullable();
            $table->timestamps();
        });

        DB::table('estados')->insert([
            ['id' => 17, 'nombre_estado' => 'VENTANILLA EMS'],
            ['id' => 27, 'nombre_estado' => 'ENTREGADO'],
        ]);
        DB::table('eventos')->insert(['id' => 316]);
        DB::table('paquetes_contrato')->insert([
            ['id' => 1, 'codigo' => 'C1', 'estados_id' => 17],
            ['id' => 2, 'codigo' => 'C2', 'estados_id' => 17],
        ]);
        DB::table('cartero')->insert([
            'id' => 11,
            'id_paquetes_contrato' => 2,
            'id_estados' => 17,
            'id_user' => 19,
            'imagen_devolucion' => 'devolucion-anterior.jpg',
        ]);
    }

    public function test_entrega_asigna_los_contratos_al_operador_con_foto_y_comprobante(): void
    {
        $response = $this->ventanilla()->confirmarEntregaVentanilla();

        $this->assertStringContainsString('guia-entrega-ventanilla-ems-', $response->headers->get('Content-Disposition'));
        $this->assertDatabaseCount('cartero', 2);

        $foto = DB::table('cartero')->where('id_paquetes_contrato', 1)->value('imagen');
        $this->assertStringStartsWith('data:image/', $foto);

        foreach ([1, 2] as $id) {
            $this->assertDatabaseHas('paquetes_contrato', ['id' => $id, 'estados_id' => 27]);
            $this->assertDatabaseHas('cartero', [
                'id_paquetes_contrato' => $id,
                'id_estados' => 27,
                'id_user' => 38,
                'recibido_por' => 'María Pérez',
                'descripcion' => 'Entrega en persona',
                'imagen' => $foto,
            ]);
            $this->assertDatabaseHas('eventos_contrato', ['codigo' => 'C'.$id, 'evento_id' => 316, 'user_id' => 38]);
        }

        $this->assertDatabaseHas('cartero', ['id' => 11, 'imagen_devolucion' => 'devolucion-anterior.jpg']);
    }

    public function test_confirma_solo_si_todos_los_contratos_siguen_en_ventanilla(): void
    {
        DB::table('paquetes_contrato')->where('id', 2)->update(['estados_id' => 27]);
        DB::table('cartero')->where('id', 11)->update(['id_estados' => 27, 'imagen' => 'entrega-anterior.jpg']);

        try {
            $this->ventanilla()->confirmarEntregaVentanilla();
            $this->fail('La confirmación debe rechazar un contrato ya entregado.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entregaVentanilla', $exception->errors());
        }

        $this->assertDatabaseHas('paquetes_contrato', ['id' => 1, 'estados_id' => 17]);
        $this->assertDatabaseMissing('cartero', ['id_paquetes_contrato' => 1]);
        $this->assertDatabaseHas('cartero', ['id' => 11, 'id_user' => 19, 'imagen' => 'entrega-anterior.jpg']);
        $this->assertDatabaseCount('eventos_contrato', 0);
    }

    private function ventanilla(): PaquetesEms
    {
        $operator = Mockery::mock(User::class)->makePartial();
        $operator->forceFill(['id' => 38, 'name' => 'Operador de ventanilla', 'ciudad' => 'LA PAZ']);
        $operator->shouldReceive('can')->with('feature.paquetes-ems.ventanilla.deliver')->andReturn(true);
        $this->actingAs($operator);

        Storage::fake('local');
        Storage::disk('local')->put(
            FileUploadConfiguration::path('entrega.png', false),
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9ZlS8AAAAASUVORK5CYII=')
        );

        $component = new PaquetesEms;
        $component->setId('ventanilla-de-contratos');
        $component->mode = 'ventanilla_ems';
        $component->selectedContratos = [1, 2];
        $component->entregaRecibidoPor = ' María Pérez ';
        $component->entregaDescripcion = ' Entrega en persona ';
        $component->entregaImagen = new TemporaryUploadedFile('entrega.png', 'local');

        return $component;
    }
}
