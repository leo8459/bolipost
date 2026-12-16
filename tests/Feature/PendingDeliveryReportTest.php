<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PendingDeliveryReport;
use App\Support\AclPermissionRegistry;
use App\Support\CarteroEvent;
use App\Support\TiktokerEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Smalot\PdfParser\Parser;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PendingDeliveryReportTest extends TestCase
{
    private const ROUTE = 'reportes.pendientes-entrega';

    protected function setUp(): void
    {
        parent::setUp();
        config(['acl.sync.enabled' => false]);
        DB::unprepared('
            CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, ciudad TEXT, empresa_id INTEGER, deleted_at TEXT);
            CREATE TABLE empresa (id INTEGER PRIMARY KEY, nombre TEXT, sigla TEXT);
            CREATE TABLE estados (id INTEGER PRIMARY KEY, nombre_estado TEXT);
            CREATE TABLE eventos (id INTEGER PRIMARY KEY, nombre_evento TEXT);
            CREATE TABLE paquetes_contrato (id INTEGER PRIMARY KEY, codigo TEXT, empresa_id INTEGER, user_id INTEGER,
                estados_id INTEGER, fecha_recojo TEXT, origen TEXT, destino TEXT);
            CREATE TABLE eventos_contrato (id INTEGER PRIMARY KEY, codigo TEXT, user_id INTEGER, evento_id INTEGER,
                created_at TEXT, detalle_evento TEXT);
            CREATE TABLE paquetes_ems (id INTEGER PRIMARY KEY, codigo TEXT, estado_id INTEGER, created_at TEXT, origen TEXT, ciudad TEXT, imagen TEXT);
            CREATE TABLE solicitud_clientes (id INTEGER PRIMARY KEY, codigo_solicitud TEXT, barcode TEXT,
                estado_id INTEGER, created_at TEXT, origen TEXT, ciudad TEXT, imagen TEXT);
            CREATE TABLE clientes (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE eventos_ems (id INTEGER PRIMARY KEY, codigo TEXT, user_id INTEGER, evento_id INTEGER,
                created_at TEXT, detalle_evento TEXT);
            CREATE TABLE eventos_tiktoker (id INTEGER PRIMARY KEY, codigo TEXT, user_id INTEGER, cliente_id INTEGER, evento_id INTEGER,
                created_at TEXT, detalle_evento TEXT);
            CREATE TABLE cartero (id_paquetes_contrato INTEGER UNIQUE, id_paquetes_ems INTEGER UNIQUE,
                id_solicitud_cliente INTEGER UNIQUE, id_estados INTEGER, id_user INTEGER,
                imagen TEXT, imagen_devolucion TEXT, foto TEXT, imagen_contrato_anterior TEXT);
        ');
        (require database_path('migrations/2025_06_11_195557_create_permission_tables.php'))->up();
        (require database_path('migrations/2026_06_02_100000_create_cartero_assignment_reports_tables.php'))->up();

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Administradora', 'ciudad' => null],
            ['id' => 2, 'name' => 'Ana Ríos', 'ciudad' => 'EL ALTO'],
            ['id' => 3, 'name' => 'Darío Sol', 'ciudad' => 'SUCRE'],
            ['id' => 4, 'name' => 'Beatriz Paz', 'ciudad' => 'POTOSÍ'],
            ['id' => 5, 'name' => 'Operador', 'ciudad' => null],
        ]);
        User::findOrFail(1)->assignRole(Role::create(['name' => 'administrador']));
        DB::table('empresa')->insert([
            ['id' => 1, 'nombre' => 'Ejemplo', 'sigla' => '=1+1'],
            ['id' => 2, 'nombre' => 'Empresa Prueba', 'sigla' => 'PR'],
        ]);
        foreach (['ALMACEN', 'RECIBIDO', 'TRANSITO', 'CARTERO', 'ENTREGADO', 'CANCELADO', 'DEVOLUCION', 'SOLICITUD'] as $i => $name) {
            DB::table('estados')->insert(['id' => $i + 1, 'nombre_estado' => $name]);
        }
        foreach ([240 => 'Saca interna creada (salida).', 297 => 'Recepción de guía', 401 => CarteroEvent::ASIGNADO,
            315 => 'Intento fallido de entrega del paquete.', CarteroEvent::ENTREGADO_ID => 'Paquete entregado exitosamente.',
            402 => 'Peso actualizado', 403 => CarteroEvent::CAMBIADO, 404 => CarteroEvent::QUITADO] as $id => $name) {
            DB::table('eventos')->insert(['id' => $id, 'nombre_evento' => $name]);
        }
        $this->actingAs(User::findOrFail(1));
    }

    public function test_distinguishes_event_author_current_holder_and_last_courier(): void
    {
        $this->package(1, 1);
        $this->package(2, 2);
        $this->package(3, 3);
        $this->package(4, 4);
        foreach ([5, 6, 7, 8] as $state) {
            $this->package($state, $state);
        }
        $this->package(9, 1, 2);

        $this->event(2, 401, 3, '2026-08-01 12:01:00');
        $this->event(2, 403, 2, '2026-08-02 12:01:00', 'Cambio de cartero realizado por Ana Ríos. De Darío Sol a Beatriz Paz.');
        $this->event(2, 404, 2, '2026-08-03 12:01:00');
        $this->event(2, 297, 3, '2026-08-04 12:01:00');
        $this->event(2, 402, 2, '2026-08-04 12:01:00');
        $this->event(3, 240, 2, '2026-08-03 11:00:00');
        $this->event(3, 240, 4, '2026-08-04 11:00:00');
        $this->event(3, 402, 3, '2026-08-05 10:00:00');
        $this->event(3, 240, 2, '2026-08-01 10:00:00');
        $this->event(4, 401, 3, '2026-08-05 12:00:00', 'Paquete en camino para entrega fisica. Asignado a CARTERO por Ana Ríos a Darío Sol.');
        DB::table('cartero')->insert([
            ['id_paquetes_contrato' => 2, 'id_user' => 2, 'id_estados' => 2],
            ['id_paquetes_contrato' => 4, 'id_user' => 3, 'id_estados' => 4],
        ]);

        $filters = ['desde' => '2026-07-01', 'hasta' => '2026-07-31'];
        $this->get(route(self::ROUTE, $filters))->assertOk()
            ->assertSee('Pendientes de entrega')->assertSee('Sin evento registrado')
            ->assertSee(route(self::ROUTE.'.excel', $filters))->assertSee(route(self::ROUTE.'.pdf', $filters));
        $rows = app(PendingDeliveryReport::class)->build(null, $filters['desde'], $filters['hasta'])['sections']['contratos']['rows']->keyBy('code');
        $this->assertCount(4, $rows);
        $this->assertSame('Regional', $rows['C001']['holder']);
        $this->assertSame('La Paz', $rows['C001']['region']);
        $this->assertSame('Regional', $rows['C002']['holder']);
        $this->assertSame('Chuquisaca (Sucre)', $rows['C002']['region']);
        $this->assertSame('Beatriz Paz', $rows['C002']['courier']);
        $this->assertSame('Ana Ríos', $rows['C002']['actor']);
        $this->assertSame('Peso actualizado', $rows['C002']['event']);
        $this->assertSame('Santa Cruz', $rows['C003']['region']);
        $this->assertSame('Regional', $rows['C003']['holder']);
        $this->assertSame('Darío Sol', $rows['C003']['actor']);
        $this->assertSame('Darío Sol', $rows['C004']['holder']);
        $this->assertSame('Ana Ríos', $rows['C004']['actor']);
    }

    public function test_assignment_receipts_identify_the_operator_and_previous_courier_after_removal(): void
    {
        $this->package(1, 4);
        $this->package(2, 2);
        $this->package(3, 1);
        $this->package(4, 2);
        DB::table('eventos')->insert(['id' => 405, 'nombre_evento' => 'Paquete en camino para entrega fisica.']);
        $this->event(4, 405, 3, '2026-07-31 22:00:00');
        $this->event(1, 401, 3, '2026-08-03 12:00:00');
        $this->event(2, 404, 4, '2026-08-05 12:00:00');
        DB::table('cartero')->insert([
            ['id_paquetes_contrato' => 1, 'id_user' => 3, 'id_estados' => 4],
            ['id_paquetes_contrato' => 2, 'id_user' => null, 'id_estados' => 2],
            ['id_paquetes_contrato' => 3, 'id_user' => 4, 'id_estados' => 4],
        ]);
        foreach ([4, 3] as $index => $courier) {
            $report = DB::table('cartero_assignment_reports')->insertGetId([
                'codigo' => 'R'.$index, 'token' => (string) Str::uuid(),
                'assigned_user_id' => $courier, 'actor_user_id' => 2, 'assigned_at' => '2026-08-03 12:00:00',
            ]);
            foreach ([1, 2] as $package) {
                DB::table('cartero_assignment_report_items')->insert([
                    'cartero_assignment_report_id' => $report, 'tipo_paquete' => 'CONTRATO', 'paquete_id' => $package,
                ]);
            }
        }
        $rows = app(PendingDeliveryReport::class)->build(null, null, null)['sections']['contratos']['rows']->keyBy('code');
        $this->assertSame('Ana Ríos', $rows['C001']['actor']);
        $this->assertSame('La Paz', $rows['C001']['actorRegion']);
        $this->assertSame('Darío Sol', $rows['C001']['holder']);
        $this->assertSame('Regional', $rows['C002']['holder']);
        $this->assertSame('Santa Cruz', $rows['C002']['region']);
        $this->assertSame('Darío Sol', $rows['C002']['courier']);
        $this->assertSame('Regional', $rows['C003']['holder']);
        $this->assertSame('Beatriz Paz', $rows['C003']['courier']);
        $this->assertSame('Darío Sol', $rows['C004']['courier']);
        $this->assertSame('Regional', $rows['C004']['holder']);
    }

    public function test_failed_attempts_without_photos_stay_pending_only_with_a_company_and_no_successful_delivery(): void
    {
        DB::table('empresa')->insert(['id' => 3, 'nombre' => '  ', 'sigla' => '']);
        DB::table('users')->where('id', 5)->update(['empresa_id' => 1]);
        foreach ([1 => 1, 2 => null, 3 => null, 4 => 3, 5 => 99, 6 => 1, 7 => 1, 8 => 1, 9 => 1, 10 => 1] as $id => $company) {
            $this->package($id, 1, $company);
            $this->event($id, 315, 2, '2026-08-03 10:00:00');
        }
        DB::table('paquetes_contrato')->where('id', 2)->update(['user_id' => 5]);
        DB::table('cartero')->insert(['id_paquetes_contrato' => 1, 'imagen' => ' ', 'imagen_devolucion' => '']);
        foreach ([6 => 'imagen', 7 => 'imagen_devolucion', 8 => 'foto', 9 => 'imagen_contrato_anterior'] as $id => $column) {
            DB::table('cartero')->insert(['id_paquetes_contrato' => $id, $column => 'evidencia.jpg']);
        }
        $this->event(10, CarteroEvent::ENTREGADO_ID, 2, '2026-08-01 10:00:00');

        $report = app(PendingDeliveryReport::class)->build(null, '2026-07-01', '2026-07-31', 'contratos');
        $rows = $report['sections']['contratos']['rows'];
        $this->assertSame(['C001', 'C002'], $rows->pluck('code')->all());
        $this->assertSame('Intento fallido de entrega del paquete.', $rows->first()['event']);
    }

    public function test_package_photos_and_delivery_events_are_checked_only_in_the_corresponding_service(): void
    {
        DB::statement('ALTER TABLE paquetes_contrato ADD COLUMN imagen TEXT');
        $this->package(1, 1);
        DB::table('paquetes_contrato')->update(['imagen' => 'entrega.jpg']);
        foreach ([1, 2, 3] as $id) {
            $base = ['id' => $id, 'created_at' => '2026-07-01', 'estado_id' => 1];
            DB::table('paquetes_ems')->insert($base + ['codigo' => 'C00'.$id, 'imagen' => $id === 2 ? 'foto.jpg' : null]);
            DB::table('solicitud_clientes')->insert($base + ['codigo_solicitud' => 'C00'.$id, 'imagen' => $id === 3 ? 'foto.jpg' : null]);
        }
        DB::table('eventos_tiktoker')->insert(['codigo' => 'C001', 'evento_id' => CarteroEvent::ENTREGADO_ID]);
        DB::table('cartero')->insert(['id_paquetes_ems' => 3, 'imagen_devolucion' => 'devolucion.jpg']);

        $sections = app(PendingDeliveryReport::class)->build(null, null, null)['sections'];
        $this->assertCount(0, $sections['contratos']['rows']);
        $this->assertSame(['C001'], $sections['ems']['rows']->pluck('code')->all());
        $this->assertSame(['C002'], $sections['express']['rows']->pluck('code')->all());
    }

    public function test_exports_include_all_filtered_rows_and_keep_dates_and_codes(): void
    {
        for ($id = 1; $id <= 35; $id++) {
            $this->package($id, 1);
        }
        $this->package(36, 2);
        $this->package(37, 1, null);
        $this->package(38, 1);
        $this->package(39, 1);
        $this->package(40, 1);
        DB::table('cartero')->insert(['id_paquetes_contrato' => 38, 'imagen' => 'entrega.jpg']);
        DB::table('cartero')->insert(['id_paquetes_contrato' => 39, 'imagen_devolucion' => 'devolucion.jpg']);
        $this->event(40, CarteroEvent::ENTREGADO_ID, 4, '2026-08-01 10:00:00');
        $this->event(40, 402, 4, '2026-08-02 10:00:00');
        $this->event(1, 402, 4, '2026-08-01 10:02:03');
        $filters = ['desde' => '2026-07-31', 'hasta' => '2026-07-31', 'departamento' => 'LA PAZ'];
        $this->get(route(self::ROUTE, $filters))->assertOk()->assertDontSee('C035')->assertSee('C001');
        $this->get(route(self::ROUTE, ['page' => 2, ...$filters]))->assertOk()->assertSee('C035')->assertDontSee('C036')
            ->assertSeeTextInOrder(['A cargo de regionales', '35', '100 %', 'En almacén', '35', 'La Paz', '35'])
            ->assertSeeTextInOrder(['Elige qué consultar', 'Ver resultados', 'Revisa los resultados', '35 guías pendientes',
                'Descarga el reporte', '35 guías de todas las páginas', 'Descargar Excel', 'Descargar PDF',
                'Guías 31 a 35 de 35', 'Volver a los pasos', 'Página 2 de 2'])
            ->assertSee(route(self::ROUTE.'.excel', $filters))
            ->assertSee(route(self::ROUTE.'.pdf', $filters));
        $this->get(route(self::ROUTE, ['page' => 10, ...$filters]))->assertOk()
            ->assertSeeText('Página 2 de 2')->assertSee('C035');
        $excel = $this->get(route(self::ROUTE.'.excel', $filters))->assertOk();
        $file = $excel->baseResponse->getFile()->getPathname();
        try {
            Cell::setValueBinder(new DefaultValueBinder);
            $book = IOFactory::load($file);
            $sheet = $book->getSheetByName('Contratos');
            $this->assertSame(['Resumen', 'Contratos', 'EMS', 'Delivery Express'], $book->getSheetNames());
            $summary = $book->getActiveSheet();
            $this->assertSame('Resumen', $summary->getTitle());
            $this->assertSame(35, $summary->getCell('C1')->getValue());
            $this->assertSame('¿Cuántas guías corresponden a cada regional?', $summary->getCell('A4')->getValue());
            $this->assertSame(['La Paz', null, 35, 0, 0, 35], $summary->rangeToArray('A7:F7', null, false, false)[0]);
            $this->assertSame('Ninguna guía tiene una persona responsable identificada.', $summary->getCell('A10')->getValue());
            $this->assertSame('Pendientes de entrega · Contratos', $sheet->getCell('A1')->getValue());
            $this->assertSame(38, $sheet->getHighestDataRow());
            $this->assertSame('C035', $sheet->getCell('A38')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B4')->getDataType());
            $this->assertSame('=1+1', $sheet->getCell('B4')->getValue());
            $this->assertSame('31/07/2026', $sheet->getCell('C4')->getFormattedValue());
            $this->assertSame('Regional', $sheet->getCell('H4')->getValue());
            $this->assertSame('Peso actualizado', $sheet->getCell('K4')->getValue());
            $this->assertSame('01/08/2026 10:02:03', $sheet->getCell('L4')->getFormattedValue());
            $this->assertSame('Beatriz Paz', $sheet->getCell('M4')->getValue());
            $this->assertSame('Potosí', $sheet->getCell('N4')->getValue());
            $this->assertStringNotContainsString('Precio', implode(' ', $sheet->rangeToArray('A3:N3')[0]));
            $book->disconnectWorksheets();
        } finally {
            unlink($file);
        }

        $response = $this->get(route(self::ROUTE.'.pdf', $filters))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $pdf = (new Parser)->parseContent($response->getContent());
        $this->assertGreaterThan(1, count($pdf->getPages()));
        $text = $pdf->getText();
        foreach (['C001', 'C035', 'Peso actualizado', 'Beatriz Paz', '01/08/2026 10:02:03', 'Potosí'] as $value) {
            $this->assertStringContainsString($value, $text);
        }
        foreach (['C036', 'C037', 'C038', 'C039', 'C040'] as $code) {
            $this->assertStringNotContainsString($code, $text);
        }
        $this->assertStringNotContainsString('Precio', $text);
    }

    public function test_services_keep_separate_histories_dates_assignments_and_exports(): void
    {
        $this->package(1, 1);
        $this->event(1, 402, 2, '2026-08-02 15:00:00');
        $base = ['id' => 1, 'origen' => 'La Paz', 'ciudad' => 'Santa Cruz', 'created_at' => '2026-06-20 10:00:00'];
        DB::table('paquetes_ems')->insert($base + ['codigo' => 'C001', 'estado_id' => 4]);
        DB::table('solicitud_clientes')->insert($base + ['codigo_solicitud' => '  ', 'barcode' => 'C001', 'estado_id' => 3]);
        DB::table('cartero')->insert(['id_paquetes_ems' => 1, 'id_user' => 3, 'id_estados' => 4]);
        foreach ([295 => 'Ingreso a almacén', 501 => TiktokerEvent::RECIBIDA_ALMACEN, 502 => TiktokerEvent::ENVIADA_SACA_INTERNA] as $id => $name) {
            DB::table('eventos')->insert(['id' => $id, 'nombre_evento' => $name]);
        }
        DB::table('eventos_ems')->insert([
            ['codigo' => 'C001', 'evento_id' => 295, 'user_id' => 2, 'created_at' => '2026-07-02 09:00:00'],
            ['codigo' => 'C001', 'evento_id' => 401, 'user_id' => 3, 'created_at' => '2026-08-03 09:00:00'],
        ]);
        DB::table('eventos_tiktoker')->insert([
            ['codigo' => 'C001', 'evento_id' => 501, 'user_id' => 2, 'created_at' => '2026-07-03 09:00:00'],
            ['codigo' => 'C001', 'evento_id' => 502, 'user_id' => 4, 'created_at' => '2026-08-04 09:00:00'],
        ]);
        $filters = ['desde' => '2026-07-01', 'hasta' => '2026-07-31'];
        $this->get(route(self::ROUTE, $filters))->assertOk()->assertSeeText('3 guías pendientes')
            ->assertSeeTextInOrder(['A cargo de regionales', '2', 'Con cartero asignado', '1', 'En tránsito',
                'Guías por responsable', 'Santa Cruz', 'Darío Sol', 'Resumen para compartir'])
            ->assertSeeInOrder(['id="contratos-heading"', 'Peso actualizado', 'id="ems-heading"', 'Darío Sol',
                'id="express-heading"', 'Beatriz Paz'], false);

        $file = $this->get(route(self::ROUTE.'.excel', $filters))->assertOk()->baseResponse->getFile()->getPathname();
        try {
            Cell::setValueBinder(new DefaultValueBinder);
            $book = IOFactory::load($file);
            $this->assertSame(['Resumen', 'Contratos', 'EMS', 'Delivery Express'], $book->getSheetNames());
            $summary = $book->getSheetByName('Resumen');
            $this->assertSame(3, $summary->getCell('C1')->getValue());
            $this->assertNotContains('¿Quién está a cargo de las guías?', array_column($summary->toArray(), 0));
            $this->assertSame([
                ['Regional responsable', null, 'Contratos', 'EMS', 'Delivery Express', 'Total'],
                ['Chuquisaca (Sucre)', null, 0, 1, 0, 1],
                ['La Paz', null, 1, 0, 0, 1],
                ['Santa Cruz', null, 0, 0, 1, 1],
            ], $summary->rangeToArray('A6:F9', null, false, false));
            $this->assertSame('Solo 1 de las 3 guías pendientes tiene una persona responsable.', $summary->getCell('A12')->getValue());
            $this->assertSame([
                ['Chuquisaca (Sucre)', 'Darío Sol', 0, 1, 0, 1],
                ['Total a cargo de personas', null, 0, 1, 0, 1],
            ], $summary->rangeToArray('A14:F15', null, false, false));
            foreach ([
                ['31/07/2026', 'Regional', '—', 'Peso actualizado'],
                ['02/07/2026', 'Darío Sol', 'Darío Sol', CarteroEvent::ASIGNADO],
                ['03/07/2026', 'Regional', '—', TiktokerEvent::ENVIADA_SACA_INTERNA],
            ] as $index => $expected) {
                $sheet = $book->getSheet($index + 1);
                $this->assertSame(4, $sheet->getHighestDataRow());
                $this->assertSame('C001', $sheet->getCell('A4')->getValue());
                $this->assertSame($expected, array_map(fn ($cell) => $sheet->getCell($cell)->getFormattedValue(), ['C4', 'H4', 'J4', 'K4']));
            }
            $book->disconnectWorksheets();
        } finally {
            unlink($file);
        }
        $pdf = $this->get(route(self::ROUTE.'.pdf', $filters))->assertOk();
        $pages = (new Parser)->parseContent($pdf->getContent())->getPages();
        $this->assertCount(3, $pages);
        foreach (['Contratos', 'EMS', 'Delivery Express'] as $index => $service) {
            $this->assertStringContainsString($service, $pages[$index]->getText());
            $this->assertStringContainsString('C001', $pages[$index]->getText());
        }

        $filters = ['servicio' => 'express', ...$filters];
        $this->get(route(self::ROUTE, $filters))->assertOk()->assertSee('id="express-heading"', false)
            ->assertDontSee('id="ems-heading"', false)->assertDontSee('Peso actualizado')
            ->assertSee(route(self::ROUTE.'.excel', $filters))->assertSee(route(self::ROUTE.'.pdf', $filters));
        $pdf = $this->get(route(self::ROUTE.'.pdf', $filters))->assertOk();
        $this->assertCount(1, (new Parser)->parseContent($pdf->getContent())->getPages());
        $file = $this->get(route(self::ROUTE.'.excel', $filters))->assertOk()->baseResponse->getFile()->getPathname();
        try {
            Cell::setValueBinder(new DefaultValueBinder);
            $book = IOFactory::load($file);
            $this->assertSame(['Resumen', 'Delivery Express'], $book->getSheetNames());
            $summary = $book->getSheetByName('Resumen');
            $this->assertSame('C', $summary->getHighestDataColumn());
            $this->assertSame('Delivery Express', $summary->getCell('C6')->getValue());
            $this->assertSame('Santa Cruz', $summary->getCell('A7')->getValue());
            $this->assertSame('Ninguna guía tiene una persona responsable identificada.', $summary->getCell('A10')->getValue());
            $book->disconnectWorksheets();
        } finally {
            unlink($file);
        }
        $this->getJson(route(self::ROUTE.'.excel', ['servicio' => 'otro']))->assertUnprocessable();
    }

    public function test_summary_groups_by_current_person_across_services_and_keeps_namesakes_separate(): void
    {
        DB::table('users')->whereIn('id', [2, 3])->update(['name' => '=1+1', 'ciudad' => 'LA PAZ']);
        $this->package(1, 4);
        $this->package(2, 4);
        $this->package(3, 3);
        $this->package(4, 1);
        $this->event(4, 401, 4, '2026-08-02 15:00:00');
        $this->event(4, 404, 2, '2026-08-03 15:00:00');
        DB::table('cartero')->insert([
            ['id_paquetes_contrato' => 1, 'id_user' => 2, 'id_estados' => 4],
            ['id_paquetes_contrato' => 2, 'id_user' => 3, 'id_estados' => 4],
        ]);
        DB::table('paquetes_ems')->insert(['codigo' => 'E1', 'estado_id' => 3, 'origen' => 'La Paz']);
        DB::table('eventos_ems')->insert(['codigo' => 'E1', 'evento_id' => 240, 'user_id' => 2, 'created_at' => '2026-08-04 14:00:00']);
        $ems = DB::table('paquetes_ems')->insertGetId(['codigo' => 'E2', 'estado_id' => 4, 'origen' => 'La Paz']);
        DB::table('cartero')->insert(['id_paquetes_ems' => $ems, 'id_user' => 2, 'id_estados' => 4]);

        $this->get(route(self::ROUTE))->assertOk()
            ->assertSeeTextInOrder(['Guías por responsable', 'La Paz', '4', 'Santa Cruz', '1', 'Sin identificar', '1',
                '=1+1 (usuario 2)', '2', '=1+1 (usuario 3)', '1', 'Resumen para compartir']);

        $file = $this->get(route(self::ROUTE.'.excel'))->assertOk()->baseResponse->getFile()->getPathname();
        try {
            Cell::setValueBinder(new DefaultValueBinder);
            $book = IOFactory::load($file);
            $sheet = $book->getSheetByName('Resumen');
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B14')->getDataType());
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('C1')->getDataType());
            $this->assertNotContains('Por confirmar', array_column($sheet->toArray(), 0));
            $this->assertSame(6, $sheet->getCell('C1')->getValue());
            $this->assertSame(['La Paz', null, 3, 1, 0, 4], $sheet->rangeToArray('A7:F7', null, false, false)[0]);
            $this->assertSame([
                ['La Paz', '=1+1 (usuario 2)', 1, 1, 0, 2],
                ['La Paz', '=1+1 (usuario 3)', 1, 0, 0, 1],
                ['Total a cargo de personas', null, 2, 1, 0, 3],
            ], $sheet->rangeToArray('A14:F16', null, false, false));
            $book->disconnectWorksheets();
        } finally {
            unlink($file);
        }
    }

    public function test_empty_summary_keeps_numeric_zero_totals(): void
    {
        $file = $this->get(route(self::ROUTE.'.excel'))->assertOk()->baseResponse->getFile()->getPathname();
        try {
            Cell::setValueBinder(new DefaultValueBinder);
            $book = IOFactory::load($file);
            $sheet = $book->getSheetByName('Resumen');
            $this->assertSame(0, $sheet->getCell('C1')->getValue());
            $this->assertSame('No hay guías pendientes de entrega para los filtros seleccionados.', $sheet->getCell('A4')->getValue());
            $this->assertSame(4, $sheet->getHighestDataRow());
            $book->disconnectWorksheets();
        } finally {
            unlink($file);
        }
    }

    public function test_ems_and_express_use_registration_when_admission_is_missing_and_respect_regional_scope(): void
    {
        $base = ['origen' => 'La Paz', 'ciudad' => 'Potosí', 'created_at' => '2026-07-22 10:00:00'];
        foreach ([1 => 1, 2 => 2, 3 => 5, 4 => 6, 5 => 7, 6 => 8] as $id => $state) {
            DB::table('paquetes_ems')->insert($base + ['codigo' => 'EMS-'.$id, 'estado_id' => $state]);
            DB::table('solicitud_clientes')->insert($base + ['codigo_solicitud' => 'EXP-'.$id, 'barcode' => 'ALT-'.$id, 'estado_id' => $state]);
        }
        DB::table('clientes')->insert(['id' => 1, 'name' => 'Cliente de prueba']);
        DB::table('eventos_tiktoker')->insert(['codigo' => 'EXP-1', 'evento_id' => 402, 'cliente_id' => 1, 'created_at' => '2026-07-28 12:00:00']);
        $report = app(PendingDeliveryReport::class)->build('LA PAZ', '2026-07-22', '2026-07-22');
        $this->assertSame(2, $report['total']);
        $this->assertSame(['EMS-1'], $report['sections']['ems']['rows']->pluck('code')->all());
        $this->assertSame(['EXP-1'], $report['sections']['express']['rows']->pluck('code')->all());
        $this->assertSame('Cliente de prueba', $report['sections']['express']['rows']->first()['actor']);
        $this->assertSame(0, app(PendingDeliveryReport::class)->build(null, '2026-07-23', '2026-07-31')['total']);
    }

    public function test_permissions_and_department_apply_to_page_and_downloads(): void
    {
        $this->package(1, 1);
        $this->package(2, 2);
        $this->getJson(route(self::ROUTE, ['desde' => '2026-12-01', 'hasta' => '2026-11-01']))->assertUnprocessable();
        $this->getJson(route(self::ROUTE, ['departamento' => 'OTRO']))->assertUnprocessable();
        $this->get(route(self::ROUTE, ['desde' => '2026-08-01', 'hasta' => '2026-08-31']))->assertOk()
            ->assertSee('No hay guías pendientes')->assertDontSee('Descargar Excel')->assertDontSee('Descargar PDF');
        $reports = collect(AclPermissionRegistry::menuPermissionSummary())->firstWhere('label', 'Reportes');
        $menu = collect($reports['children'])->firstWhere('route_name', self::ROUTE);
        $this->assertCount(3, $menu['actions']);
        $role = Role::create(['name' => 'regional']);
        $user = User::findOrFail(2);
        $user->assignRole($role);
        $this->actingAs($user);
        foreach (['', '.excel', '.pdf'] as $suffix) {
            $this->getJson(route(self::ROUTE.$suffix))->assertForbidden();
        }
        $role->givePermissionTo(Permission::findOrCreate(self::ROUTE));
        $this->actingAs(User::findOrFail(2));
        $this->get(route(self::ROUTE))->assertOk()->assertSee('C001')->assertDontSee('C002')->assertDontSee('Descargar Excel');
        $this->getJson(route(self::ROUTE.'.pdf'))->assertForbidden();
        $this->getJson(route(self::ROUTE.'.excel'))->assertForbidden();
        $this->getJson(route(self::ROUTE, ['desde' => '2026-01-01']))->assertForbidden();
        foreach (['search', 'export-pdf', 'export-excel'] as $action) {
            $role->givePermissionTo(Permission::findOrCreate('feature.'.self::ROUTE.'.'.$action));
        }
        $this->actingAs(User::findOrFail(2));
        $filters = ['departamento' => 'SANTA CRUZ'];
        $this->get(route(self::ROUTE, $filters))->assertOk()->assertSee('C001')->assertDontSee('C002')->assertDontSee('name="departamento"', false);
        $pdf = $this->get(route(self::ROUTE.'.pdf', $filters))->assertOk();
        $text = (new Parser)->parseContent($pdf->getContent())->getText();
        $this->assertStringContainsString('C001', $text);
        $this->assertStringNotContainsString('C002', $text);

        User::findOrFail(5)->assignRole($role);
        $this->actingAs(User::findOrFail(5));
        foreach (['', '.excel', '.pdf'] as $suffix) {
            $this->getJson(route(self::ROUTE.$suffix, $filters))->assertForbidden();
        }
    }

    private function package(int $id, int $state, ?int $company = 1): void
    {
        DB::table('paquetes_contrato')->insert([
            'id' => $id, 'codigo' => sprintf('C%03d', $id), 'estados_id' => $state, 'empresa_id' => $company,
            'fecha_recojo' => '2026-07-31 23:59:59', 'origen' => 'La Paz', 'destino' => 'Santa Cruz',
        ]);
    }

    private function event(int $package, int $event, int $actor, string $time, ?string $detail = null): void
    {
        DB::table('eventos_contrato')->insert([
            'codigo' => sprintf('C%03d', $package), 'user_id' => $actor, 'evento_id' => $event,
            'created_at' => $time, 'detalle_evento' => $detail,
        ]);
    }
}
