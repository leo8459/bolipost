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
$request = Illuminate\Http\Request::create('http://bolipost.test/internacional/recepcion-oficina');
$request->setUserResolver(fn () => $user);
$request->setLaravelSession(app('session')->driver());
$app->instance('request', $request);

$ips = Mockery::mock(App\Services\SitraIpsClient::class);
$ips->shouldReceive('packages')->andReturn(['data' => [], 'meta' => ['total' => 0]]);
$ips->shouldReceive('deliveryCatalog')->with(2)->andReturn(['customs_release_statuses' => [
    ['CUSTOMS_RELEASE_STATUS_CD' => 'R', 'CUSTOMS_RELEASE_STATUS_NM' => 'Liberación de prueba'],
]]);
$view = app(App\Http\Controllers\PaquetesIpsController::class)->index($request, $ips, 'recepcion-oficina');
$template = preg_replace('/^@extends[^\n]*\n/', '', file_get_contents(resource_path('views/paquetes_ips/index.blade.php')));

echo Illuminate\Support\Facades\Blade::render($template.' @yield("css") @yield("content") @yield("js")',
    $view->getData() + ['errors' => new Illuminate\Support\ViewErrorBag]);
