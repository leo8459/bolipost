<?php

namespace Tests\Feature;

use App\Http\Controllers\CarterosController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\TodosPaquetesController;
use App\Models\User;
use App\Services\CarteroPendingReport;
use App\Services\PendingBitacoraMailService;
use App\Services\ReportMailRecipients;
use App\Support\BitacoraCn33Service;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CarterosAssignedStateConsistencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createTables();

        DB::table('estados')->insert([
            ['id' => 13, 'nombre_estado' => 'CARTERO'],
            ['id' => 27, 'nombre_estado' => 'ENTREGADO'],
        ]);
        DB::table('users')->insert([
            'id' => 38,
            'name' => 'Cartero de prueba',
            'ciudad' => 'LA PAZ',
        ]);
    }

    protected function tearDown(): void
    {
        foreach ([
            'eventos_ems', 'eventos_certi', 'eventos_ordi', 'eventos_contrato', 'eventos_tiktoker', 'eventos_postal_shopper', 'eventos',
            'cartero',
            'paquetes_int_postalshepper',
            'solicitud_clientes',
            'paquetes_contrato',
            'paquetes_ordi',
            'paquetes_certi',
            'paquetes_ems',
            'users',
            'estados',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_assigned_list_excludes_delivered_package_with_stale_cartero_assignment(): void
    {
        DB::table('paquetes_contrato')->insert($this->contractRow(36814, 'C0030A00397BO', 27));
        DB::table('cartero')->insert($this->assignmentRow(29138, 36814, 13));

        $response = $this->combinedDataResponse(13);

        $this->assertSame(0, $response->getData(true)['meta']['total']);
        $this->assertSame([], $response->getData(true)['data']);
    }

    public function test_domicilio_matches_delivered_package_codes_through_a_database_subquery(): void
    {
        DB::table('paquetes_contrato')->insert($this->contractRow(36816, 'CONTRATO-ENTREGADO', 1));
        DB::table('eventos_contrato')->insert([
            'codigo' => 'CONTRATO-ENTREGADO',
            'evento_id' => 316,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->combinedDataResponse(27, true);
        $data = $response->getData(true);

        $this->assertSame(1, $data['meta']['total']);
        $this->assertSame('CONTRATO-ENTREGADO', $data['data'][0]['codigo']);

        $method = new ReflectionMethod(CarterosController::class, 'deliveredEventCodeSubqueries');
        $method->setAccessible(true);
        $subqueries = $method->invoke(new CarterosController(), 316);

        $this->assertInstanceOf(\Illuminate\Database\Query\Builder::class, $subqueries['CONTRATO']);
    }

    public function test_dashboard_excludes_stale_and_orphaned_cartero_assignments(): void
    {
        DB::table('paquetes_contrato')->insert([
            $this->contractRow(36814, 'CONTRATO-ACTIVO', 13),
            $this->contractRow(36815, 'CONTRATO-DESFASADO', 27),
        ]);
        DB::table('cartero')->insert([
            $this->assignmentRow(29138, 36814, 13),
            $this->assignmentRow(29139, 36815, 13),
            $this->assignmentRow(29140, null, 13),
        ]);
        $user = new User();
        $user->forceFill(['id' => 38, 'name' => 'Cartero de prueba', 'ciudad' => 'LA PAZ']);

        $method = new ReflectionMethod(DashboardController::class, 'buildCarteroPendingSummary');
        $summary = $method->invoke(
            app(DashboardController::class),
            $user,
            ['administrador'],
            true,
            'LA PAZ',
        );

        $laPaz = $summary['departments']->firstWhere('department', 'LA PAZ');

        $this->assertTrue($summary['enabled']);
        $this->assertSame(1, $laPaz->total_pendientes);
        $this->assertNull($laPaz->rows->first()->detalle);

        $user->setRelation('roles', collect([new \Spatie\Permission\Models\Role(['name' => 'administrador'])]));
        $this->withoutMiddleware()->actingAs($user);
        $this->get(route('dashboard', ['cartero_departamento' => 'LA PAZ']))
            ->assertOk()
            ->assertSee('CONTRATO-ACTIVO')
            ->assertSee('Sin fecha de recojo/recepción')
            ->assertSee('Primer registro de asignación')
            ->assertDontSee('CONTRATO-DESFASADO');
    }

    public function test_pending_details_use_latest_assignment_and_operational_start_for_overdue_days(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-09-17 12:00:00'));
        try {
            DB::table('paquetes_contrato')->insert($this->contractRow(1, 'GUIA-MORA', 13));
            DB::table('cartero')->insert($this->assignmentRow(1, 1, 13));
            DB::table('eventos')->insert([
                ['id' => 295, 'nombre_evento' => 'Recojo'],
                ['id' => 900, 'nombre_evento' => \App\Support\CarteroEvent::ASIGNADO],
                ['id' => 901, 'nombre_evento' => \App\Support\CarteroEvent::CAMBIADO],
            ]);
            DB::table('eventos_contrato')->insert([
                ['codigo' => 'GUIA-MORA', 'evento_id' => 295, 'created_at' => now()->subDays(10)],
                ['codigo' => 'GUIA-MORA', 'evento_id' => 900, 'created_at' => now()->subDays(5)],
                ['codigo' => 'GUIA-MORA', 'evento_id' => 901, 'created_at' => now()->subDays(2)],
            ]);
            $method = new ReflectionMethod(DashboardController::class, 'buildCarteroPendingDetails');
            $detail = $method->invoke(app(DashboardController::class), [38], 13)->get(38)->first();
            $this->assertSame(now()->subDays(2)->toDateTimeString(), $detail->assigned_at);
            $this->assertFalse($detail->assignment_estimated);
            $this->assertSame('rezago', $detail->situacion);
            $this->assertEquals(9, $detail->dias_atraso);
            $this->assertEquals(8, $detail->dias_rezago);
            $this->assertTrue($method->invoke(app(DashboardController::class), [99], 13)->isEmpty());
        } finally {
            $this->travelBack();
        }
    }

    public function test_national_cartero_email_embeds_the_live_dashboard_counts_in_the_png(): void
    {
        config(['acl.route_permission.enabled' => false, 'mail.default' => 'array']);
        $this->travelTo(now('America/La_Paz')->startOfMinute());
        (require database_path('migrations/0001_01_01_000001_create_cache_table.php'))->up();
        (require database_path('migrations/2025_06_11_195557_create_permission_tables.php'))->up();
        (require database_path('migrations/2026_05_07_090000_create_app_settings_table.php'))->up();
        DB::table('users')->insert(['id' => 39, 'name' => 'Cartero de Beni', 'ciudad' => 'BENI']);
        DB::table('paquetes_contrato')->insert([
            $this->contractRow(1, 'ACTIVO-LA-PAZ', 13),
            $this->contractRow(2, 'ACTIVO-BENI', 13),
            $this->contractRow(3, 'ENTREGADO', 27),
            $this->contractRow(4, 'CAMBIA-ANTES-DE-ENVIAR', 13),
        ]);
        DB::table('cartero')->insert([
            $this->assignmentRow(1, 1, 13),
            array_replace($this->assignmentRow(2, 2, 13), ['id_user' => 39]),
            $this->assignmentRow(3, 3, 13),
            $this->assignmentRow(4, 4, 13),
        ]);

        $user = new User(['name' => 'Operador']);
        $user->id = 50;
        $user->setRelation('roles', collect());
        $user->setRelation('permissions', collect());
        $index = route('pending-cartero-email.index');
        $preview = route('pending-cartero-email.national.preview');
        $send = route('pending-cartero-email.send');
        $this->actingAs($user)->get($index)->assertForbidden();
        $this->get($preview)->assertForbidden();
        $this->post($send)->assertForbidden();
        $user->setRelation('roles', collect([new Role(['name' => config('acl.super_admin_role'), 'guard_name' => 'web'])]));

        app(ReportMailRecipients::class)->add(PendingBitacoraMailService::RECIPIENTS_SETTING, ReportMailRecipients::NATIONAL, 'bitacoras@example.com', 'Bitácoras');
        $email = 'cartero@example.com';
        $this->post(route('pending-cartero-email.recipients.store'), ['name' => 'Operaciones', 'email' => $email])
            ->assertRedirect($index)
            ->assertSessionHas('pending_cartero_status');

        $this->get($index)->assertOk()
            ->assertSee('9 departamentos supervisados · 2 con paquetes en CARTERO.')
            ->assertSee('Beni (Trinidad)')
            ->assertSee('Chuquisaca (Sucre)')
            ->assertSee($email)
            ->assertDontSee('bitacoras@example.com');

        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->post($send, ['email' => 'bitacoras@example.com'])->assertSessionHas('pending_cartero_warning');
        $this->assertCount(0, $transport->messages());

        DB::table('paquetes_contrato')->where('id', 4)->update(['estados_id' => 27]);
        $png = $this->get($preview)->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
        $this->assertSame([1536, 1024, IMAGETYPE_PNG], array_slice(getimagesizefromstring($png), 0, 3));
        $this->post($send, ['email' => $email])->assertRedirect($index)->assertSessionHas('pending_cartero_status');
        $this->assertCount(1, $transport->messages());
        $message = $transport->messages()->first()->getOriginalMessage();
        $this->assertSame($email, $message->getTo()[0]->getAddress());
        $this->assertStringContainsString('Envíos pendientes en CARTERO | Nivel nacional', $message->getSubject());
        $this->assertStringContainsString('La Paz — 1 — 1', $message->getTextBody());
        $this->assertStringContainsString('Beni (Trinidad) — 1 — 1', $message->getTextBody());
        $this->assertStringContainsString('Chuquisaca (Sucre) — 0 — 0', $message->getTextBody());
        $this->assertStringContainsString('Total nacional de paquetes pendientes en CARTERO: 2', $message->getTextBody());
        [$image] = $message->getAttachments();
        $this->assertSame('inline', $image->getDisposition());
        $this->assertStringContainsString('src="cid:'.$image->getContentId().'"', $message->getHtmlBody());
        $this->assertSame($png, $image->getBody());
    }

    public function test_national_pending_reports_are_scheduled_at_eight_and_retry_only_failed_recipients(): void
    {
        config(['mail.default' => 'array']);
        $this->travelTo(Carbon::parse('2026-12-07 19:59:00', 'America/La_Paz'));
        (require database_path('migrations/0001_01_01_000001_create_cache_table.php'))->up();
        (require database_path('migrations/2026_05_07_090000_create_app_settings_table.php'))->up();
        $this->mock(BitacoraCn33Service::class)->shouldReceive('getPendingRegistrationAlert')->andReturn([
            'rows' => collect([(object) ['regional' => 'LA PAZ']]),
            'count' => 1,
            'grace_hours' => 24,
            'alert_start_date' => Carbon::parse('2026-07-17'),
        ]);
        DB::table('paquetes_contrato')->insert($this->contractRow(1, 'PENDIENTE-CARTERO', 13));
        DB::table('cartero')->insert($this->assignmentRow(1, 1, 13));
        $recipients = app(ReportMailRecipients::class);
        $recipients->add(PendingBitacoraMailService::RECIPIENTS_SETTING, 'LA PAZ', 'regional@example.com', 'Responsable');
        $recipients->add(PendingBitacoraMailService::RECIPIENTS_SETTING, ReportMailRecipients::NATIONAL, 'shared@example.com', 'Operaciones');
        $recipients->add(PendingBitacoraMailService::RECIPIENTS_SETTING, ReportMailRecipients::NATIONAL, 'retry@example.com', 'Control');
        $recipients->add(CarteroPendingReport::RECIPIENTS_SETTING, ReportMailRecipients::NATIONAL, 'shared@example.com', 'Operaciones');

        $command = 'operations:send-national-pending-reports';
        $event = collect(Schedule::events())->first(fn ($event) => str_contains($event->command ?? '', $command));
        $this->assertSame('0 20 * * *', $event->expression);
        $this->assertSame('America/La_Paz', $event->timezone);
        $this->assertFalse($event->isDue($this->app));

        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->artisan($command)->assertSuccessful();
        $this->assertCount(0, $transport->messages());

        $shouldFail = true;
        Event::listen(MessageSending::class, function (MessageSending $event) use (&$shouldFail): void {
            if ($shouldFail && $event->message->getTo()[0]->getAddress() === 'retry@example.com') {
                throw new RuntimeException('Fallo de correo simulado.');
            }
        });

        $this->travel(1)->minute();
        $this->assertTrue($event->isDue($this->app));
        $this->artisan($command)->assertFailed();
        $this->assertCount(2, $transport->messages());

        $shouldFail = false;
        $this->artisan($command)->assertSuccessful();
        $this->artisan($command)->assertSuccessful();
        $messages = $transport->messages()->map(fn ($sent) => $sent->getOriginalMessage());
        $this->assertSame(['shared@example.com', 'shared@example.com', 'retry@example.com'], $messages
            ->map(fn ($message) => $message->getTo()[0]->getAddress())->all());
        $this->assertStringContainsString('Bitácoras de las regionales', $messages[0]->getSubject());
        $this->assertStringContainsString('Envíos pendientes en CARTERO', $messages[1]->getSubject());
        $this->assertStringContainsString('Total nacional de CN-33 pendientes: 1', $messages[2]->getTextBody());
        foreach ($messages as $message) {
            [$image] = $message->getAttachments();
            $this->assertSame('image/png', $image->getContentType());
            $this->assertSame('inline', $image->getDisposition());
        }

        $this->travel(1)->day();
        $this->artisan($command)->assertSuccessful();
        $this->assertCount(6, $transport->messages());
    }

    public function test_changing_package_state_from_all_packages_synchronizes_cartero_assignment(): void
    {
        DB::table('paquetes_contrato')->insert($this->contractRow(36815, 'CONTRATO-002', 13));
        DB::table('cartero')->insert($this->assignmentRow(29139, 36815, 13));

        $request = Request::create('/todos-paquetes/contrato/36815/estado', 'PATCH', [
            'estado_id' => 27,
        ]);

        (new TodosPaquetesController())->updateEstado($request, 'contrato', 36815);

        $this->assertSame(27, (int) DB::table('paquetes_contrato')->where('id', 36815)->value('estados_id'));
        $this->assertSame(27, (int) DB::table('cartero')->where('id', 29139)->value('id_estados'));
    }

    public function test_assigned_city_filter_always_contains_the_nine_department_capitals(): void
    {
        $method = new ReflectionMethod(CarterosController::class, 'assignedPackageDestinationCities');
        $method->setAccessible(true);

        $cities = $method->invoke(new CarterosController())->pluck('value')->all();

        $this->assertSame([
            'COCHABAMBA',
            'LA PAZ',
            'ORURO',
            'POTOSI',
            'SANTA CRUZ',
            'SUCRE',
            'TARIJA',
            'TRINIDAD',
            'COBIJA',
        ], $cities);
    }

    private function combinedDataResponse(int $estadoId, bool $includePackageStateMatches = false)
    {
        $method = new ReflectionMethod(CarterosController::class, 'combinedDataResponse');
        $method->setAccessible(true);

        return $method->invoke(
            new CarterosController(),
            Request::create('/api/carteros/asignados', 'GET'),
            $estadoId,
            null,
            true,
            $includePackageStateMatches,
        );
    }

    private function contractRow(int $id, string $codigo, int $estadoId): array
    {
        return [
            'id' => $id,
            'codigo' => $codigo,
            'cod_especial' => null,
            'origen' => 'COCHABAMBA',
            'nombre_d' => 'Destinatario',
            'telefono_d' => '70000000',
            'destino' => 'LA PAZ',
            'direccion_d' => 'Direccion',
            'peso' => 1,
            'estados_id' => $estadoId,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function assignmentRow(int $id, ?int $packageId, int $estadoId): array
    {
        return [
            'id' => $id,
            'id_paquetes_contrato' => $packageId,
            'id_estados' => $estadoId,
            'id_user' => 38,
            'intento' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function createTables(): void
    {
        Schema::create('eventos', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre_evento');
        });
        foreach (['eventos_ems', 'eventos_certi', 'eventos_ordi', 'eventos_contrato', 'eventos_tiktoker'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->string('codigo');
                $table->unsignedBigInteger('evento_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();
            });
        }
        Schema::create('estados', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre_estado');
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('ciudad')->nullable();
        });
        (require database_path('migrations/2026_12_14_100000_create_paquetes_int_postalshepper_table.php'))->up();
        (require database_path('migrations/2026_12_14_100300_add_postal_shopper_tracking_tables.php'))->up();
        Schema::create('paquetes_ems', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo');
            $table->string('origen')->nullable();
            $table->string('nombre_destinatario')->nullable();
            $table->string('telefono_destinatario')->nullable();
            $table->string('direccion')->nullable();
            $table->string('ciudad')->nullable();
            $table->decimal('peso')->nullable();
            $table->decimal('precio')->nullable();
            $table->unsignedBigInteger('estado_id');
            $table->timestamps();
        });
        Schema::create('paquetes_certi', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo');
            $table->string('cod_especial')->nullable();
            $table->string('destinatario')->nullable();
            $table->string('telefono')->nullable();
            $table->string('cuidad')->nullable();
            $table->string('zona')->nullable();
            $table->decimal('peso')->nullable();
            $table->unsignedBigInteger('fk_estado');
            $table->timestamps();
        });
        Schema::create('paquetes_ordi', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo');
            $table->string('cod_especial')->nullable();
            $table->string('destinatario')->nullable();
            $table->string('telefono')->nullable();
            $table->string('ciudad')->nullable();
            $table->string('zona')->nullable();
            $table->decimal('peso')->nullable();
            $table->unsignedBigInteger('fk_estado');
            $table->timestamps();
        });
        Schema::create('paquetes_contrato', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo');
            $table->string('cod_especial')->nullable();
            $table->string('origen')->nullable();
            $table->string('nombre_d')->nullable();
            $table->string('telefono_d')->nullable();
            $table->string('destino')->nullable();
            $table->string('provincia')->nullable();
            $table->string('direccion_d')->nullable();
            $table->decimal('peso')->nullable();
            $table->unsignedBigInteger('estados_id');
            $table->timestamps();
        });
        Schema::create('solicitud_clientes', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo_solicitud')->nullable();
            $table->string('barcode')->nullable();
            $table->string('cod_especial')->nullable();
            $table->string('origen')->nullable();
            $table->string('nombre_destinatario')->nullable();
            $table->string('telefono_destinatario')->nullable();
            $table->string('ciudad')->nullable();
            $table->string('direccion')->nullable();
            $table->decimal('peso')->nullable();
            $table->decimal('precio')->nullable();
            $table->unsignedBigInteger('estado_id');
            $table->timestamps();
        });
        Schema::create('cartero', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('id_paquetes_ems')->nullable();
            $table->unsignedBigInteger('id_paquetes_certi')->nullable();
            $table->unsignedBigInteger('id_paquetes_ordi')->nullable();
            $table->unsignedBigInteger('id_paquetes_contrato')->nullable();
            $table->unsignedBigInteger('id_paquetes_int_postalshepper')->nullable();
            $table->unsignedBigInteger('id_solicitud_cliente')->nullable();
            $table->unsignedBigInteger('id_estados');
            $table->unsignedBigInteger('id_user')->nullable();
            $table->unsignedInteger('intento')->default(0);
            $table->string('recibido_por')->nullable();
            $table->text('descripcion')->nullable();
            $table->string('imagen')->nullable();
            $table->string('imagen_devolucion')->nullable();
            $table->timestamps();
        });
    }
}
