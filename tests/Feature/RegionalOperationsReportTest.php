<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AclPermissionRegistry;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Smalot\PdfParser\Parser;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RegionalOperationsReportTest extends TestCase
{
    private const RANGE = ['desde' => '2026-12-01', 'hasta' => '2026-12-02'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['acl.sync.enabled' => false, 'app.timezone' => 'America/La_Paz']);
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('ciudad')->nullable();
            $table->foreignId('empresa_id')->nullable();
            $table->softDeletes();
        });
        Schema::create('empresa', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre');
        });
        Schema::create('estados', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre_estado');
        });
        Schema::create('eventos', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre_evento');
        });
        Schema::create('cartero', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('id_user');
            $table->foreignId('id_estados');
            foreach (['id_paquetes_ems', 'id_paquetes_contrato', 'id_paquetes_certi', 'id_paquetes_ordi', 'id_solicitud_cliente'] as $column) {
                $table->foreignId($column)->nullable();
            }
        });

        foreach ([
            ['paquetes_ems', 'eventos_ems', 'ciudad', 'estado_id'],
            ['paquetes_contrato', 'eventos_contrato', 'destino', 'estados_id'],
            ['solicitud_clientes', 'eventos_tiktoker', 'ciudad', 'estado_id'],
            ['paquetes_certi', 'eventos_certi', 'cuidad', 'fk_estado'],
            ['paquetes_ordi', 'eventos_ordi', 'ciudad', 'fk_estado'],
        ] as [$packages, $events, $location, $state]) {
            Schema::create($packages, function (Blueprint $table) use ($packages, $location, $state): void {
                $table->id();
                if ($packages === 'solicitud_clientes') {
                    $table->string('codigo_solicitud')->nullable();
                    $table->string('barcode');
                } else {
                    $table->string('codigo');
                }
                if ($packages === 'paquetes_contrato') {
                    $table->foreignId('empresa_id')->nullable();
                    $table->foreignId('user_id')->nullable();
                }
                $table->string($location);
                $table->foreignId($state)->default(1);
                $table->decimal('peso', 10, 3);
            });
            Schema::create($events, function (Blueprint $table): void {
                $table->id();
                $table->string('codigo');
                $table->foreignId('user_id');
                $table->foreignId('evento_id');
                $table->timestamp('created_at');
            });
        }

        (require database_path('migrations/2025_06_11_195557_create_permission_tables.php'))->up();
        Role::create(['name' => 'encargado_ems', 'guard_name' => 'web']);
        Role::create(['name' => 'administrador', 'guard_name' => 'web']);
        (require database_path('migrations/2026_12_08_120000_add_regional_operations_report_permission.php'))->up();
        $this->migrateActionPermissions();

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Encargada regional', 'ciudad' => 'SUCRE'],
            ['id' => 2, 'name' => 'Ana Flores', 'ciudad' => 'Chuquisaca'],
            ['id' => 3, 'name' => 'Cartero de otra regional', 'ciudad' => 'SANTA CRUZ'],
            ['id' => 4, 'name' => 'Cuenta sin departamento', 'ciudad' => null],
            ['id' => 5, 'name' => 'Cuenta sin permiso', 'ciudad' => 'SUCRE'],
            ['id' => 6, 'name' => 'Operadora de ventanilla', 'ciudad' => 'SUCRE'],
            ['id' => 7, 'name' => '=1+1', 'ciudad' => 'SUCRE'],
            ['id' => 8, 'name' => 'Administradora', 'ciudad' => null],
        ]);
        User::findOrFail(1)->assignRole('encargado_ems');
        User::findOrFail(4)->assignRole('encargado_ems');
        User::findOrFail(8)->assignRole('administrador');

        DB::table('estados')->insert([
            ['id' => 1, 'nombre_estado' => 'ENTREGADO'],
            ['id' => 2, 'nombre_estado' => 'CANCELADO'],
        ]);
        DB::table('eventos')->insert([
            ['id' => 401, 'nombre_evento' => 'Solicitud Delivery Express enviada en saca interna.'],
            ['id' => 402, 'nombre_evento' => 'Delivery Express recibido en oficina origen de transito.'],
        ]);
    }

    public function test_view_and_downloads_report_only_the_authenticated_department(): void
    {
        $this->seedActivity();
        $filters = [...self::RANGE, 'departamento' => 'SANTA CRUZ'];
        $this->actingAs(User::findOrFail(1));

        $page = $this->get(route('reportes.operacion-regional', $filters))
            ->assertOk()
            ->assertSee('Chuquisaca (Sucre)')
            ->assertSee('Guías entregadas por cartero')
            ->assertSee('Ana Flores')
            ->assertSee('Aplicando cambios…')
            ->assertSee('images/eventos/cartero-buscando.webp')
            ->assertDontSee('Certificados')
            ->assertDontSee('Ordinarios')
            ->assertDontSee('name="departamento"', false)
            ->assertDontSee('Cartero de otra regional')
            ->assertDontSee('Operadora de ventanilla');
        $html = new DOMDocument;
        $html->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($html);
        $cells = fn (string $path) => iterator_to_array($xpath->query($path));
        $values = fn (string $path) => array_map(fn ($cell) => trim($cell->textContent), $cells($path));
        $this->assertSame(['2', '6,500', '3', '14,750'], $values('//section[@aria-labelledby="carga-heading"]//tfoot//td'));
        $this->assertSame(['2', '1', '1', '1', '2'], $values('//section[@aria-labelledby="contratos-heading"]//tbody//td'));
        $this->assertSame(['1', '1', '0', '2'], $values('//section[@aria-labelledby="carteros-heading"]//tbody/tr[1]/td'));
        $this->assertSame(['1', '1', '1', '3'], $values('//section[@aria-labelledby="carteros-heading"]//tfoot//td'));

        $pdf = $this->get(route('reportes.operacion-regional.pdf', $filters))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('chuquisaca-sucre', $pdf->headers->get('Content-Disposition'));
        $pdfText = (new Parser)->parseContent($pdf->getContent())->getText();
        $this->assertStringContainsString('Delivery Express', $pdfText);
        $this->assertStringContainsString('14,750', $pdfText);
        $this->assertStringNotContainsString('Certificados', $pdfText);
        $this->assertStringNotContainsString('Ordinarios', $pdfText);

        $excel = $this->get(route('reportes.operacion-regional.excel', $filters))->assertOk();
        $file = $excel->baseResponse->getFile()->getPathname();
        try {
            Cell::setValueBinder(new DefaultValueBinder);
            $book = IOFactory::load($file);
            $sheet = $book->getActiveSheet();
            $this->assertSame('Chuquisaca (Sucre)', $sheet->getCell('B2')->getValue());
            $this->assertSame(2, $sheet->getCell('B9')->getValue());
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('B9')->getDataType());
            $this->assertSame(6.5, $sheet->getCell('C9')->getValue());
            $this->assertSame(3, $sheet->getCell('D9')->getValue());
            $this->assertSame(14.75, $sheet->getCell('E9')->getValue());
            $this->assertSame(2, $sheet->getCell('A13')->getValue());
            $this->assertSame([['Cartero', 'EMS', 'Contratos', 'Delivery Express', 'Total entregadas']], $sheet->rangeToArray('A16:E16'));
            $this->assertSame('E', $sheet->getHighestDataColumn());
            $this->assertSame('Ana Flores', $sheet->getCell('A17')->getValue());
            $this->assertSame(0, $sheet->getCell('D17')->getValue());
            $this->assertSame('=1+1', $sheet->getCell('A18')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('A18')->getDataType());
            $this->assertSame(3, $sheet->getCell('E19')->getValue());
            $book->disconnectWorksheets();
        } finally {
            unlink($file);
        }
    }

    public function test_report_requires_permission_and_a_valid_department_for_downloads(): void
    {
        $this->actingAs(User::findOrFail(5));
        foreach (['', '.pdf', '.excel'] as $suffix) {
            $this->getJson(route('reportes.operacion-regional'.$suffix))->assertForbidden();
        }

        $this->actingAs(User::findOrFail(4));
        $this->get(route('reportes.operacion-regional'))->assertOk()->assertSee('Tu cuenta necesita un departamento asignado');
        foreach (['.pdf', '.excel'] as $suffix) {
            $this->getJson(route('reportes.operacion-regional'.$suffix, ['departamento' => 'SUCRE']))->assertForbidden();
        }

        $this->actingAs(User::findOrFail(1));
        $this->getJson(route('reportes.operacion-regional.excel', ['desde' => '2026-12-03', 'hasta' => '2026-12-01']))
            ->assertUnprocessable()->assertJsonValidationErrors('hasta');
    }

    public function test_administrator_can_view_all_departments_and_export_one_department(): void
    {
        $this->seedActivity();
        $this->actingAs(User::findOrFail(8));

        $national = $this->get(route('reportes.operacion-regional', self::RANGE))
            ->assertOk()->assertSee('Todos los departamentos')->assertSee('Cartero de otra regional');
        $this->assertSame(['3', '14,750', '3', '14,750'], $this->reportTableValues($national->getContent(), 'carga-heading', 'tfoot'));
        $this->assertSame(['2', '1', '1', '1', '2'], $this->reportTableValues($national->getContent(), 'contratos-heading', 'tbody'));

        $filters = [...self::RANGE, 'departamento' => 'SANTA CRUZ'];
        $regional = $this->get(route('reportes.operacion-regional', $filters))
            ->assertOk()->assertSee('Cartero de otra regional')->assertDontSee('Ana Flores');
        $this->assertSame(['1', '8,250', '0', '0,000'], $this->reportTableValues($regional->getContent(), 'carga-heading', 'tfoot'));
        $this->assertSame(['1', '0', '0', '0', '1'], $this->reportTableValues($regional->getContent(), 'contratos-heading', 'tbody'));
        $regional->assertSee(route('reportes.operacion-regional.pdf', $filters))
            ->assertSee(route('reportes.operacion-regional.excel', $filters));

        $pdf = $this->get(route('reportes.operacion-regional.pdf', $filters))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('santa-cruz', $pdf->headers->get('Content-Disposition'));
        $excel = $this->get(route('reportes.operacion-regional.excel', $filters))->assertOk();
        $file = $excel->baseResponse->getFile()->getPathname();
        try {
            Cell::setValueBinder(new DefaultValueBinder);
            $book = IOFactory::load($file);
            $sheet = $book->getActiveSheet();
            $this->assertSame('Santa Cruz', $sheet->getCell('B2')->getValue());
            $this->assertSame(1, $sheet->getCell('B9')->getValue());
            $this->assertSame('Cartero de otra regional', $sheet->getCell('A17')->getValue());
            $book->disconnectWorksheets();
        } finally {
            unlink($file);
        }

        $this->getJson(route('reportes.operacion-regional', ['departamento' => 'OTRO']))
            ->assertUnprocessable()->assertJsonValidationErrors('departamento');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_administrator_has_the_selector_and_downloads_before_permission_sync(): void
    {
        foreach ([
            'reportes.operacion-regional',
            'feature.reportes.operacion-regional.search',
            'feature.reportes.operacion-regional.export-pdf',
            'feature.reportes.operacion-regional.export-excel',
        ] as $permission) {
            Permission::findByName($permission, 'web')->delete();
        }
        $this->actingAs(User::findOrFail(8));

        $page = $this->get(route('reportes.operacion-regional'))->assertOk();
        $html = new DOMDocument;
        $html->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($html);
        $this->assertSame(10, $xpath->query('//select[@name="departamento"]/option')->length);
        $links = $xpath->query('//div[@aria-label="Descargas del reporte"]/a');
        $this->assertSame(['Descargar PDF', 'Descargar Excel'], array_map(fn ($link) => trim($link->textContent), iterator_to_array($links)));

        $filters = [...self::RANGE, 'departamento' => 'SANTA CRUZ'];
        $this->get(route('reportes.operacion-regional', $filters))->assertOk()
            ->assertSee('Santa Cruz')->assertSee(route('reportes.operacion-regional.pdf', $filters));
        $this->get(route('reportes.operacion-regional.pdf', $filters))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $excel = $this->get(route('reportes.operacion-regional.excel', $filters))->assertOk();
        unlink($excel->baseResponse->getFile()->getPathname());
    }

    public function test_roles_show_the_report_and_can_control_each_button(): void
    {
        $reports = collect(AclPermissionRegistry::menuPermissionSummary())->firstWhere('label', 'Reportes');
        $regional = collect($reports['children'])->firstWhere('route_name', 'reportes.operacion-regional');
        $this->assertSame('reportes.operacion-regional', $regional['route']['name']);
        $this->assertSame(['Botón: Aplicar filtros', 'Botón: Descargar PDF', 'Botón: Descargar Excel'], array_column($regional['actions'], 'action_label'));

        $role = Role::create(['name' => 'consulta_regional', 'guard_name' => 'web']);
        $role->givePermissionTo('reportes.operacion-regional', 'feature.reportes.operacion-regional.export-excel');
        $user = User::findOrFail(5);
        $user->assignRole($role);
        $this->actingAs($user);

        $this->get(route('reportes.operacion-regional'))
            ->assertOk()->assertSee(route('reportes.operacion-regional.excel'))
            ->assertSee('Descargar Excel')->assertDontSee('Descargar PDF')
            ->assertDontSee('Aplicando cambios…')
            ->assertDontSee(route('reportes.operacion-regional.pdf'))->assertDontSee('name="desde"', false);
        $this->getJson(route('reportes.operacion-regional', self::RANGE))->assertForbidden();
        $this->getJson(route('reportes.operacion-regional.pdf'))->assertForbidden();
        $this->getJson(route('reportes.operacion-regional.excel', self::RANGE))->assertForbidden();
        $excel = $this->get(route('reportes.operacion-regional.excel'))->assertOk();
        unlink($excel->baseResponse->getFile()->getPathname());
        $role->revokePermissionTo('reportes.operacion-regional');
        $this->actingAs(User::findOrFail(5));
        $this->getJson(route('reportes.operacion-regional.excel'))->assertForbidden();
    }

    public function test_migration_preserves_existing_package_flow_access(): void
    {
        $flowPermission = Permission::create(['name' => 'dashboard.flujo-paqueteria', 'guard_name' => 'web']);
        $user = User::findOrFail(5);
        $user->givePermissionTo($flowPermission);
        $this->migrateActionPermissions();
        $this->actingAs(User::findOrFail(5));

        $url = route('reportes.operacion-regional');
        $page = $this->get($url)->assertOk();
        $html = new DOMDocument;
        $html->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($html);
        $this->assertGreaterThan(0, $xpath->query('//a[@href="'.$url.'"]')->length);

        $this->get(route('reportes.operacion-regional.pdf', self::RANGE))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $excel = $this->get(route('reportes.operacion-regional.excel', self::RANGE))->assertOk();
        unlink($excel->baseResponse->getFile()->getPathname());
    }

    private function migrateActionPermissions(): void
    {
        (require database_path('migrations/2026_12_08_130000_add_regional_operations_report_action_permissions.php'))->up();
    }

    private function reportTableValues(string $content, string $section, string $tablePart): array
    {
        $html = new DOMDocument;
        $html->loadHTML($content, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($html);

        return array_map(fn ($cell) => trim($cell->textContent), iterator_to_array($xpath->query('//section[@aria-labelledby="'.$section.'"]//'.$tablePart.'//td')));
    }

    private function seedActivity(): void
    {
        DB::table('empresa')->insert(['id' => 1, 'nombre' => 'Empresa de prueba']);
        foreach ([
            [1, 'A', 'SUCRE', 2.5, 1, null],
            [2, 'VENTANILLA', 'SUCRE', 1, 1, null],
            [3, 'ORIGEN-TRANSITO', 'SANTA CRUZ', 10, 1, null],
            [4, 'CANCELADO', 'SUCRE', 20, 2, null],
            [5, 'PRUEBA', 'SUCRE', 30, 1, 1],
        ] as [$id, $code, $destination, $weight, $state, $company]) {
            DB::table('paquetes_contrato')->insert([
                'id' => $id, 'codigo' => $code, 'destino' => $destination, 'peso' => $weight,
                'estados_id' => $state, 'empresa_id' => $company,
            ]);
        }
        DB::table('paquetes_ems')->insert(['id' => 1, 'codigo' => 'A', 'ciudad' => 'CHUQUISACA', 'peso' => 8.25]);
        DB::table('solicitud_clientes')->insert(['id' => 1, 'barcode' => 'E1', 'ciudad' => 'SUCRE', 'peso' => 4]);
        DB::table('paquetes_certi')->insert(['id' => 1, 'codigo' => 'C1', 'cuidad' => 'SUCRE', 'peso' => 0.25]);
        DB::table('paquetes_ordi')->insert(['id' => 1, 'codigo' => 'O1', 'ciudad' => 'TARIJA', 'peso' => 5]);

        foreach ([
            ['eventos_contrato', 'A', 295, 1, '2026-12-01 00:00:00'],
            ['eventos_contrato', 'A', 240, 1],
            ['eventos_contrato', 'A', 240, 2],
            ['eventos_contrato', 'A', 297, 1],
            ['eventos_contrato', 'A', 310, 2],
            ['eventos_contrato', 'A', 316, 2],
            ['eventos_contrato', 'A', 316, 2],
            ['eventos_contrato', 'A', 316, 3],
            ['eventos_contrato', 'VENTANILLA', 312, 6],
            ['eventos_contrato', 'VENTANILLA', 316, 6],
            ['eventos_contrato', 'ORIGEN-TRANSITO', 297, 1],
            ['eventos_contrato', 'CANCELADO', 240, 1],
            ['eventos_contrato', 'PRUEBA', 240, 1],
            ['eventos_ems', 'A', 240, 3],
            ['eventos_ems', 'A', 240, 1, '2026-12-03 00:00:00'],
            ['eventos_ems', 'A', 297, 1],
            ['eventos_ems', 'A', 312, 6],
            ['eventos_ems', 'A', 184, 2],
            ['eventos_ems', 'A', 316, 2],
            ['eventos_tiktoker', 'E1', 401, 1],
            ['eventos_tiktoker', 'E1', 402, 1],
            ['eventos_tiktoker', 'E1', 316, 7, '2026-12-02 23:59:59'],
            ['eventos_certi', 'C1', 172, 1],
            ['eventos_certi', 'C1', 316, 1],
            ['eventos_ordi', 'O1', 296, 1],
            ['eventos_ordi', 'O1', 316, 1, '2026-12-02 23:59:59'],
        ] as $event) {
            [$table, $code, $type, $user] = $event;
            DB::table($table)->insert([
                'codigo' => $code, 'evento_id' => $type, 'user_id' => $user,
                'created_at' => $event[4] ?? '2026-12-02 10:00:00',
            ]);
        }
        foreach ([
            ['id_paquetes_contrato', 1, 2], ['id_paquetes_contrato', 1, 3],
            ['id_paquetes_contrato', 2, 6], ['id_paquetes_ems', 1, 2], ['id_solicitud_cliente', 1, 7],
            ['id_paquetes_certi', 1, 1], ['id_paquetes_ordi', 1, 1],
        ] as [$key, $package, $user]) {
            DB::table('cartero')->insert([$key => $package, 'id_user' => $user, 'id_estados' => 1]);
        }
    }
}
