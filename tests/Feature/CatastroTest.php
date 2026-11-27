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
        (require database_path('migrations/2025_06_11_195557_create_permission_tables.php'))->up();
        (require database_path('migrations/2026_11_27_120000_create_catastro_tables.php'))->up();
        (require database_path('migrations/2026_11_27_130000_add_zona_referencia_to_catastro_terrenos.php'))->up();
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
        $this->get(route('catastro.index'))->assertOk()->assertSee('Catastro de Bolivia')->assertSee('343 unidades');
        $this->getJson(route('catastro.registros'))->assertOk()->assertJson(['zonas' => [], 'terrenos' => []]);

        $this->travel(31)->minutes();
        $this->getJson(route('catastro.registros'))->assertStatus(423);
        $this->desbloquear();
        $this->post(route('catastro.lock'))->assertRedirect(route('catastro.index'));
        $this->getJson(route('catastro.registros'))->assertStatus(423);

        $this->withSession(['impersonator_id' => 14])->getJson(route('catastro.registros'))->assertForbidden();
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
