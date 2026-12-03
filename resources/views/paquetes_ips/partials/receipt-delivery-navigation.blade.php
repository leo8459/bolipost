@php
    $officeSteps = [
        ['label' => 'Recibir en oficina', 'icon' => 'fa-dolly', 'route' => 'internacional.section', 'params' => ['section' => 'recepcion-oficina'], 'permission' => \App\Support\InternationalMenuAcl::SUBMENU_RECEIVE_DESTINATION, 'active' => !$officeDelivery],
        ['label' => 'Por entregar', 'icon' => 'fa-hand-holding-heart', 'route' => 'internacional.warehouse', 'params' => ['warehouseView' => 'por-entregar'], 'permission' => \App\Support\InternationalMenuAcl::SUBMENU_PENDING_DELIVERY, 'active' => $officeDelivery],
    ];
@endphp
<nav class="ips-office-nav" aria-label="Recepción y entrega de paquetes">
    @foreach($officeSteps as $step)
        @continue(!\App\Support\InternationalMenuAcl::userCanAccess(auth()->user(), $step['permission']))
        <a href="{{ route($step['route'], $step['params'] + (empty($combinedOffices) ? ['office_cd' => $link?->ips_office_cd] : [])) }}" @if($step['active']) aria-current="page" @endif>
            <i class="fas {{ $step['icon'] }}" aria-hidden="true"></i>{{ $step['label'] }}
        </a>
    @endforeach
</nav>
