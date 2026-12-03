<div class="alert alert-light border d-flex flex-wrap justify-content-between">
    <span><strong>Regional:</strong> {{ $row->regional ?: 'Sin regional' }}</span>
    <span><strong>Total paquetes:</strong> {{ \App\Support\BolivianNumber::format($packages->count()) }}</span>
    <span><strong>Peso total:</strong> {{ \App\Support\BolivianNumber::format((float) ($row->peso_total ?? 0), 3) }}</span>
</div>
<div class="table-responsive">
    <table class="table table-sm table-striped table-hover mb-0">
        <thead>
            <tr>
                <th>#</th>
                <th>Servicio</th>
                <th>Codigo del paquete</th>
                <th>Origen</th>
                <th>Destino</th>
                <th>Destinatario</th>
                <th class="text-right">Peso</th>
                <th>Envio CN-33</th>
            </tr>
        </thead>
        <tbody>
            @forelse($packages as $package)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $package->servicio ?: '-' }}</td>
                    <td><strong>{{ $package->codigo ?: '-' }}</strong></td>
                    <td>{{ $package->origen ?: '-' }}</td>
                    <td>{{ $package->destino ?: '-' }}</td>
                    <td>{{ $package->destinatario ?: '-' }}</td>
                    <td class="text-right">{{ \App\Support\BolivianNumber::format((float) $package->peso, 3) }}</td>
                    <td>{{ optional($package->dispatch_created_at ?? $package->created_at)->format('d/m/Y H:i') ?: '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">
                        No se encontraron paquetes para este CN-33.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
