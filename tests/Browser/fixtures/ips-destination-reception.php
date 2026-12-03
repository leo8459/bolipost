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
if ($delivery) {
    Illuminate\Support\Facades\Schema::create('paquetes_upu', function (Illuminate\Database\Schema\Blueprint $table) {
        foreach (['codigo', 'destinatario', 'telefono', 'zona', 'bandeja'] as $column) {
            $table->string($column)->nullable();
        }
    });
}
$path = $delivery ? '/internacional/almacen/por-entregar' : '/internacional/recepcion-oficina';
$fragment = $delivery && ($argv[2] ?? null) === 'listing';
$query = $fragment ? ['office_cd' => 2, 'recipient_address_q' => ($argv[3] ?? '') ?: null] : [];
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
], ['RR000000001DE', 'RR000000002DE']) : [];
if ($fragment) {
    $request->headers->set('Accept', 'application/json');
    $selectedCodes = array_slice($argv, 4);
    $selection = collect($packages)->whereIn('codigo', $selectedCodes)
        ->mapWithKeys(fn ($package) => [$package['codigo'] => ['status' => 'ready', 'package' => $package]])->all();
    $request->session()->put('ips_delivery_workbench.'.$user->id.$user->ipsLink->officeSessionSuffix(), $selection);
}
$ips->shouldReceive('packages')->andReturnUsing(function (array $filters) use ($packages) {
    $rows = array_values(array_filter($packages, fn ($package) => $filters['q'] === '' || $package['codigo'] === $filters['q']));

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
