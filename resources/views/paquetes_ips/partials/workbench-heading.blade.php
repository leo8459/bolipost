<header class="ips-workbench-heading">
    <span class="ips-workbench-icon" aria-hidden="true"><i class="fas {{ $workbenchMode === 'delivery' ? 'fa-hand-holding-heart' : 'fa-dolly' }}"></i></span>
    <div class="ips-workbench-heading-content">
        @if($officeWorkbench)
            <h1>{{ $officeDelivery ? 'Paquetes por entregar' : 'Recepción en oficina' }}</h1>
            <p>{{ $officeDelivery ? 'Localiza un paquete recibido y registra la entrega cuando el destinatario lo reciba.' : 'Escanea el paquete que llegó a tu oficina y revisa el paso que indica IPS.' }}</p>
        @else
            <span class="ips-workbench-mode">{{ $workbenchMode === 'delivery' ? 'ESTÁS EN ENTREGA' : 'ESTÁS EN RECEPCIÓN' }}</span>
            <h1>{{ $workbenchMode === 'delivery' ? 'Reparto y entrega al destinatario' : $pageTitle }}</h1>
            <p>{{ $workbenchMode === 'delivery' ? 'Gestiona el reparto y confirma la entrega final cuando el destinatario reciba el paquete.' : $pageDescription }}</p>
        @endif
    </div>
    @if($link)
        <div class="ips-workbench-office"><i class="fas fa-building" aria-hidden="true"></i><span><small>{{ empty($combinedOffices) ? 'OFICINA DE TRABAJO' : 'OFICINAS DE TRABAJO' }}</small><strong>{{ empty($combinedOffices) ? ($link->ips_office_name ?: 'Oficina '.$link->ips_office_cd) : 'La Paz · '.count($combinedOffices).' oficinas' }}</strong></span></div>
    @endif
</header>
