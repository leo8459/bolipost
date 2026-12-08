<?php

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

config([
    'cache.default' => 'array', 'session.driver' => 'array',
    'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
]);
(require database_path('migrations/2025_06_11_195557_create_permission_tables.php'))->up();
Illuminate\Support\Facades\URL::forceRootUrl('http://bolipost.test');
Illuminate\Support\Facades\Gate::before(fn () => true);

$user = new App\Models\User(['name' => 'Operador', 'ciudad' => 'LA PAZ']);
$user->id = 7001;
$user->setRelation('ipsLink', new App\Models\UserIpsLink([
    'ips_user_pid' => 73, 'ips_office_cd' => 2, 'ips_office_fcd' => 'BOLPBB',
    'ips_office_name' => 'LA PAZ EMS', 'active' => true,
]));
auth()->setUser($user);
$delivery = ($argv[1] ?? null) === 'delivery';
$fragment = ($argv[2] ?? null) === 'listing';
if ($delivery || $fragment) {
    Illuminate\Support\Facades\Schema::create('paquetes_upu', function (Illuminate\Database\Schema\Blueprint $table) {
        foreach (['codigo', 'destinatario', 'telefono', 'zona', 'bandeja'] as $column) {
            $table->string($column)->nullable();
        }
    });
}
$path = $delivery ? '/internacional/almacen/por-entregar' : '/internacional/recepcion-oficina';
$query = $fragment ? ['office_cd' => 2, ($delivery ? 'recipient_address_q' : 'q') => ($argv[3] ?? '') ?: null] : [];
$request = Illuminate\Http\Request::create('http://bolipost.test'.$path, 'GET', $query);
$request->setUserResolver(fn () => $user);
$request->setLaravelSession(app('session')->driver());
$app->instance('request', $request);

$ips = Mockery::mock(App\Services\SitraIpsClient::class);
$packages = $delivery ? array_map(fn ($code) => [
    'codigo' => $code, 'event_cd' => 32, 'office_cd' => 2, 'state_cd' => 0, 'destination_country' => 'BO',
    'local_id' => '', 'recipient' => 'Persona de prueba', 'phone' => '72000000', 'city' => 'La Paz',
    'address' => 'Calle de prueba', 'office_name' => 'LA PAZ EMS', 'next_office_name' => '',
    'weight_kg' => 0.14, 'mail_class' => 'U', 'bandeja' => 'A-12',
    'stage' => ['label' => 'Recibido en oficina', 'tone' => 'info'], 'allowed_actions' => ['EMI'],
], ['RR000000001DE', 'RR000000002DE', 'LX088737892NL']) : [];
if ($delivery) {
    $packages[0] = array_replace($packages[0], [
        'event_cd' => 36, 'destination_receipt_confirmed' => true,
        'stage' => ['label' => 'Intento de entrega fallido', 'tone' => 'warning'],
        'allowed_actions' => ['HANDOVER_AGENT', 'DELIVER_AFTER_ATTEMPT'],
    ]);
    $packages[2] = array_replace($packages[2], [
        'event_cd' => 34, 'state_cd' => 1, 'retention_reason_cd' => 65, 'destination_country' => '',
        'stage' => ['label' => 'En Aduana', 'tone' => 'warning'],
        'allowed_actions' => ['CUSTOMS_RETURN', 'DELIVER_AFTER_CUSTOMS'],
    ]);
    $ips->shouldReceive('package')->andReturnUsing(fn ($code) => ['package' => collect($packages)->firstWhere('codigo', $code)]);
}
if (! $delivery && $fragment) {
    $customsHoldRecorded = in_array('--customs-hold-recorded', $argv, true);
    foreach ([
        'EX000000001NL' => [1251, ['CUSTOMS_INFO']], 'EX000000002NL' => [1251, ['CUSTOMS_INFO']],
        'RX000000003NL' => [35, ['EMG']], 'UU007266073DE' => [13, ['EMG']],
        'LX000000004NL' => [35, ['EMG']], 'EX000000005NL' => [1251, []], 'RX000000006NL' => [32, []],
        'LP000000008MY' => [31, []],
        'LX088737892NL' => $customsHoldRecorded ? [34, ['CUSTOMS_RETURN']] : [31, ['CUSTOMS_HOLD']],
    ] as $code => [$event, $actions]) {
        $packages[] = [
            'codigo' => $code, 'event_cd' => $event, 'office_cd' => $event === 32 ? 2 : 1,
            'next_office_cd' => $event === 31 ? null : 2, 'next_office_name' => $event === 31 ? '' : 'LA PAZ EMS',
            'state_cd' => in_array($event, [31, 34, 1251], true) ? 1 : 0,
            'retention_reason_cd' => $event === 34 ? 65 : null,
            'destination_country' => 'BO', 'local_id' => '', 'recipient' => 'Persona de prueba', 'phone' => null,
            'city' => 'La Paz', 'address' => 'Calle de prueba', 'office_name' => 'Oficina IPS',
            'weight_kg' => 0.21, 'mail_class' => 'U', 'dutiable_ind' => null,
            'stage' => ['label' => 'Paquete IPS', 'tone' => 'info'], 'allowed_actions' => $actions,
        ];
    }
    $ips->shouldReceive('package')->andReturnUsing(fn ($code) => ['package' => collect($packages)->firstWhere('codigo', $code)]);
}
if ($fragment) {
    $request->headers->set('Accept', 'application/json');
    $selectedCodes = array_slice($argv, 4);
    $selection = collect($packages)->whereIn('codigo', $selectedCodes)
        ->mapWithKeys(fn ($package) => [$package['codigo'] => ['status' => 'ready', 'package' => $package]])->all();
    $workflow = $delivery ? 'delivery' : 'international_emg';
    $request->session()->put('ips_'.$workflow.'_workbench.'.$user->id.$user->ipsLink->officeSessionSuffix(), $selection);
}
$ips->shouldReceive('packages')->andReturnUsing(function (array $filters) use ($packages) {
    $rows = array_values(array_filter($packages, fn ($package) => str_contains($package['codigo'], $filters['q'])));

    return ['data' => $rows, 'meta' => ['total' => count($rows)]];
});
$ips->shouldReceive('deliveryCatalog')->with(2)->andReturn(['customs_release_statuses' => [
    ['CUSTOMS_RELEASE_STATUS_CD' => 'R', 'CUSTOMS_RELEASE_STATUS_NM' => 'Liberación de prueba'],
]]);
$controller = app(App\Http\Controllers\PaquetesIpsController::class);
$view = $delivery ? $controller->warehouse($request, $ips, 'por-entregar') : $controller->index($request, $ips, 'recepcion-oficina');
if ($fragment) {
    echo $view->getContent();
    return;
}
$template = preg_replace('/^@extends[^\n]*\n/', '', file_get_contents(resource_path('views/paquetes_ips/index.blade.php')));

echo Illuminate\Support\Facades\Blade::render($template.' @yield("css") @yield("content") @yield("js")',
    $view->getData() + ['errors' => new Illuminate\Support\ViewErrorBag]);
