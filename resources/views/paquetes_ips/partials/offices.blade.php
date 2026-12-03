@if(!empty($combinedOffices))
    @if(!empty($compactOfficeContext))
        <details class="ips-office-context">
            <summary>Ver las {{ count($combinedOffices) }} oficinas incluidas</summary>
    @else
        <section class="card mb-3" aria-label="Oficinas IPS unificadas">
    @endif
        <div class="card-body py-3">
            @if(empty($compactOfficeContext))<strong>Trabajando con las {{ count($combinedOffices) }} oficinas de La Paz</strong>@endif
            <p class="small text-muted mb-2">@if(empty($compactOfficeContext))Todos sus paquetes aparecen en una sola tabla y bandeja. @endif Cada recepción y entrega se registra en la oficina correspondiente al paquete.</p>
            <div class="d-flex flex-wrap" style="gap: .5rem">
                @foreach($combinedOffices as $assignedOffice)
                    <span class="badge badge-primary px-3 py-2">{{ $assignedOffice['office_name'] }} · {{ $assignedOffice['office_fcd'] }}</span>
                @endforeach
            </div>
        </div>
    @if(!empty($compactOfficeContext))</details>@else</section>@endif
@elseif($link && count($link->offices()) > 1)
    @if(!empty($compactOfficeContext))
        <details class="ips-office-context">
            <summary>Abrir otra oficina</summary>
    @else
        <section class="card mb-3" aria-label="Oficinas IPS asignadas">
    @endif
        <div class="card-body py-3">
            @if(empty($compactOfficeContext))<strong>Trabajando en {{ $link->ips_office_name ?: 'Oficina '.$link->ips_office_cd }}</strong>@endif
            <p class="small text-muted mb-2">Puedes abrir varias oficinas a la vez. Cada pestaña conserva su propia bandeja y sus operaciones pendientes.</p>
            <div class="d-flex flex-wrap" style="gap: .5rem">
                @php
                    $officeRoute = request()->route()?->getName() ?: 'ips.index';
                    $officeRouteParameters = request()->route()?->parameters() ?? [];
                @endphp
                @foreach($link->offices() as $assignedOffice)
                    <a class="btn btn-sm {{ $assignedOffice['office_cd'] === (int) $link->ips_office_cd ? 'btn-primary' : 'btn-outline-primary' }}"
                       href="{{ route($officeRoute, $officeRouteParameters + ['office_cd' => $assignedOffice['office_cd']]) }}"
                       target="_blank" rel="noopener"
                       aria-label="Abrir {{ $assignedOffice['office_name'] ?: 'oficina '.$assignedOffice['office_cd'] }} en otra pestaña">
                        {{ $assignedOffice['office_name'] ?: 'Oficina '.$assignedOffice['office_cd'] }}
                        @if($assignedOffice['office_fcd']) · {{ $assignedOffice['office_fcd'] }} @endif
                        <i class="fas fa-external-link-alt ml-1" aria-hidden="true"></i>
                    </a>
                @endforeach
            </div>
        </div>
    @if(!empty($compactOfficeContext))</details>@else</section>@endif
@endif
