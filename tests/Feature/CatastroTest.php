<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureAclPermissionsSynced;
use App\Http\Middleware\EnsureEmpresaContractUsersActive;
use App\Http\Middleware\RegistrarAuditoria;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CatastroTest extends TestCase
{
    private const PASSWORD = 'clave-de-prueba';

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
        (require database_path('migrations/2026_11_27_120000_create_catastro_tables.php'))->up();
        (require database_path('migrations/2026_11_27_130000_add_zona_referencia_to_catastro_terrenos.php'))->up();
        (require database_path('migrations/2026_11_27_140000_create_catastro_zona_carteros_table.php'))->up();
        (require database_path('migrations/2026_11_27_150000_add_barrios_referencia_to_catastro_zonas.php'))->up();
        config(['catastro.password_hash' => Hash::make(self::PASSWORD)]);
    }

    public function test_only_an_administrator_with_an_unlocked_session_can_access_records(): void
    {
        $this->getJson(route('catastro.registros'))->assertUnauthorized();
        $usuario = User::factory()->make(['id' => 14]);
        $this->actingAs($usuario)->post(route('catastro.unlock'), ['password' => self::PASSWORD])->assertForbidden();

        $this->actingAs($this->administrador());
        $this->get(route('catastro.index'))->assertOk()->assertSee('Contraseña del catastro')->assertDontSee('catastro-map');
        $this->getJson(route('catastro.registros'))->assertStatus(423);
        $this->putJson(route('catastro.terrenos.update', 99), [])->assertStatus(423);

        $this->from(route('catastro.index'))->post(route('catastro.unlock'), ['password' => 'incorrecta'])
            ->assertSessionHasErrors('password')->assertSessionMissing('_old_input.password');
        $this->getJson(route('catastro.registros'))->assertStatus(423);
        $this->desbloquear();
        $this->get(route('catastro.index'))->assertOk()->assertSee('Catastro de Bolivia')->assertSee('343 unidades')
            ->assertSee('data-departamento-inicial=""', false);
        $this->getJson(route('catastro.registros'))->assertOk()->assertJson(['zonas' => [], 'terrenos' => []]);

        $this->travel(31)->minutes();
        $this->getJson(route('catastro.registros'))->assertStatus(423);
        $this->desbloquear();
        $this->post(route('catastro.lock'))->assertRedirect(route('catastro.index'));
        $this->getJson(route('catastro.registros'))->assertStatus(423);

        $this->withSession(['impersonator_id' => 14])->getJson(route('catastro.registros'))->assertForbidden();
    }

    public function test_initial_department_matches_the_users_registered_regional(): void
    {
        $usuario = $this->administrador();
        $this->actingAs($usuario);
        $this->desbloquear();

        foreach (['LA PAZ' => '02', ' Potosí ' => '05', 'SUCRE' => '01', 'TRINIDAD' => '08', 'COBIJA' => '09'] as $ciudad => $codigo) {
            $usuario->ciudad = $ciudad;
            $this->get(route('catastro.index'))->assertOk()
                ->assertSee('data-departamento-inicial="'.$codigo.'"', false);
        }

        $usuario->ciudad = null;
        $usuario->regionales = ['ORURO', 'TARIJA'];
        $this->get(route('catastro.index'))->assertOk()->assertSee('data-departamento-inicial="04"', false);
    }

    public function test_zones_and_parcels_are_editable_and_grouped_under_the_correct_municipality(): void
    {
        $this->actingAs($this->administrador());
        $this->desbloquear();

        $vertices = [
            ['lat' => -16.50, 'lng' => -68.15],
            ['lat' => -16.51, 'lng' => -68.15],
            ['lat' => -16.51, 'lng' => -68.14],
        ];
        $zona = $this->postJson(route('catastro.zonas.store'), [
            'municipio' => '020101', 'nombre' => 'Zona de prueba', 'geometria' => $vertices,
        ])->assertSuccessful()->json('id');

        $this->putJson(route('catastro.zonas.update', $zona), ['municipio' => '010101', 'nombre' => 'Traslado'])
            ->assertUnprocessable()->assertJsonValidationErrors('municipio');
        $this->putJson(route('catastro.zonas.update', $zona), ['municipio' => '020101', 'nombre' => 'Zona editada', 'geometria' => $vertices])
            ->assertOk()->assertJsonPath('nombre', 'Zona editada');

        $terreno = [
            'municipio' => '020101', 'zona_id' => $zona, 'nombre' => 'Terreno de prueba', 'codigo_catastral' => 'LP-15',
            'direccion' => 'Calle de prueba', 'superficie_m2' => 380, 'geometria' => $vertices,
            'campos' => [['nombre' => 'Uso', 'valor' => 'Residencial']],
        ];
        $this->postJson(route('catastro.terrenos.store'), ['municipio' => '010101'] + $terreno)
            ->assertUnprocessable()->assertJsonValidationErrors('zona_id');
        $this->postJson(route('catastro.terrenos.store'), ['geometria' => array_fill(0, 3, $vertices[0])] + $terreno)
            ->assertUnprocessable()->assertJsonValidationErrors('geometria');

        $id = $this->postJson(route('catastro.terrenos.store'), $terreno)
            ->assertSuccessful()->assertJsonPath('campos.0.valor', 'Residencial')->json('id');
        $this->putJson(route('catastro.terrenos.update', $id), [
            'geometria' => null, 'latitud' => -16.5, 'longitud' => -68.15,
            'campos' => [['nombre' => 'Uso', 'valor' => 'Comercial']],
        ] + $terreno)->assertOk()->assertJsonPath('zona_id', $zona);

        $this->getJson(route('catastro.registros'))->assertOk()
            ->assertJsonPath('zonas.0.nombre', 'Zona editada')
            ->assertJsonPath('terrenos.0.latitud', -16.5)
            ->assertJsonPath('terrenos.0.geometria', null)
            ->assertJsonPath('terrenos.0.campos.0.valor', 'Comercial');
    }

    public function test_a_reference_neighborhood_can_be_assigned_and_changed_without_mixing_zones(): void
    {
        $this->actingAs($this->administrador());
        $this->desbloquear();

        $terreno = [
            'municipio' => '020101', 'nombre' => 'Terreno de prueba',
            'latitud' => -16.52, 'longitud' => -68.11, 'zona_referencia' => '020101-obrajes',
        ];
        $this->postJson(route('catastro.terrenos.store'), ['municipio' => '010101'] + $terreno)
            ->assertUnprocessable()->assertJsonValidationErrors('zona_referencia');
        $id = $this->postJson(route('catastro.terrenos.store'), $terreno)
            ->assertOk()->assertJsonPath('zona_referencia', '020101-obrajes')->json('id');
        $this->getJson(route('catastro.registros'))->assertOk()
            ->assertJsonPath('terrenos.0.zona_referencia', '020101-obrajes');

        $zonaId = $this->postJson(route('catastro.zonas.store'), [
            'municipio' => '020101', 'nombre' => 'Zona propia',
        ])->assertOk()->json('id');
        $this->putJson(route('catastro.terrenos.update', $id), ['zona_id' => $zonaId] + $terreno)
            ->assertUnprocessable()->assertJsonValidationErrors('zona_referencia');
        unset($terreno['zona_referencia']);
        $this->putJson(route('catastro.terrenos.update', $id), ['zona_id' => $zonaId] + $terreno)
            ->assertOk()->assertJsonPath('zona_id', $zonaId)->assertJsonPath('zona_referencia', null);
    }

    public function test_an_adjusted_cell_is_saved_as_a_parcel_and_crossed_edges_are_rejected(): void
    {
        $this->actingAs($this->administrador());
        $this->desbloquear();

        $terreno = ['municipio' => '020101', 'nombre' => 'Celda ajustada', 'zona_referencia' => '020101-obrajes'];
        $vertices = [
            ['lat' => -16.5200, 'lng' => -68.1100],
            ['lat' => -16.5200, 'lng' => -68.1095],
            ['lat' => -16.5196, 'lng' => -68.1096],
            ['lat' => -16.5197, 'lng' => -68.1100],
        ];
        $id = $this->postJson(route('catastro.terrenos.store'), $terreno + ['geometria' => $vertices])
            ->assertOk()->assertJsonPath('geometria', $vertices)->json('id');

        $cruce = [$vertices[0], $vertices[2], $vertices[3], $vertices[1]];
        $this->putJson(route('catastro.terrenos.update', $id), $terreno + ['geometria' => $cruce])
            ->assertUnprocessable()->assertJsonPath('errors.geometria.0', 'Ajusta el perímetro para que sus lados no se crucen.');

        $this->getJson(route('catastro.registros'))->assertOk()->assertJsonPath('terrenos.0.geometria', $vertices);
    }

    public function test_private_zones_can_assign_and_remove_existing_couriers(): void
    {
        $this->actingAs($this->administrador());
        $this->desbloquear();

        $rol = Role::create(['name' => 'cartero_ems', 'guard_name' => 'web']);
        $ana = User::factory()->create(['name' => 'Ana', 'ciudad' => 'LA PAZ']);
        $luis = User::factory()->create(['name' => 'Luis', 'ciudad' => 'COCHABAMBA']);
        $otroUsuario = User::factory()->create(['name' => 'Marta']);
        $ana->assignRole($rol);
        $luis->assignRole($rol);

        $this->getJson(route('catastro.registros'))->assertOk()->assertJsonCount(2, 'carteros')
            ->assertJsonPath('carteros.0.name', 'Ana')->assertJsonMissingPath('carteros.0.email');

        $zona = ['municipio' => '020101', 'nombre' => 'Reparto Obrajes'];
        $this->postJson(route('catastro.zonas.store'), $zona + ['cartero_ids' => [$otroUsuario->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('cartero_ids');
        $this->assertDatabaseMissing('catastro_zonas', ['nombre' => $zona['nombre']]);
        $id = $this->postJson(route('catastro.zonas.store'), $zona + ['cartero_ids' => [$ana->id, $luis->id]])
            ->assertOk()->assertJsonCount(2, 'carteros')->assertJsonMissingPath('carteros.0.email')->json('id');

        $this->putJson(route('catastro.zonas.update', $id), $zona)
            ->assertOk()->assertJsonCount(2, 'carteros');
        $luis->delete();
        $this->getJson(route('catastro.registros'))->assertOk()
            ->assertJsonCount(1, 'carteros')->assertJsonCount(2, 'zonas.0.carteros');
        $this->putJson(route('catastro.zonas.update', $id), $zona + ['cartero_ids' => [$ana->id]])
            ->assertOk()->assertJsonCount(1, 'carteros');
        $this->putJson(route('catastro.zonas.update', $id), $zona + ['cartero_ids' => [$luis->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('cartero_ids');
        $this->putJson(route('catastro.zonas.update', $id), $zona + ['cartero_ids' => []])
            ->assertOk()->assertJsonCount(0, 'carteros');
        $this->assertDatabaseMissing('catastro_zona_carteros', ['zona_id' => $id]);
    }

    public function test_zone_area_is_derived_from_its_saved_perimeter(): void
    {
        $this->actingAs($this->administrador());
        $this->desbloquear();

        $zona = ['municipio' => '020101', 'nombre' => 'Zona de cobertura'];
        $id = $this->postJson(route('catastro.zonas.store'), $zona)
            ->assertOk()->assertJsonPath('superficie_aproximada_m2', null)->json('id');
        $vertices = [
            ['lat' => -16.521, 'lng' => -68.111],
            ['lat' => -16.521, 'lng' => -68.110],
            ['lat' => -16.520, 'lng' => -68.110],
            ['lat' => -16.520, 'lng' => -68.111],
        ];

        $this->putJson(route('catastro.zonas.update', $id), $zona + ['geometria' => $vertices])
            ->assertOk()->assertJsonPath('superficie_aproximada_m2', 11853.92);

        $vertices[1]['lng'] = $vertices[2]['lng'] = -68.109;
        $this->putJson(route('catastro.zonas.update', $id), $zona + ['geometria' => array_reverse($vertices)])
            ->assertOk()->assertJsonPath('superficie_aproximada_m2', 23707.84);
        $this->getJson(route('catastro.registros'))->assertOk()
            ->assertJsonPath('zonas.0.superficie_aproximada_m2', 23707.84);
    }

    public function test_reference_neighborhoods_can_be_combined_and_edited_as_one_zone(): void
    {
        $this->actingAs($this->administrador());
        $this->desbloquear();

        $zona = ['municipio' => '020101', 'nombre' => 'Sopocachi reparto'];
        $barrios = ['020101-sopocachi-alto', '020101-sopocachi'];
        foreach (['020101-alto-san-pedro', '030101-cala-cala'] as $codigo) {
            $this->postJson(route('catastro.zonas.store'), $zona + ['barrio_ids' => [$barrios[0], $codigo]])
                ->assertUnprocessable()->assertJsonValidationErrors('barrio_ids');
        }

        $creada = $this->postJson(route('catastro.zonas.store'), $zona + ['barrio_ids' => $barrios])
            ->assertOk()->assertJsonPath('geometria', null)
            ->assertJsonPath('barrios_referencia.0.nombre', 'Sopocachi Alto')
            ->assertJsonPath('barrios_referencia.1.nombre', 'Sopocachi')->json();
        $id = $creada['id'];
        $this->assertGreaterThan(0, $creada['superficie_aproximada_m2']);
        $this->getJson(route('catastro.registros'))->assertOk()
            ->assertJsonCount(2, 'zonas.0.barrios_referencia');

        $editada = $this->putJson(route('catastro.zonas.update', $id), $zona + ['barrio_ids' => [$barrios[0]]])
            ->assertOk()->assertJsonCount(1, 'barrios_referencia')->json();
        $this->assertGreaterThan(0, $editada['superficie_aproximada_m2']);
        $this->assertLessThan($creada['superficie_aproximada_m2'], $editada['superficie_aproximada_m2']);

        $vertices = [
            ['lat' => -16.52, 'lng' => -68.11],
            ['lat' => -16.51, 'lng' => -68.11],
            ['lat' => -16.51, 'lng' => -68.10],
        ];
        $this->putJson(route('catastro.zonas.update', $id), $zona + ['barrio_ids' => $barrios, 'geometria' => $vertices])
            ->assertUnprocessable()->assertJsonValidationErrors('barrio_ids');
        $this->putJson(route('catastro.zonas.update', $id), $zona + ['barrio_ids' => [], 'geometria' => $vertices])
            ->assertOk()->assertJsonPath('geometria', $vertices)->assertJsonCount(0, 'barrios_referencia');
    }

    private function desbloquear(): void
    {
        $this->post(route('catastro.unlock'), ['password' => self::PASSWORD])->assertRedirect(route('catastro.index'));
    }

    private function administrador(): User
    {
        $usuario = User::factory()->make(['id' => 1]);
        $usuario->setRelation('roles', collect([Role::create(['name' => config('acl.super_admin_role'), 'guard_name' => 'web'])]));

        return $usuario;
    }
}
