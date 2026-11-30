<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureEmpresaContractUsersActive;
use App\Models\Cliente;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ClientManagementSearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['acl.sync.enabled' => false]);
        $this->withoutMiddleware(EnsureEmpresaContractUsersActive::class);

        (require database_path('migrations/0001_01_01_000000_create_users_table.php'))->up();
        (require database_path('migrations/2025_06_11_195557_create_permission_tables.php'))->up();
        (require database_path('migrations/2026_03_17_090100_create_clientes_table.php'))->up();

        $admin = User::create([
            'name' => 'Administrador',
            'email' => 'admin@example.test',
            'password' => 'test-password',
        ]);
        $admin->assignRole(Role::create(['name' => config('acl.super_admin_role'), 'guard_name' => 'web']));
        $this->actingAs($admin);
    }

    public function test_search_finds_clients_outside_the_first_page_by_contact_data(): void
    {
        Cliente::create([
            'name' => 'Cliente Antiguo',
            'email' => 'antiguo@example.test',
            'razon_social' => 'Distribuidora Andina',
        ]);

        for ($i = 1; $i <= 20; $i++) {
            Cliente::create(['name' => "Cliente {$i}", 'email' => "cliente{$i}@example.test"]);
        }

        $this->get(route('clientes-admin.index'))
            ->assertOk()
            ->assertSee('Buscar clientes')
            ->assertDontSee('Cliente Antiguo');

        $this->get(route('clientes-admin.index', ['q' => 'ANDINA']))
            ->assertOk()
            ->assertSee('Cliente Antiguo')
            ->assertSee('1 coincidencia')
            ->assertSee('Limpiar')
            ->assertDontSee('Cliente 20');
    }

    public function test_filter_by_assigned_role_stays_in_pagination_and_matches_literal_text(): void
    {
        $role = Role::create(['name' => 'cliente_vip', 'guard_name' => 'cliente']);
        $otherRole = Role::create(['name' => 'clientexvip', 'guard_name' => 'cliente']);

        for ($i = 1; $i <= 21; $i++) {
            Cliente::create(['name' => "Cuenta VIP {$i}", 'email' => "vip{$i}@example.test"])->assignRole($role);
        }

        Cliente::create(['name' => 'Otra cuenta', 'email' => 'otra@example.test'])->assignRole($otherRole);

        $this->get(route('clientes-admin.index', ['q' => 'cliente_vip']))
            ->assertOk()
            ->assertSee('21 coincidencias')
            ->assertDontSee('Otra cuenta')
            ->assertSee('?q=cliente_vip&amp;page=2"', false);

        $this->get(route('clientes-admin.index', ['q' => 'cliente_vip', 'page' => 2]))
            ->assertOk()
            ->assertSee('Cuenta VIP 1')
            ->assertDontSee('Cuenta VIP 21');

        $this->get(route('clientes-admin.index', ['q' => 'sin coincidencias']))
            ->assertOk()
            ->assertSee('No se encontraron clientes para esta búsqueda.');
    }
}
