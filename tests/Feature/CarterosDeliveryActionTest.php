<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CarterosDeliveryActionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $this->assertSame('sqlite', DB::getDriverName());
        $this->assertSame(':memory:', DB::getDatabaseName());
        $user = new User();
        $user->id = 7;
        $user->setRelation('roles', collect([['name' => config('acl.super_admin_role', 'administrador')]]));
        $this->actingAs($user);

        Schema::create('estados', function (Blueprint $table) {
            $table->id();
            $table->string('nombre_estado');
        });
        foreach ([13 => 'CARTERO', 14 => 'PROVINCIA', 27 => 'ENTREGADO', 28 => 'RECIBIDO', 29 => 'DEVOLUCION'] as $id => $name) {
            DB::table('estados')->insert(['id' => $id, 'nombre_estado' => $name]);
        }
        Schema::create('eventos', fn (Blueprint $table) => $table->id());
        DB::table('eventos')->insert([['id' => 315], ['id' => 316]]);
    }

    public static function services(): array
    {
        return [
            'CONTRATO' => ['paquetes_contrato', 'estados_id', 'id_paquetes_contrato', 'eventos_contrato'],
            'EMS' => ['paquetes_ems', 'estado_id', 'id_paquetes_ems', 'eventos_ems'],
            'CERTI' => ['paquetes_certi', 'fk_estado', 'id_paquetes_certi', 'eventos_certi'],
            'ORDI' => ['paquetes_ordi', 'fk_estado', 'id_paquetes_ordi', 'eventos_ordi'],
            'SOLICITUD' => ['solicitud_clientes', 'estado_id', 'id_solicitud_cliente', 'eventos_tiktoker'],
            'POSTAL_SHOPPER' => ['paquetes_int_postalshepper', 'estados_id', 'id_paquetes_int_postalshepper', 'eventos_postal_shopper'],
        ];
    }

    private function seedPackage(string $type = 'CONTRATO', int $state = 13): void
    {
        [$packages, $column, $foreignKey, $events] = self::services()[$type];
        Schema::create($packages, function (Blueprint $table) use ($type, $column) {
            $table->id();
            $table->integer($column);
            if ($type === 'SOLICITUD') {
                $table->string('codigo_solicitud')->nullable();
                $table->string('barcode');
                $table->string('recepcionado_por')->nullable();
                $table->text('observacion')->nullable();
            } else {
                $table->string('codigo');
            }
            $table->text('imagen')->nullable();
            $table->timestamps();
        });
        Schema::create($events, function (Blueprint $table) {
            $table->id();
            $table->string('codigo');
            $table->integer('evento_id');
            $table->integer('user_id');
            $table->timestamps();
        });
        Schema::create('cartero', function (Blueprint $table) use ($foreignKey) {
            $table->id();
            $table->integer($foreignKey);
            $table->integer('id_user');
            $table->integer('id_estados');
            $table->integer('intento')->default(0);
            $table->string('recibido_por')->nullable();
            $table->text('descripcion')->nullable();
            $table->text('imagen')->nullable();
            $table->text('imagen_devolucion')->nullable();
            $table->timestamps();
        });
        DB::table($packages)->insert([
            'id' => 15, $column => $state, ($type === 'SOLICITUD' ? 'barcode' : 'codigo') => 'ABC15',
        ]);
        DB::table('cartero')->insert(['id' => 90, $foreignKey => 15, 'id_user' => 7, 'id_estados' => $state]);
    }

    private function payload(string $type = 'CONTRATO'): array
    {
        return [
            'tipo_paquete' => $type, 'id' => 15, 'recibido_por' => 'Ana', 'descripcion' => 'En mano',
            'fecha_entrega' => '2025-01-01T12:30', 'foto' => UploadedFile::fake()->image('foto.jpg'),
        ];
    }

    #[DataProvider('services')]
    public function test_delivery_verifies_both_states_and_a_new_event(string $packages, string $column, string $foreignKey, string $events): void
    {
        $type = $this->dataName();
        $this->seedPackage($type);
        $this->postJson('/carteros/entrega', $this->payload($type))
            ->assertOk()->assertJsonPath('success', true)->assertJsonPath('estado', 'ENTREGADO')
            ->assertJsonPath('redirect', route('carteros.cartero'));
        $this->assertDatabaseHas($packages, ['id' => 15, $column => 27]);
        $this->assertDatabaseHas('cartero', [$foreignKey => 15, 'id_estados' => 27, 'recibido_por' => 'Ana']);
        $this->assertDatabaseHas($events, [
            'codigo' => 'ABC15', 'evento_id' => 316, 'user_id' => 7, 'created_at' => '2025-01-01 12:30:00',
        ]);
        if ($type === 'SOLICITUD') {
            $this->assertDatabaseHas($packages, ['recepcionado_por' => 'Ana', 'observacion' => 'En mano']);
        }
        $this->postJson('/carteros/entrega', $this->payload($type))->assertConflict();
        $this->assertDatabaseCount($events, 1);
    }

    public function test_silent_event_failure_rolls_back_and_allows_retry(): void
    {
        $this->seedPackage();
        Storage::fake('public');
        Storage::disk('public')->put('foto.jpg', 'anterior');
        DB::table('cartero')->update(['imagen' => 'foto.jpg']);
        DB::unprepared('CREATE TRIGGER remove_event AFTER INSERT ON eventos_contrato
            BEGIN DELETE FROM eventos_contrato WHERE id = NEW.id; END');
        $this->postJson('/carteros/entrega', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('evento');
        $this->assertDatabaseHas('paquetes_contrato', ['estados_id' => 13]);
        $this->assertDatabaseHas('cartero', ['id_estados' => 13, 'imagen' => 'foto.jpg', 'recibido_por' => null]);
        Storage::disk('public')->assertExists('foto.jpg');
        DB::unprepared('DROP TRIGGER remove_event');
        $this->postJson('/carteros/entrega', $this->payload())->assertOk();
        $this->assertDatabaseCount('eventos_contrato', 1);
        Storage::disk('public')->assertMissing('foto.jpg');
    }

    public function test_changed_state_after_event_insertion_rolls_back_everything(): void
    {
        $this->seedPackage();
        DB::unprepared('CREATE TRIGGER revert_state AFTER INSERT ON eventos_contrato
            BEGIN UPDATE paquetes_contrato SET estados_id = 13; END');
        $this->postJson('/carteros/entrega', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('estado');
        $this->assertDatabaseHas('cartero', ['id_estados' => 13, 'imagen' => null]);
        $this->assertDatabaseCount('eventos_contrato', 0);
    }

    public function test_ignored_assignment_update_cancels_delivery(): void
    {
        $this->seedPackage();
        DB::unprepared('CREATE TRIGGER skip_assignment BEFORE UPDATE ON cartero BEGIN SELECT RAISE(IGNORE); END');
        $this->postJson('/carteros/entrega', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('estado');
        $this->assertDatabaseHas('paquetes_contrato', ['estados_id' => 13]);
        $this->assertDatabaseCount('eventos_contrato', 0);
    }

    public function test_package_update_affecting_zero_rows_cannot_create_an_event(): void
    {
        $this->seedPackage();
        DB::unprepared('CREATE TRIGGER skip_state BEFORE UPDATE ON paquetes_contrato BEGIN SELECT RAISE(IGNORE); END');
        $this->postJson('/carteros/entrega', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('estado');
        $this->assertDatabaseHas('cartero', ['id_estados' => 13, 'imagen' => null]);
        $this->assertDatabaseCount('eventos_contrato', 0);
    }

    public function test_missing_code_or_stale_package_cannot_be_delivered(): void
    {
        $this->seedPackage();
        DB::table('paquetes_contrato')->update(['codigo' => '  ']);
        $this->postJson('/carteros/entrega', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('id');
        DB::table('paquetes_contrato')->update(['codigo' => 'ABC15', 'estados_id' => 28]);
        $this->postJson('/carteros/entrega', $this->payload())->assertConflict();
        $this->assertDatabaseHas('cartero', ['id_estados' => 13]);
        $this->assertDatabaseCount('eventos_contrato', 0);
    }

    public function test_round_trip_returns_to_warehouse(): void
    {
        $this->seedPackage('CONTRATO', 14);
        $this->postJson('/carteros/entrega/ida-vuelta', $this->payload())->assertOk()->assertJsonPath('estado', 'RECIBIDO');
        $this->assertDatabaseHas('paquetes_contrato', ['estados_id' => 28]);
        $this->assertDatabaseHas('cartero', ['id_estados' => 28]);
        $this->assertDatabaseHas('eventos_contrato', ['evento_id' => 316]);
    }

    public function test_attempt_rolls_back_on_database_error_and_can_be_retried_once(): void
    {
        $this->seedPackage();
        $payload = ['id' => 15, 'tipo_paquete' => 'CONTRATO', 'foto' => UploadedFile::fake()->image('foto.jpg')];
        DB::unprepared("CREATE TRIGGER fail_event BEFORE INSERT ON eventos_contrato BEGIN SELECT RAISE(ABORT, 'fail'); END");
        $this->postJson('/carteros/entrega/intento', $payload)->assertStatus(503)->assertJsonValidationErrors('entrega');
        $this->assertDatabaseHas('cartero', ['id_estados' => 13, 'intento' => 0, 'imagen_devolucion' => null]);
        $this->assertDatabaseHas('paquetes_contrato', ['estados_id' => 13]);
        DB::unprepared('DROP TRIGGER fail_event');
        $this->postJson('/carteros/entrega/intento', $payload)->assertOk()->assertJsonPath('estado', 'DEVOLUCION');
        $this->assertDatabaseHas('cartero', ['id_estados' => 29, 'intento' => 1]);
        $this->assertDatabaseHas('eventos_contrato', ['evento_id' => 315]);
        $this->postJson('/carteros/entrega/intento', $payload)->assertConflict();
        $this->assertDatabaseCount('eventos_contrato', 1);
    }
}
