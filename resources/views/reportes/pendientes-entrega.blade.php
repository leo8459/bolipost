@extends('adminlte::page')

@section('title', 'Pendientes de entrega')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/pendientes-entrega.css') }}?v={{ filemtime(public_path('css/pendientes-entrega.css')) }}">
@endpush

@php
    $number = \App\Support\BolivianNumber::class;
    $canFilter = auth()->user()->can('feature.reportes.pendientes-entrega.search');
    $canExcel = auth()->user()->can('feature.reportes.pendientes-entrega.export-excel');
    $canPdf = auth()->user()->can('feature.reportes.pendientes-entrega.export-pdf');
    $canDownload = $canExcel || $canPdf;
    $serviceLabel = $services[$filters['servicio'] ?? ''] ?? 'Todos los servicios';
    $step = 0;
    $colors = ['En almacén' => '#175ba9', 'En tránsito' => '#efaa13', 'Recibido' => '#009e90',
        'Cartero' => '#7964c4', 'Asignado' => '#cc527a', 'Provincia' => '#2386b5'];
    $asOf = now('America/La_Paz')->format('d/m/Y \a \l\a\s H:i');
@endphp

@section('content_header')
    <div id="preparar-reporte">
        <div class="pr-brand">
            <svg viewBox="0 0 40 40" aria-hidden="true">
                <path fill="#fff" d="M5 25h6v11H5zm12-6h6v17h-6zm12-7h6v24h-6z"/>
                <path d="M4 18 16 9l7 2 12-8m-7 0h7v7" fill="none" stroke="#ffcd08" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>
        <div class="pr-heading">
            <h1>Pendientes de entrega</h1>
            <div><span><i class="fas fa-globe-americas" aria-hidden="true"></i> {{ $departmentLabel }}</span>
                <span>{{ $period }}</span><span>Consulta del {{ $asOf }}</span>
            </div>
        </div>
        <nav class="pr-tools" aria-label="Herramientas del reporte">
            <a href="#pr-help" class="pr-action" id="pr-help-link"><i class="fas fa-question-circle" aria-hidden="true"></i> Ayuda</a>
            @if ($total)
                <button type="button" class="pr-action" id="pr-present" aria-haspopup="dialog" hidden><i class="fas fa-expand" aria-hidden="true"></i> Presentar resumen</button>
            @endif
            @if ($total && $canDownload)
                <a href="#pr-download" class="pr-action pr-export"><i class="fas fa-download" aria-hidden="true"></i> Exportar</a>
            @endif
        </nav>
        @include('partials.facturacion-shortcut-launcher')
    </div>
@stop

@section('content')
    <div class="pending-report">
        @if ($total)
            <nav class="pr-nav" aria-label="Secciones del reporte">
                <a href="#pr-overview" aria-current="location"><i class="fas fa-th-large" aria-hidden="true"></i> Resumen</a>
                <a href="#pr-regions"><i class="fas fa-map-marked-alt" aria-hidden="true"></i> Regionales</a>
                <a href="#pr-people"><i class="fas fa-users" aria-hidden="true"></i> Personas</a>
                <a href="#pr-services"><i class="fas fa-boxes" aria-hidden="true"></i> Servicios</a>
                <a href="#pr-detail"><i class="fas fa-list-ul" aria-hidden="true"></i> Detalle de guías</a>
            </nav>
        @endif
        @if ($canFilter)
            <form id="pr-filters" class="pr-panel" method="GET" action="{{ route('reportes.pendientes-entrega') }}"
                  aria-labelledby="pr-select" data-applied="{{ json_encode($filters) }}">
                <h2 id="pr-select"><span class="pr-step">{{ ++$step }}</span> Elige qué consultar</h2>
                <div class="pr-fields">
                    <div class="{{ $departments ? '' : 'pr-wide' }}">
                        <label for="servicio"><i class="fas fa-box" aria-hidden="true"></i> Servicio</label>
                        <select id="servicio" name="servicio" class="form-control">
                            <option value="">Todos los servicios</option>
                            @foreach ($services as $key => $name)
                                <option value="{{ $key }}" @selected(old('servicio', $filters['servicio'] ?? '') === $key)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($departments)
                        <div>
                            <label for="departamento"><i class="fas fa-map-marker-alt" aria-hidden="true"></i> Regional responsable</label>
                            <select id="departamento" name="departamento" class="form-control">
                                <option value="">Todas las regionales</option>
                                @foreach ($departments as $key => $name)
                                    <option value="{{ $key }}" @selected(old('departamento', $filters['departamento'] ?? '') === $key)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    @foreach (['desde' => 'Desde', 'hasta' => 'Hasta'] as $key => $label)
                        <div>
                            <label for="{{ $key }}"><i class="far fa-calendar-alt" aria-hidden="true"></i> {{ $label }}</label>
                            <input id="{{ $key }}" name="{{ $key }}" type="date" class="form-control @error($key) is-invalid @enderror"
                                   value="{{ old($key, $filters[$key] ?? '') }}" aria-describedby="pr-date-help">
                        </div>
                    @endforeach

                    <button type="submit" class="pr-submit"><i class="fas fa-filter" aria-hidden="true"></i> Ver resultados</button>
                    <a class="pr-action pr-reset" href="{{ route('reportes.pendientes-entrega') }}" aria-label="Limpiar filtros" title="Limpiar filtros"><i class="fas fa-undo-alt" aria-hidden="true"></i></a>
                </div>
                @foreach ($errors->all() as $error)
                    <div class="text-danger" role="alert">{{ $error }}</div>
                @endforeach
                <div role="status">
                    <p id="pr-changed" hidden>Sigues viendo {{ $serviceLabel }} · {{ $departmentLabel }} · {{ $period }}. Pulsa <strong>Ver resultados</strong> para aplicar los cambios.</p>
                </div>
            </form>
        @endif

        <section class="pr-review" aria-labelledby="pr-results">
            <div class="pr-line pr-context">
                <h2 id="pr-results"><span class="pr-step">{{ ++$step }}</span> Revisa los resultados</h2>
                @if ($canFilter)
                    <span class="pr-hint" id="pr-date-help">Deja ambas fechas en blanco para consultar todo el historial.</span>
                @endif
                @if ($total)
                    <a href="#pr-detail"><i class="fas fa-list-ul" aria-hidden="true"></i> Ver {{ $number::format($total) }} {{ $total === 1 ? 'guía' : 'guías' }} <i class="fas fa-chevron-right" aria-hidden="true"></i></a>
                @endif
            </div>
            <div id="pr-overview">
                <div class="pr-scope">
                    <strong>{{ $serviceLabel }}</strong><span>{{ $departmentLabel }}</span>
                    <span>{{ $period }}</span><span>Consulta del {{ $asOf }}</span>
                </div>
                @if ($total)
                    @include('reportes.partials.pendientes-resumen')
                @else
                    <div class="pr-panel pr-empty">
                        <i class="fas fa-box-open" aria-hidden="true"></i>
                        <h3>No hay guías pendientes para estos filtros.</h3>
                        @if ($canFilter)<p>Prueba otro servicio o amplía el período de consulta.</p>@endif
                    </div>
                @endif
            </div>
        </section>
        @if ($total)
            <dialog id="pr-presentation" aria-labelledby="pr-present-title">
                <div class="pr-line">
                    <h2 id="pr-present-title">Pendientes de entrega</h2>
                    <form method="dialog">
                        <button class="pr-action" autofocus><i class="fas fa-compress" aria-hidden="true"></i> Salir de la presentación</button>
                    </form>
                </div>
            </dialog>
        @endif

        @if ($canDownload)
            <section id="pr-download" class="pr-panel" aria-labelledby="pr-download-title">
                <div>
                    <h2 id="pr-download-title"><span class="pr-step">{{ ++$step }}</span> Descarga el reporte</h2>
                    @if ($total)
                        <p>El archivo incluye {{ $total === 1 ? 'la guía encontrada' : 'las '.$number::format($total).' guías de todas las páginas' }}.</p>
                    @else
                        <p>La descarga estará disponible cuando haya guías pendientes.</p>
                    @endif
                </div>
                @if ($total)
                    <div id="pr-formats">
                        @if ($canExcel)
                            <a class="pr-format pr-excel" href="{{ route('reportes.pendientes-entrega.excel', $filters) }}">
                                <i class="fas fa-file-excel" aria-hidden="true"></i>
                                <span><strong>Descargar Excel</strong><small>Resumen por regional y persona, y detalle por servicio.</small></span>
                                <i class="fas fa-download" aria-hidden="true"></i>
                            </a>
                        @endif
                        @if ($canPdf)
                            <a class="pr-format pr-pdf" href="{{ route('reportes.pendientes-entrega.pdf', $filters) }}">
                                <i class="fas fa-file-pdf" aria-hidden="true"></i>
                                <span><strong>Descargar PDF</strong><small>Listado de guías para imprimir o compartir.</small></span>
                                <i class="fas fa-download" aria-hidden="true"></i>
                            </a>
                        @endif
                    </div>
                    <a id="pr-apply" hidden href="#pr-filters">Vuelve a los filtros y pulsa «Ver resultados» antes de descargar.</a>
                @endif
            </section>
        @endif

        <div class="pr-detail-nav" id="pr-detail">
            @if ($total)
                <nav class="pr-jumps" aria-label="Ver las guías por servicio">
                    <strong>Ver guías</strong>
                    @foreach ($sections as $key => $section)
                        @if ($section['rows']->total())
                            <a href="#{{ $key }}">{{ $section['label'] }} <span>{{ $number::format($section['rows']->total()) }}</span> <i class="fas fa-arrow-down" aria-hidden="true"></i></a>
                        @endif
                    @endforeach
                </nav>
            @endif
            <details id="pr-help" class="pr-help">
                <summary><i class="far fa-question-circle" aria-hidden="true"></i> ¿Cómo se lee el reporte?</summary>
                <p><strong>Fechas.</strong> En Contratos se usa el día del recojo. En EMS y Delivery Express se usa el primer ingreso a almacén o, si falta, el registro del envío. El reporte muestra el estado al consultar. El último evento puede ser posterior al período elegido.</p>
                <p><strong>¿Qué guías quedan fuera?</strong> Las que tienen foto de entrega o devolución, o una entrega exitosa en su historial. En Contratos también se excluyen las guías sin empresa. Un intento fallido sin foto sigue pendiente si cumple los demás requisitos.</p>
                <p><strong>Responsable actual.</strong> La regional de origen responde por las guías en almacén. En tránsito responde la regional de destino. Para las recibidas se usa la oficina de recepción o, si falta ese dato, la de destino. Si hay un cartero con asignación activa, se muestra su nombre.</p>
                <p><strong>Historial.</strong> «Último cartero» indica la última asignación conocida. «Registrado por» identifica a quien registró el último evento. Ambos pueden ser distintos del responsable actual. Un guion indica que falta el dato.</p>
            </details>
        </div>

        @foreach ($total ? $sections : [] as $key => $section)
            @php($rows = $section['rows'])
            <section id="{{ $key }}" class="pr-panel pr-list" aria-labelledby="{{ $key }}-heading">
                <div class="pr-list-head">
                    <h2 id="{{ $key }}-heading"><i class="fas fa-list-ul" aria-hidden="true"></i> {{ $section['label'] }}</h2>
                    <span>
                        @if ($rows->count())
                            Guías {{ $number::format($rows->firstItem()) }} a {{ $number::format($rows->lastItem()) }} de {{ $number::format($rows->total()) }}
                        @else
                            Sin pendientes
                        @endif
                    </span>
                    <a href="#preparar-reporte"><i class="fas fa-arrow-up mr-1" aria-hidden="true"></i> Volver a los pasos</a>
                </div>
                @if ($rows->count())
                    <div class="table-responsive" tabindex="0" role="region" aria-label="Detalle de {{ $section['label'] }}">
                        <table class="table table-hover mb-0" aria-labelledby="{{ $key }}-heading">
                            <thead>
                                <tr>
                                    <th scope="col">{{ $key === 'contratos' ? 'Guía y empresa' : 'Guía' }}</th>
                                    <th scope="col">{{ $section['dateLabel'] }} y ruta</th>
                                    <th scope="col">Estado actual</th>
                                    <th scope="col">Responsable actual</th>
                                    <th scope="col">Último cartero</th>
                                    <th scope="col">Último evento</th>
                                    <th scope="col">Registrado por</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    <tr>
                                        <td><div><strong>{{ $row['code'] }}</strong><small>{{ $row['company'] }}</small></div></td>
                                        <td><div>
                                            {{ $row['pickup'] ? \Carbon\Carbon::parse($row['pickup'])->format('d/m/Y') : 'Sin fecha' }}
                                            <small>{{ $row['origin'] }} → {{ $row['destination'] }}</small></div></td>
                                        @php($state = \App\Services\PendingDeliveryDashboard::stateLabel($row['state']))
                                        <td><div><span class="pr-state" style="--tone: {{ $colors[$state] ?? '#586c83' }}">{{ $state }}</span></div></td>
                                        <td><div>
                                            <strong>{{ $row['holderKey'] === 'regional' ? 'Regional · '.$row['region'] : $row['holder'] }}</strong>
                                            <small>{{ $row['holderKey'] === 'regional' ? '' : $row['region'].' · ' }}{{ $row['reason'] }}</small></div></td>
                                        <td><div>{{ $row['courier'] }}</div></td>
                                        <td><div>
                                            {{ $row['event'] }}
                                            @if ($row['eventDate'])
                                                <small>{{ \Carbon\Carbon::parse($row['eventDate'])->format('d/m/Y H:i:s') }}</small>
                                            @endif</div></td>
                                        <td><div>{{ $row['actor'] }}<small>{{ $row['actorRegion'] }}</small></div></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="px-3 pb-3 mb-0">No hay guías pendientes para estos filtros.</p>
                @endif
                @if ($rows->hasPages())
                    <div class="pr-list-footer">
                        <span>Página {{ $rows->currentPage() }} de {{ $rows->lastPage() }}</span>
                        {{ $rows->onEachSide(1)->links('pagination::bootstrap-4') }}
                        <a href="#preparar-reporte"><i class="fas fa-arrow-up mr-1" aria-hidden="true"></i> Volver a los pasos</a>
                    </div>
                @endif
            </section>
        @endforeach
    </div>
@stop

@push('js')
    <script src="{{ asset('js/pendientes-entrega.js') }}?v={{ filemtime(public_path('js/pendientes-entrega.js')) }}"></script>
@endpush
