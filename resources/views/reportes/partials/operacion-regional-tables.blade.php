@php
    $number = \App\Support\BolivianNumber::class;
    $contract = $services['contratos'];
@endphp

<section class="card" aria-labelledby="carga-heading">
    <div class="card-header"><h2 id="carga-heading" class="card-title">Carga por servicio</h2></div>
    <div class="table-responsive">
        <table class="table table-sm table-striped mb-0">
            <thead>
                <tr>
                    <th scope="col">Servicio</th>
                    <th scope="col" class="text-right">Guías de salida</th>
                    <th scope="col" class="text-right">Peso salida (kg)</th>
                    <th scope="col" class="text-right">Guías de entrada</th>
                    <th scope="col" class="text-right">Peso entrada (kg)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($services as $service)
                    <tr>
                        <th scope="row">{{ $service['label'] }}</th>
                        <td class="text-right">{{ $number::format($service['dispatched']) }}</td>
                        <td class="text-right">{{ $number::format($service['dispatch_weight'], 3) }}</td>
                        <td class="text-right">{{ $number::format($service['received']) }}</td>
                        <td class="text-right">{{ $number::format($service['receipt_weight'], 3) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="font-weight-bold">
                    <th scope="row">Total</th>
                    <td class="text-right">{{ $number::format($totals['dispatched']) }}</td>
                    <td class="text-right">{{ $number::format($totals['dispatch_weight'], 3) }}</td>
                    <td class="text-right">{{ $number::format($totals['received']) }}</td>
                    <td class="text-right">{{ $number::format($totals['receipt_weight'], 3) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</section>

<section class="card" aria-labelledby="contratos-heading">
    <div class="card-header"><h2 id="contratos-heading" class="card-title">Guías de contrato</h2></div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead>
                <tr>
                    <th scope="col" class="text-right">Guías únicas movidas</th>
                    <th scope="col" class="text-right">Admitidas</th>
                    <th scope="col" class="text-right">Despachadas</th>
                    <th scope="col" class="text-right">Recibidas</th>
                    <th scope="col" class="text-right">Entregadas</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="text-right font-weight-bold">{{ $number::format($contract['moved']) }}</td>
                    <td class="text-right">{{ $number::format($contract['admitted']) }}</td>
                    <td class="text-right">{{ $number::format($contract['dispatched']) }}</td>
                    <td class="text-right">{{ $number::format($contract['received']) }}</td>
                    <td class="text-right">{{ $number::format($contract['delivered']) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</section>

<section class="card" aria-labelledby="carteros-heading">
    <div class="card-header"><h2 id="carteros-heading" class="card-title">Guías entregadas por cartero</h2></div>
    <div class="table-responsive">
        <table class="table table-sm table-striped mb-0">
            <thead>
                <tr>
                    <th scope="col">Cartero</th>
                    @foreach ($services as $service)
                        <th scope="col" class="text-right">{{ $service['label'] }}</th>
                    @endforeach
                    <th scope="col" class="text-right">Total entregadas</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($couriers as $courier)
                    <tr>
                        <th scope="row">{{ $courier['name'] }}</th>
                        @foreach ($services as $key => $service)
                            <td class="text-right">{{ $number::format($courier['services'][$key] ?? 0) }}</td>
                        @endforeach
                        <td class="text-right font-weight-bold">{{ $number::format($courier['total']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($services) + 2 }}" class="text-muted">No hay entregas por cartero para este período.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="font-weight-bold">
                    <th scope="row">Total</th>
                    @foreach ($services as $key => $service)
                        <td class="text-right">{{ $number::format($couriers->sum('services.'.$key)) }}</td>
                    @endforeach
                    <td class="text-right">{{ $number::format($totals['courier_deliveries']) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</section>

<ul class="report-notes text-muted small pl-3 mb-3">
    @foreach ($notes as $note)
        <li>{{ $note }}</li>
    @endforeach
</ul>
