<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PendingBitacoraMailService;
use App\Support\BitacoraCn33Service;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BitacoraEnvioCn33Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('paquetes_ems', function (Blueprint $table) {
            $table->id();
            $table->string('cod_especial')->nullable();
            $table->string('codigo')->nullable();
            $table->string('origen')->nullable();
            $table->string('ciudad')->nullable();
            $table->string('nombre_destinatario')->nullable();
            $table->decimal('peso', 10, 3)->nullable();
            $table->decimal('precio', 10, 2)->nullable();
            $table->timestamp('envio_cn33')->nullable();
            $table->timestamps();
        });

        Schema::create('paquetes_contrato', function (Blueprint $table) {
            $table->id();
            $table->string('cod_especial')->nullable();
            $table->string('codigo')->nullable();
            $table->string('origen')->nullable();
            $table->string('destino')->nullable();
            $table->string('nombre_d')->nullable();
            $table->decimal('peso', 10, 3)->nullable();
            $table->decimal('precio', 10, 2)->nullable();
            $table->timestamp('envio_cn33')->nullable();
            $table->timestamps();
        });

        Schema::create('solicitud_clientes', function (Blueprint $table) {
            $table->id();
            $table->string('cod_especial')->nullable();
            $table->string('codigo_solicitud')->nullable();
            $table->string('barcode')->nullable();
            $table->string('origen')->nullable();
            $table->string('ciudad')->nullable();
            $table->string('nombre_destinatario')->nullable();
            $table->decimal('peso', 10, 3)->nullable();
            $table->decimal('precio', 10, 2)->nullable();
            $table->timestamp('envio_cn33')->nullable();
            $table->timestamps();
        });

        Schema::create('paquetes_int', function (Blueprint $table) {
            $table->id();
            $table->string('cod_especial')->nullable();
            $table->string('codigo')->nullable();
            $table->string('origen')->nullable();
            $table->string('destino')->nullable();
            $table->decimal('peso', 10, 3)->nullable();
            $table->decimal('precio', 10, 2)->nullable();
            $table->timestamp('envio_cn33')->nullable();
            $table->timestamps();
        });

        foreach (['eventos_ems', 'eventos_contrato'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table) {
                $table->id();
                $table->string('codigo');
                $table->unsignedBigInteger('evento_id');
                $table->timestamps();
            });
        }

        Schema::create('bitacoras', function (Blueprint $table) {
            $table->id();
            $table->string('cod_especial')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        foreach (['bitacoras', 'eventos_contrato', 'eventos_ems', 'paquetes_int', 'solicitud_clientes', 'paquetes_contrato', 'paquetes_ems'] as $tableName) {
            Schema::dropIfExists($tableName);
        }

        parent::tearDown();
    }

    public function test_bitacora_usa_envio_cn33_como_fecha_de_despacho(): void
    {
        DB::table('paquetes_ems')->insert([
            'cod_especial' => 'LPZ00001',
            'codigo' => 'EMS-001',
            'origen' => 'LA PAZ',
            'ciudad' => 'COCHABAMBA',
            'peso' => 2.5,
            'precio' => 10,
            'envio_cn33' => '2026-08-05 10:15:30',
            'created_at' => '2026-07-01 08:00:00',
            'updated_at' => '2026-08-05 10:15:30',
        ]);

        DB::table('eventos_ems')->insert([
            'codigo' => 'EMS-001',
            'evento_id' => 240,
            'created_at' => '2026-07-02 09:00:00',
            'updated_at' => '2026-07-02 09:00:00',
        ]);

        $summary = app(BitacoraCn33Service::class)->getDispatchSummary('LPZ00001');

        $this->assertTrue($summary['exists']);
        $this->assertSame('2026-08-05 10:15:30', $summary['dispatch_created_at']);
        $this->assertSame('2026-07-01 08:00:00', $summary['first_created_at']);
    }

    public function test_bitacora_mantiene_la_fecha_del_evento_para_cn33_historicos(): void
    {
        DB::table('paquetes_ems')->insert([
            'cod_especial' => 'LPZ00002',
            'codigo' => 'EMS-002',
            'origen' => 'LA PAZ',
            'ciudad' => 'ORURO',
            'peso' => 1.25,
            'precio' => 8,
            'envio_cn33' => null,
            'created_at' => '2026-07-01 08:00:00',
            'updated_at' => '2026-07-03 11:20:00',
        ]);

        DB::table('eventos_ems')->insert([
            'codigo' => 'EMS-002',
            'evento_id' => 240,
            'created_at' => '2026-07-03 11:20:00',
            'updated_at' => '2026-07-03 11:20:00',
        ]);

        $summary = app(BitacoraCn33Service::class)->getDispatchSummary('LPZ00002');

        $this->assertTrue($summary['exists']);
        $this->assertSame('2026-07-03 11:20:00', $summary['dispatch_created_at']);
        $this->assertSame('2026-07-01 08:00:00', $summary['first_created_at']);
    }

    public function test_pending_bitacora_email_always_sends_the_current_national_infographic(): void
    {
        config(['acl.route_permission.enabled' => false, 'mail.default' => 'array']);
        $this->travelTo(Carbon::parse('2026-12-07 12:00:00', config('app.timezone')));
        (require database_path('migrations/0001_01_01_000001_create_cache_table.php'))->up();
        (require database_path('migrations/2025_06_11_195557_create_permission_tables.php'))->up();
        (require database_path('migrations/2026_05_07_090000_create_app_settings_table.php'))->up();

        foreach ([
            ['CBB-PENDIENTE', 'COCHABAMBA', '2026-12-04 10:00:00'],
            ['BEN-PENDIENTE', 'BENI', '2026-12-05 10:00:00'],
            ['CBB-RECIENTE', 'COCHABAMBA', '2026-12-06 14:00:00'],
            ['CBB-REGISTRADO', 'COCHABAMBA', '2026-12-03 10:00:00'],
        ] as [$code, $regional, $dispatchedAt]) {
            DB::table('paquetes_ems')->insert([
                'cod_especial' => $code,
                'origen' => $regional,
                'envio_cn33' => $dispatchedAt,
                'created_at' => $dispatchedAt,
            ]);
        }
        DB::table('bitacoras')->insert(['cod_especial' => 'CBB-REGISTRADO', 'created_at' => '2026-12-07 08:00:00']);

        $user = new User(['name' => 'Operador']);
        $user->id = 1;
        $user->setRelation('roles', collect());
        $user->setRelation('permissions', collect());
        $nationalIndex = route('pending-bitacora-email.index');
        $index = route('pending-bitacora-email.index', ['department' => 'COCHABAMBA']);
        $nationalPreview = route('pending-bitacora-email.national.preview');
        $store = route('pending-bitacora-email.recipients.store');
        $send = route('pending-bitacora-email.send');
        $destroy = route('pending-bitacora-email.recipients.destroy');
        $this->actingAs($user)->post($send)->assertForbidden();
        $this->get($nationalPreview)->assertForbidden();
        $user->setRelation('roles', collect([new Role(['name' => config('acl.super_admin_role'), 'guard_name' => 'web'])]));

        $cochabamba = ['department' => 'COCHABAMBA', 'email' => 'cochabamba@example.com', 'name' => 'Ana'];
        $beni = ['department' => 'TRINIDAD', 'email' => 'beni@example.com', 'name' => 'Luis'];
        $laPaz = ['department' => 'LA PAZ', 'email' => 'lapaz@example.com', 'name' => 'Elena'];
        $national = ['department' => 'NACIONAL', 'email' => 'nacional@example.com', 'name' => 'Dirección Nacional'];
        foreach ([$cochabamba, $beni, $laPaz, $national] as $recipient) {
            $this->post($store, $recipient)->assertSessionHas('pending_bitacora_status');
        }

        $report = app(PendingBitacoraMailService::class)->report();
        $this->assertSame(2, $report['total']);
        $this->assertCount(9, $report['departments']);
        $this->get($index)->assertOk()
            ->assertSee('Bitácoras pendientes')
            ->assertSee('Enviar informe nacional')
            ->assertSee('Responsables de Cochabamba')
            ->assertDontSee('Enviar aviso')
            ->assertSee('cochabamba@example.com')
            ->assertSee('CBB-PENDIENTE')
            ->assertDontSee('BEN-PENDIENTE')
            ->assertDontSee('CBB-RECIENTE')
            ->assertDontSee('CBB-REGISTRADO');

        $this->post($send, $cochabamba)->assertSessionHasErrors('department');
        $this->post($send, ['department' => 'COCHABAMBA', 'email' => $national['email']])->assertSessionHasErrors('department');
        $this->post($send, ['email' => $beni['email']])->assertSessionHas('pending_bitacora_warning');
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertCount(0, $transport->messages());

        DB::table('bitacoras')->insert(['cod_especial' => 'CBB-PENDIENTE', 'created_at' => '2026-12-07 12:01:00']);

        $preview = $this->get($nationalPreview)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame([1536, 1024, IMAGETYPE_PNG], array_slice(getimagesizefromstring($preview->getContent()), 0, 3));
        $this->from($index)->post($send, ['email' => $national['email']])
            ->assertRedirect($nationalIndex)
            ->assertSessionHas('pending_bitacora_status');
        $this->assertCount(1, $transport->messages());
        $nationalMessage = $transport->messages()->first()->getOriginalMessage();
        $this->assertSame([$national['email']], array_map(fn ($address) => $address->getAddress(), $nationalMessage->getTo()));
        $this->assertStringContainsString('Nivel nacional', $nationalMessage->getSubject());
        $this->assertStringContainsString('Cochabamba — 0 — Ana', $nationalMessage->getTextBody());
        $this->assertStringContainsString('Beni (Trinidad) — 1 — Luis', $nationalMessage->getTextBody());
        $this->assertStringContainsString('Total nacional de CN-33 pendientes: 1', $nationalMessage->getTextBody());
        [$image] = $nationalMessage->getAttachments();
        $this->assertSame('image/png', $image->getContentType());
        $this->assertSame('inline', $image->getDisposition());
        $this->assertStringContainsString('src="cid:'.$image->getContentId().'"', $nationalMessage->getHtmlBody());
        $this->assertSame($preview->getContent(), $image->getBody());

        $this->delete($destroy, $cochabamba)->assertSessionHas('pending_bitacora_status');
        $this->get($index)->assertOk()->assertDontSee('cochabamba@example.com');
    }
}
