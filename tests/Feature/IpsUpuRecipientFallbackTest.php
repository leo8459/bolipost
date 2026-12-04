<?php

namespace Tests\Feature;

use App\Http\Controllers\PaquetesIpsController;
use App\Models\PaqueteUpu;
use App\Models\User;
use App\Models\UserIpsLink;
use App\Services\SitraIpsClient;
use App\Services\SitraTrackingEventsClient;
use Illuminate\Http\Client\Request as IpsRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IpsUpuRecipientFallbackTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2025_06_11_195557_create_permission_tables.php'))->up();
        (require database_path('migrations/2026_11_12_000000_create_paquetes_upu_table.php'))->up();
        (require database_path('migrations/2026_12_03_120000_add_bandeja_to_paquetes_upu_table.php'))->up();
        Gate::before(fn ($user, $ability) => $ability !== 'feature.dashboard.facturacion');
    }

    private function package(array $overrides = []): array
    {
        return array_replace([
            'codigo' => 'RE052612365ES', 'event_cd' => 32, 'office_cd' => 17,
            'state_cd' => 0, 'destination_country' => 'BO', 'allowed_actions' => ['EMI'],
            'local_id' => '', 'recipient' => null, 'phone' => null, 'city' => 'La Paz',
            'address' => null, 'office_name' => 'LA PAZ LC/AO', 'next_office_name' => '',
            'weight_kg' => 0.140, 'mail_class' => 'U', 'dutiable_ind' => null,
            'stage' => ['label' => 'Recibido', 'tone' => 'info'],
        ], $overrides);
    }

    private function localPackage(array $overrides = []): PaqueteUpu
    {
        return PaqueteUpu::create(array_replace([
            'codigo' => 'RE052612365ES', 'destinatario' => 'Destinatario UPU',
            'telefono' => '70011122', 'destino' => 'LA PAZ', 'zona' => 'Zona UPU', 'peso' => 0.140,
        ], $overrides));
    }

    private function request(array $input, string $method = 'GET'): Request
    {
        $user = new User(['name' => 'Operador', 'ciudad' => 'LA PAZ']);
        $user->id = 7001;
        $user->setRelation('ipsLink', new UserIpsLink([
            'ips_user_pid' => 73, 'ips_office_cd' => 17, 'active' => true,
        ]));
        $this->actingAs($user);
        $request = Request::create('/internacional/almacen/por-entregar', $method, $input);
        $request->setUserResolver(fn () => $user);
        $request->setLaravelSession(app('session')->driver());

        return $request;
    }

    private function listing(array $packages, bool $json = false, string $search = '', string $bandeja = '', string $recipientSearch = '')
    {
        $request = $this->request(['q' => $search, 'bandeja' => $bandeja, 'recipient_address_q' => $recipientSearch]);
        if ($json) {
            $request->headers->set('Accept', 'application/json');
        }
        $ips = Mockery::mock(SitraIpsClient::class);
        if ($bandeja === '' && $recipientSearch === '') {
            $ips->shouldReceive('packages')->once()->with(Mockery::on(fn ($filters) =>
                $filters['q'] === $search && $filters['status'] === 'warehouse' && $filters['office_cd'] === 17
            ))->andReturn(['data' => $packages, 'meta' => ['total' => count($packages)]]);
        } else {
            $ips->shouldNotReceive('packages');
        }

        return app(PaquetesIpsController::class)->warehouse($request, $ips, 'por-entregar');
    }

    public static function missingRecipients(): array
    {
        return ['null' => [null], 'empty' => [''], 'whitespace' => [" \t "]];
    }

    #[DataProvider('missingRecipients')]
    public function test_missing_sitra_recipient_uses_the_matching_upu_record(?string $recipient): void
    {
        $this->localPackage();
        $package = $this->listing([$this->package(['recipient' => $recipient])])
            ->getData()['packages']->items()[0];

        $this->assertSame('Destinatario UPU', $package['recipient']);
        $this->assertSame('70011122', $package['phone']);
        $this->assertSame('Zona UPU', $package['address']);
        $this->assertSame(['EMI'], $package['allowed_actions']);
        $this->assertSame(32, $package['event_cd']);
    }

    public function test_local_address_takes_priority_when_sitra_has_all_recipient_fields(): void
    {
        $this->localPackage();
        $package = $this->listing([$this->package([
            'recipient' => 'Destinatario SITRA', 'phone' => '70099988', 'address' => 'Calle SITRA',
        ])])->getData()['packages']->items()[0];

        $this->assertSame('Destinatario SITRA', $package['recipient']);
        $this->assertSame('70099988', $package['phone']);
        $this->assertSame('Zona UPU', $package['address']);
        $this->assertDatabaseHas('paquetes_upu', ['codigo' => 'RE052612365ES', 'destinatario' => 'Destinatario UPU']);
    }

    public function test_only_missing_fields_are_completed_when_sitra_has_some_recipient_data(): void
    {
        $this->localPackage();
        $package = $this->listing([$this->package(['recipient' => 'Nombre SITRA', 'phone' => '   '])])
            ->getData()['packages']->items()[0];

        $this->assertSame('Nombre SITRA', $package['recipient']);
        $this->assertSame('70011122', $package['phone']);
        $this->assertSame('Zona UPU', $package['address']);
    }

    public function test_blank_or_missing_local_address_keeps_sitra_address(): void
    {
        $this->localPackage(['destinatario' => null, 'telefono' => '', 'zona' => '   ']);
        $packages = [
            $this->package(['address' => 'Calle IPS']),
            $this->package(['codigo' => 'RR123456789DE', 'address' => 'Avenida IPS']),
        ];
        $result = $this->listing($packages)->getData()['packages']->items();

        $this->assertSame($packages, $result);
    }

    public function test_search_fragments_render_the_upu_recipient_and_escape_local_text(): void
    {
        $this->localPackage(['destinatario' => 'MARCO <UPU>', 'zona' => 'Zona <UPU>', 'bandeja' => 'Piso <3>']);
        $response = $this->listing([$this->package(['address' => 'Calle IPS'])], true, 'RE052612365ES');

        $this->assertSame(200, $response->getStatusCode());
        $html = $response->getData(true)['html'];
        $this->assertStringContainsString('data-search-on-paste', $html);
        $this->assertStringContainsString('RE052612365ES', $html);
        $this->assertStringContainsString('MARCO &lt;UPU&gt;', $html);
        $this->assertStringContainsString('70011122', $html);
        $this->assertStringContainsString('Zona &lt;UPU&gt;', $html);
        $this->assertStringContainsString('Piso &lt;3&gt;', $html);
        $this->assertStringNotContainsString('MARCO <UPU>', $html);
        $this->assertStringNotContainsString('Calle IPS', $html);
    }

    public function test_bandeja_search_is_local_case_insensitive_and_limited_to_the_users_destination(): void
    {
        $this->localPackage(['bandeja' => 'LP_03 Pasillo']);
        $this->localPackage(['codigo' => 'RR123456789DE', 'bandeja' => 'LPX03']);
        $this->localPackage(['codigo' => 'RR123456788DE', 'bandeja' => 'LP_03', 'destino' => 'PANDO']);

        $response = $this->listing([], true, bandeja: 'lp_03');

        $this->assertSame(200, $response->getStatusCode());
        $html = $response->getData(true)['html'];
        $this->assertStringContainsString('name="bandeja"', $html);
        $this->assertStringContainsString('<th scope="col">Bandeja</th>', $html);
        $this->assertStringContainsString('LP_03 Pasillo', $html);
        $this->assertStringContainsString('RE052612365ES', $html);
        $this->assertStringNotContainsString('RR123456789DE', $html);
        $this->assertStringNotContainsString('RR123456788DE', $html);
    }

    public function test_search_by_service_prefix_also_respects_destination_and_bandeja(): void
    {
        $this->localPackage(['codigo' => 'LX123456789DE', 'bandeja' => 'LP-01']);
        $this->localPackage(['codigo' => 'LX123456788DE', 'bandeja' => 'LP-02']);
        $this->localPackage(['codigo' => 'LX123456787DE', 'bandeja' => 'LP-01', 'destino' => 'ORURO']);
        $this->localPackage(['codigo' => 'RX123456789LX', 'bandeja' => 'LP-01']);
        $this->localPackage(['codigo' => 'RR123456789DE', 'bandeja' => 'LP-01', 'destinatario' => 'Comercial LX']);

        $packages = $this->listing([], bandeja: 'LP-01', recipientSearch: 'lx')->getData()['packages'];

        $this->assertSame(['RR123456789DE', 'LX123456789DE'], array_column($packages->items(), 'codigo'));
    }

    public function test_an_lx_package_found_by_prefix_can_be_selected_and_delivered_in_ips(): void
    {
        $code = 'LX123456789DE';
        $this->localPackage(['codigo' => $code]);

        $listing = $this->listing([], json: true, recipientSearch: 'LX');
        $this->assertStringContainsString('value="'.$code.'"', $listing->getData(true)['html']);

        $package = $this->package(['codigo' => $code, 'event_at' => '2026-11-13T12:00:00+00:00']);
        config()->set('services.sitra_ips.base_url', 'https://ips.test');
        config()->set('services.sitra_ips.token', 'test-token');
        Http::preventStrayRequests();
        Http::fake([
            'https://ips.test/api/v1/ips/usuarios/73' => Http::response(['data' => ['user_pid' => 73, 'office_cd' => 17]]),
            'https://ips.test/api/v1/ips/paquetes/'.$code.'?*' => Http::response(['data' => [
                'package' => $package,
                'events' => [['EVENT_TYPE_CD' => 32, 'EVENT_OFFICE_CD' => 17]],
            ]]),
            'https://ips.test/api/v1/ips/paquetes/'.$code.'/entrega' => Http::response(['status' => 'succeeded']),
        ]);

        $ips = app(SitraIpsClient::class);
        $controller = app(PaquetesIpsController::class);
        $selection = $this->request(['codigo' => $code], 'POST');
        $selection->headers->set('Accept', 'application/json');
        $this->assertSame(['EMI'], $controller->addDeliverySelection($selection, $ips)->getData(true)['package']['allowed_actions']);

        $tracking = Mockery::mock(SitraTrackingEventsClient::class);
        $tracking->shouldReceive('forget')->once()->with($code);
        $operation = $this->request([
            'codigo' => $code, 'action' => 'EMI', 'confirmed' => '1', 'delivery_mode' => 'NO_DOMICILIARIA',
        ], 'POST');
        $this->assertSame('succeeded', $controller->operateDelivery($operation, $ips, $tracking)->getData(true)['status']);
        Http::assertSent(fn (IpsRequest $request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/'.$code.'/entrega')
            && $request['event'] === 'EMI'
            && $request['office_cd'] === 17);
    }

    public function test_search_fragments_show_when_neither_source_has_an_address(): void
    {
        $this->localPackage(['zona' => '   ']);
        $response = $this->listing([$this->package(['address' => '   '])], true, 'RE052612365ES');

        $this->assertStringContainsString('Sin dirección registrada', $response->getData(true)['html']);
    }

    public function test_a_page_looks_up_local_recipient_data_in_one_query(): void
    {
        $this->localPackage();
        $this->localPackage(['codigo' => 'RR123456789DE', 'destinatario' => 'Otro destinatario UPU']);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $packages = $this->listing([$this->package(), $this->package(['codigo' => 'RR123456789DE'])])
            ->getData()['packages']->items();
        $localQueries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'from "paquetes_upu"'));
        DB::disableQueryLog();

        $this->assertCount(1, $localQueries);
        $this->assertSame('Destinatario UPU', $packages[0]['recipient']);
        $this->assertSame('Otro destinatario UPU', $packages[1]['recipient']);
    }
}
