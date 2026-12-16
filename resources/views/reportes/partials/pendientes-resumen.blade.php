@php
    $counts = $dashboard['counts'];
    $states = $dashboard['states'];
    $regions = $dashboard['regions'];
    $people = $dashboard['people'];
    $mostAssigned = $people ? reset($people)['count'] : 0;
    $metrics = [
        'regional' => ['A cargo de regionales', 'fas fa-building'],
        'courier' => ['Con cartero asignado', 'fas fa-user-check'],
        'unknown' => ['Sin responsable identificado', 'fas fa-user-clock'],
    ];
    $share = static function ($count) use ($number, $total) {
        $percent = $count * 100 / $total;

        return match (true) {
            $count === 0 => '0 %',
            $count === $total => '100 %',
            $percent < 0.1 => '< 0,1 %',
            $percent > 99.9 => '> 99,9 %',
            default => $number::format($percent, $percent == round($percent) ? 0 : 1).' %',
        };
    };
    $stops = [];
    $offset = 0;
    foreach ($states as $label => $count) {
        $start = 100 * $offset / $total;
        $offset += $count;
        $stops[] = ($colors[$label] ?? '#586c83').' '.$start.'% '.(100 * $offset / $total).'%';
    }
    $firstRegion = array_key_first($regions);
    $highest = $regions[$firstRegion];
    $singleLeader = count($regions) > 1 && $firstRegion !== 'Sin identificar'
        && count(array_keys($regions, $highest, true)) === 1;
    $dateBasis = match ($filters['servicio'] ?? '') {
        'contratos' => 'recojo',
        'ems', 'express' => 'ingreso',
        default => 'recojo o ingreso',
    };
@endphp
<div class="pr-metrics">
    <div class="pr-panel pr-metric pr-total">
        <div><i class="fas fa-box-open" aria-hidden="true"></i> Total pendiente</div>
        <p><strong>{{ $number::format($total) }}</strong> {{ $total === 1 ? 'guía pendiente' : 'guías pendientes' }}</p>
    </div>
    @foreach ($metrics as $key => [$label, $icon])
        <div class="pr-panel pr-metric pr-{{ $key }}">
            <div><i class="{{ $icon }}" aria-hidden="true"></i> {{ $label }}</div>
            <p><strong>{{ $number::format($counts[$key]) }}</strong> <span>{{ $share($counts[$key]) }}</span> del total</p>
        </div>
    @endforeach
    <a class="pr-panel pr-metric" href="#pr-regions">
        <div><i class="fas fa-map-marked-alt" aria-hidden="true"></i> Regionales</div>
        <p><strong>{{ $number::format(count($regions) - (int) isset($regions['Sin identificar'])) }}</strong> Con guías pendientes</p>
    </a>
    <a class="pr-panel pr-metric" href="#pr-people">
        <div><i class="fas fa-users" aria-hidden="true"></i> Carteros</div>
        <p><strong>{{ $number::format(count($people)) }}</strong> Con asignación activa</p>
    </a>
</div>

<div class="pr-charts">
    @php($timeline = $dashboard['timeline'])
    <section class="pr-panel pr-trend">
        <h3>Pendientes por fecha de {{ $dateBasis }}</h3>
        <p>Guías que siguen pendientes hoy, agrupadas por {{ $timeline['unit'] }}.</p>
        @if ($timeline['points'])
            <div class="pr-series"><span>Total pendiente</span><span>De ellas, con cartero</span></div>
            <div class="pr-plot" data-points="{{ json_encode($timeline['points']) }}" hidden></div>
            <details class="pr-values" open>
                <summary>Ver cifras por {{ $timeline['unit'] }}</summary>
                <div class="pr-values-row"><span>Período</span><span>Pendientes</span><span>Con cartero</span></div>
                @foreach ($timeline['points'] as $point)
                    <div class="pr-values-row"><span>{{ $point['range'] }}</span><strong>{{ $number::format($point['total']) }}</strong><strong>{{ $number::format($point['assigned']) }}</strong></div>
                @endforeach
            </details>
        @endif
        @if ($timeline['undated'])
            <p>{{ $number::format($timeline['undated']) }} {{ $timeline['undated'] === 1 ? 'guía sin fecha queda fuera del gráfico.' : 'guías sin fecha quedan fuera del gráfico.' }}</p>
        @endif
    </section>
    <section class="pr-panel pr-status">
        <h3>Distribución por estado</h3>
        <p>Porcentaje del total de guías pendientes.</p>
        <div class="pr-distribution">
            <div class="pr-ring" style="background: conic-gradient({{ implode(', ', $stops) }})" aria-hidden="true">
                <div><strong>{{ $number::format($total) }}</strong>{{ $total === 1 ? 'guía' : 'guías' }}</div>
            </div>
            <ul class="pr-legend">
                @foreach ($states as $label => $count)
                    <li style="--tone: {{ $colors[$label] ?? '#586c83' }}">
                        <span>{{ $label }}</span><strong>{{ $number::format($count) }}</strong><span>{{ $share($count) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
        @if (isset($states['En tránsito']))
            <div class="pr-transit"><i class="fas fa-truck" aria-hidden="true"></i> Las guías en tránsito cuentan para la regional de destino.</div>
        @endif
    </section>
</div>

<div class="pr-charts pr-ranks">
    <section id="pr-regions" class="pr-panel">
        <h3>Guías por responsable regional</h3>
        <p>Selecciona un departamento para ver su participación. Cada regional incluye las guías de sus carteros.</p>
        <div class="pr-map-grid">
            @include('reportes.partials.pendientes-mapa')
            <ol class="pr-bars">
                @foreach ($regions as $name => $count)
                    <li data-region="{{ $name }}">
                        <span>{{ $name }}</span>
                        <div class="pr-track" aria-hidden="true"><span style="width: {{ 100 * $count / $highest }}%"></span></div>
                        <strong>{{ $number::format($count) }}</strong>
                    </li>
                @endforeach
            </ol>
        </div>
        <div class="pr-map-result" role="status"></div>
    </section>
    <section class="pr-panel" id="pr-people">
        <h3>Guías por persona</h3>
        @if ($people)
            <p>Solo se cuentan las guías con cartero asignado. Ya están incluidas en el total por regional.</p>
            @if (count($people) > 5)
                <input type="search" class="form-control" placeholder="Buscar por nombre o regional" aria-label="Buscar cartero por nombre o regional" hidden>
            @endif
            <ol class="pr-bars">
                @foreach ($people as $person)
                    <li>
                        <span>{{ $person['name'] }} <small>{{ $person['regions'] }}</small></span>
                        <div class="pr-track" aria-hidden="true"><span style="width: {{ 100 * $person['count'] / $mostAssigned }}%"></span></div>
                        <strong>{{ $number::format($person['count']) }}</strong>
                    </li>
                @endforeach
            </ol>
            @if (count($people) > 5)
                <p id="pr-no-match" role="status" hidden>No hay coincidencias. Prueba con otro nombre o regional.</p>
                <button class="pr-more" type="button" aria-expanded="false" hidden>Ver los {{ count($people) }} carteros</button>
            @endif
        @else
            <p>Ninguna guía de esta consulta tiene cartero asignado.</p>
        @endif

    </section>
</div>
<div class="pr-charts pr-lower">
    <section id="pr-services" class="pr-panel">
        <h3>Pendientes por servicio</h3>
        <p>Selecciona un servicio para ir a sus guías.</p>
        <ol class="pr-bars">
            @foreach ($sections as $serviceKey => $section)
                @php($amount = $section['rows']->total())
                <li>
                    <a href="#{{ $serviceKey }}">{{ $section['label'] }}</a>
                    <div class="pr-track" aria-hidden="true"><span style="width: {{ 100 * $amount / $total }}%"></span></div>
                    <strong>{{ $number::format($amount) }}</strong>
                    <span class="pr-share">{{ $share($amount) }}</span>
                </li>
            @endforeach
        </ol>
    </section>
    <aside class="pr-panel pr-brief">
        <div>
            <h3>Resumen para compartir</h3>
            <p id="pr-text">{{ $serviceLabel }} · {{ $departmentLabel }} · {{ $period === 'Todas las fechas' ? $period : 'Fecha de '.$dateBasis.' '.lcfirst($period) }}.
                Según la consulta del {{ $asOf }}, {{ $total === 1 ? 'queda 1 guía pendiente' : 'quedan '.$number::format($total).' guías pendientes' }} de entrega.
                @if ($singleLeader)
                    {{ $firstRegion }} concentra la mayor cantidad de pendientes con {{ $number::format($highest) }} {{ $highest === 1 ? 'guía' : 'guías' }} ({{ $share($highest) }} del total).
                @endif
                @if ($counts['regional'])
                    {{ $counts['regional'] === 1 ? 'Una guía está a cargo de una regional.' : $number::format($counts['regional']).' guías están a cargo de las regionales.' }}
                @endif
                @if ($counts['courier'])
                    {{ $counts['courier'] === 1 ? 'Una guía tiene cartero asignado.' : $number::format($counts['courier']).' guías tienen cartero asignado.' }}
                @endif
                @if ($counts['unknown'])
                    Falta identificar al responsable de {{ $counts['unknown'] === 1 ? '1 guía' : $number::format($counts['unknown']).' guías' }}.
                @endif
            </p>
        </div>
        <button type="button" class="pr-action" id="pr-copy" hidden><i class="far fa-copy" aria-hidden="true"></i> <span aria-live="polite">Copiar texto</span></button>
    </aside>
</div>
