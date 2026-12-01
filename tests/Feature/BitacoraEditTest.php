<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureAclPermissionsSynced;
use App\Http\Middleware\EnsureEmpresaContractUsersActive;
use App\Http\Middleware\RegistrarAuditoria;
use App\Models\Bitacora;
use App\Models\User;
use App\Services\BitacoraFacturaQrService;
use App\Support\BitacoraSpecialCode;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BitacoraEditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            EnsureAclPermissionsSynced::class,
            EnsureEmpresaContractUsersActive::class,
            RegistrarAuditoria::class,
        ]);

        (require database_path('migrations/0001_01_01_000000_create_users_table.php'))->up();
        (require database_path('migrations/2026_03_10_000010_add_alias_to_users_table.php'))->up();
        (require database_path('migrations/2025_06_11_195557_create_permission_tables.php'))->up();
        Schema::table('users', fn (Blueprint $table) => $table->json('regionales')->nullable());

        foreach (['paquetes_ems' => 'origen', 'paquetes_contrato' => 'origen', 'paquetes_ordi' => 'ciudad', 'paquetes_certi' => 'cuidad'] as $tableName => $regionalColumn) {
            Schema::create($tableName, function (Blueprint $table) use ($tableName, $regionalColumn) {
                $table->id();
                $table->string('codigo');
                $table->string($regionalColumn);
                $table->string('cod_especial')->nullable();
                $table->decimal('peso', 10, 3)->nullable();
                if ($tableName === 'paquetes_ems') {
                    $table->string('ciudad')->nullable();
                }
                if ($tableName === 'paquetes_contrato') {
                    $table->string('destino')->nullable();
                }
            });
            DB::table($tableName)->insert(['id' => 1, 'codigo' => 'PAQUETE-1', $regionalColumn => 'LA PAZ']);
        }

        (require database_path('migrations/2026_03_14_000001_create_bitacoras_table.php'))->up();
        (require database_path('migrations/2026_03_16_000001_add_ordi_and_certi_to_bitacoras_table.php'))->up();
        (require database_path('migrations/2026_07_02_180000_add_qr_factura_fields_to_bitacoras_table.php'))->up();

        $editor = User::factory()->create(['ciudad' => 'LA PAZ']);
        $editor->givePermissionTo(
            Permission::create(['name' => 'bitacoras.index']),
            Permission::create(['name' => 'feature.bitacoras.index.edit']),
        );
        $this->actingAs($editor);
    }

    public function test_edits_all_data_of_a_historical_bitacora(): void
    {
        $bitacora = Bitacora::create(['cod_especial' => 'ANTERIOR', 'user_id' => auth()->id(), 'peso' => 800]);
        $responsable = User::factory()->create(['ciudad' => 'LA PAZ']);

        $this->get(route('bitacoras.edit', $bitacora))
            ->assertOk()
            ->assertSee('Editar bitácora #'.$bitacora->id)
            ->assertSee('name="transportadora"', false)
            ->assertSee('name="qr_datos"', false)
            ->assertDontSee('name="tipo_transporte"', false);

        $fields = [
            'cod_especial' => 'codigo-corregido',
            'user_id' => $responsable->id,
            'created_at' => '2026-10-01T07:30:15',
            'paquetes_ems_id' => 1,
            'paquetes_contrato_id' => 1,
            'paquetes_ordi_id' => 1,
            'paquetes_certi_id' => 1,
            'transportadora' => 'transportes prueba',
            'provincia' => 'murillo',
            'factura' => 'F-42',
            'precio_total' => '123.45',
            'peso' => '799.550',
            'qr_url' => 'https://example.com/factura',
            'qr_texto' => 'Contenido corregido',
            'qr_datos' => '{"numero_factura":"F-42"}',
            'factura_fecha_emision' => '2026-10-01T06:20:22',
            'factura_nit_emisor' => '123456789',
            'factura_cuf' => 'CUF-42',
            'factura_razon_social' => 'Emisor de prueba',
            'factura_cliente' => 'Cliente de prueba',
            'factura_direccion' => 'Dirección corregida',
        ];

        $this->put(route('bitacoras.update', $bitacora), $fields)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('bitacoras.index'));

        $this->assertDatabaseHas('bitacoras', array_replace($fields, [
            'id' => $bitacora->id,
            'cod_especial' => 'CODIGO-CORREGIDO',
            'created_at' => '2026-10-01 07:30:15',
            'transportadora' => 'TRANSPORTES PRUEBA',
            'provincia' => 'MURILLO',
            'factura_fecha_emision' => '2026-10-01 06:20:22',
        ]));
    }

    public function test_omitted_fields_are_preserved_and_optional_values_can_be_cleared(): void
    {
        $bitacora = Bitacora::create([
            'cod_especial' => 'HISTORICO',
            'user_id' => auth()->id(),
            'factura' => 'F-1',
            'factura_cliente' => 'Cliente',
            'factura_fecha_emision' => '2026-10-01 08:00:00',
            'qr_datos' => ['numero_factura' => 'F-1'],
        ]);
        Bitacora::create(['cod_especial' => 'HISTORICO', 'user_id' => auth()->id()]);

        $this->put(route('bitacoras.update', $bitacora), ['cod_especial' => 'HISTORICO', 'factura' => null])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('bitacoras.index'));

        $bitacora->refresh();
        $this->assertNull($bitacora->factura);
        $this->assertSame('Cliente', $bitacora->factura_cliente);
        $this->assertSame('2026-10-01 08:00:00', $bitacora->factura_fecha_emision->format('Y-m-d H:i:s'));
        $this->assertSame(['numero_factura' => 'F-1'], $bitacora->qr_datos);
    }

    public function test_validates_changes_and_keeps_department_access(): void
    {
        $bitacora = Bitacora::create(['cod_especial' => 'EDITABLE', 'user_id' => auth()->id()]);
        $otroUsuario = User::factory()->create(['ciudad' => 'SUCRE']);
        $otraBitacora = Bitacora::create(['cod_especial' => 'OTRA', 'user_id' => $otroUsuario->id]);

        $this->putJson(route('bitacoras.update', $bitacora), [
            'cod_especial' => 'otra',
            'user_id' => $otroUsuario->id,
            'paquetes_ems_id' => 99,
            'peso' => 701,
            'qr_datos' => '42',
        ])->assertUnprocessable()->assertJsonValidationErrors(['cod_especial', 'user_id', 'paquetes_ems_id', 'peso', 'qr_datos']);

        $this->get(route('bitacoras.edit', $otraBitacora))->assertNotFound();
        $this->putJson(route('bitacoras.update', $otraBitacora), ['factura' => 'F-9'])->assertNotFound();
    }

    public function test_the_list_links_to_incomplete_and_historical_records(): void
    {
        $older = Bitacora::create(['cod_especial' => 'HISTORICO', 'user_id' => auth()->id()]);
        Bitacora::create(['cod_especial' => 'HISTORICO', 'user_id' => auth()->id(), 'precio_total' => 25]);
        $incomplete = Bitacora::create(['cod_especial' => 'INCOMPLETO', 'user_id' => auth()->id()]);

        $this->get(route('bitacoras.index'))
            ->assertOk()
            ->assertSee(route('bitacoras.edit', $incomplete))
            ->assertSee(route('bitacoras.edit', $older));
    }

    public function test_registration_rejects_a_code_registered_while_processing_the_invoice(): void
    {
        auth()->user()->assignRole(Role::create(['name' => config('acl.super_admin_role')]));
        $disk = Storage::fake('public');
        foreach (['paquetes_ems', 'paquetes_contrato'] as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->decimal('precio', 10, 2)->nullable());
        }
        Schema::create('paquetes_int', function (Blueprint $table) {
            $table->id();
            $table->string('cod_especial');
            $table->decimal('peso', 10, 3)->nullable();
            $table->decimal('precio', 10, 2)->nullable();
        });
        DB::table('paquetes_ems')->where('id', 1)->update(['cod_especial' => 'LPZ-DUPLICADO']);

        $this->mock(BitacoraFacturaQrService::class)->shouldReceive('extractFromUploadedFile')->once()->andReturnUsing(function () {
            Bitacora::create(['cod_especial' => ' lpz-duplicado ', 'user_id' => auth()->id()]);

            return ['success' => false];
        });

        $this->from(route('bitacoras.create'))->post(route('bitacoras.store'), [
            'cod_especial' => 'LPZ-DUPLICADO',
            'tipo_transporte' => 'aereo',
            'factura' => 'F-002',
            'precio_total' => 20,
            'peso' => 1,
            'imagen_factura' => UploadedFile::fake()->create('factura.pdf', 10, 'application/pdf'),
        ])->assertRedirect(route('bitacoras.create'))
            ->assertSessionHasErrors(['cod_especial' => BitacoraSpecialCode::DUPLICATE_MESSAGE]);

        $this->assertDatabaseCount('bitacoras', 1);
        $this->assertSame([], $disk->allFiles('bitacoras/facturas'));
    }

    public function test_only_the_administrator_can_use_the_missing_route_filter(): void
    {
        auth()->user()->assignRole(Role::create(['name' => 'administrador_operaciones']));

        $this->get(route('bitacoras.index'))->assertOk()->assertDontSee('Ver sin origen ni destino');

        foreach (['bitacoras.index', 'bitacoras.export-pdf', 'bitacoras.export-excel'] as $route) {
            $this->get(route($route, ['sin_origen_ni_destino' => 1]))->assertForbidden();
        }
    }

    public function test_the_missing_route_filter_shows_only_bitacoras_without_both_departments(): void
    {
        auth()->user()->assignRole(Role::create(['name' => config('acl.super_admin_role')]));

        $destinoSinOrigen = DB::table('paquetes_ems')->insertGetId([
            'codigo' => 'EMS-SOLO-DESTINO', 'origen' => ' ', 'ciudad' => 'ORURO',
        ]);
        DB::table('paquetes_contrato')->where('id', 1)->update(['cod_especial' => 'RUTA-POR-CN33']);

        $base = ['user_id' => auth()->id(), 'precio_total' => 20, 'peso' => 2, 'created_at' => '2026-06-10 10:00:00'];
        Bitacora::forceCreate($base + ['cod_especial' => 'AMBOS-FALTANTES']);
        Bitacora::forceCreate($base + ['cod_especial' => 'SOLO-ORIGEN', 'paquetes_ems_id' => 1]);
        Bitacora::forceCreate($base + ['cod_especial' => 'SOLO-DESTINO', 'paquetes_ems_id' => $destinoSinOrigen]);
        Bitacora::forceCreate($base + ['cod_especial' => 'RUTA-POR-CN33']);
        Bitacora::forceCreate($base + ['cod_especial' => 'RUTA-COMPLETADA']);
        Bitacora::forceCreate($base + ['cod_especial' => 'RUTA-COMPLETADA', 'paquetes_ems_id' => 1]);
        Bitacora::forceCreate(['created_at' => '2026-06-09 10:00:00', 'cod_especial' => 'FUERA-DEL-RANGO'] + $base);

        $this->get(route('bitacoras.index'))->assertOk()->assertSee('Ver sin origen ni destino');

        $this->get(route('bitacoras.index', [
            'sin_origen_ni_destino' => 1,
            'fecha_desde' => '2026-06-10',
            'departamento_origen' => 'LA PAZ',
        ]))->assertOk()
            ->assertSee('Quitar filtro sin origen ni destino')
            ->assertSee('type="hidden" name="sin_origen_ni_destino" value="1"', false)
            ->assertSee('AMBOS-FALTANTES')
            ->assertDontSee('SOLO-ORIGEN')
            ->assertDontSee('SOLO-DESTINO')
            ->assertDontSee('RUTA-POR-CN33')
            ->assertDontSee('RUTA-COMPLETADA')
            ->assertDontSee('FUERA-DEL-RANGO');
    }

    public function test_replacing_and_removing_the_file_preserves_manual_invoice_data(): void
    {
        $disk = Storage::fake('public');
        $previousFile = 'bitacoras/facturas/anterior.pdf';
        $disk->put($previousFile, 'archivo anterior');
        $bitacora = Bitacora::create([
            'cod_especial' => 'ARCHIVO',
            'user_id' => auth()->id(),
            'imagen_factura' => $previousFile,
        ]);
        $this->mock(BitacoraFacturaQrService::class)
            ->shouldReceive('extractFromUploadedFile')->once()->andReturn([
                'success' => true,
                'qr_url' => 'https://example.com/qr',
                'invoice_data' => ['numero_factura' => 'QR-1', 'nit_emisor' => '1234567'],
            ]);

        $this->post(route('bitacoras.update', $bitacora), [
            '_method' => 'PUT',
            'imagen_factura' => UploadedFile::fake()->create('factura.pdf', 10, 'application/pdf'),
            'leer_qr_archivo' => '1',
            'factura' => 'MANUAL-1',
            'factura_nit_emisor' => null,
        ])->assertSessionHasNoErrors()->assertRedirect(route('bitacoras.index'));

        $bitacora->refresh();
        $newFile = $bitacora->imagen_factura;
        $disk->assertMissing($previousFile)->assertExists($newFile);
        $this->assertSame('MANUAL-1', $bitacora->factura);
        $this->assertSame('1234567', $bitacora->factura_nit_emisor);

        $this->post(route('bitacoras.update', $bitacora), [
            '_method' => 'PUT',
            'imagen_factura' => UploadedFile::fake()->create('factura.pdf', 10, 'application/pdf'),
            'quitar_imagen_factura' => '1',
        ])->assertSessionHasErrors('imagen_factura');
        $disk->assertExists($newFile);

        $this->put(route('bitacoras.update', $bitacora), ['quitar_imagen_factura' => '1'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('bitacoras.index'));

        $disk->assertMissing($newFile);
        $this->assertNull($bitacora->fresh()->imagen_factura);
    }
}
