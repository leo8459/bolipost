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
@endphp

@section('content_header')
    <div id="preparar-reporte">
        <h1>Pendientes de entrega</h1>
        @include('partials.facturacion-shortcut-launcher')
    </div>
@stop

@section('content')
    <div class="pending-report">
        <div class="card pr-steps" aria-label="Pasos para obtener el reporte">
            @if ($canFilter)
                <form id="pr-filters" class="pr-step pr-filters" method="GET" action="{{ route('reportes.pendientes-entrega') }}"
                      aria-labelledby="pr-select" data-applied="{{ json_encode($filters) }}">
                    <h2 id="pr-select"><span>{{ ++$step }}</span> Elige qué consultar</h2>
                    <div class="pr-fields">
                        <div class="{{ $departments ? '' : 'pr-wide' }}">
                            <label for="servicio">Servicio</label>
                            <select id="servicio" name="servicio" class="form-control">
                                <option value="">Todos los servicios</option>
                                @foreach ($services as $key => $name)
                                    <option value="{{ $key }}" @selected(old('servicio', $filters['servicio'] ?? '') === $key)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if ($departments)
                            <div>
                                <label for="departamento">Regional responsable</label>
                                <select id="departamento" name="departamento" class="form-control">
                                    <option value="">Todos los departamentos</option>
                                    @foreach ($departments as $key => $name)
                                        <option value="{{ $key }}" @selected(old('departamento', $filters['departamento'] ?? '') === $key)>{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        @foreach (['desde' => 'Desde', 'hasta' => 'Hasta'] as $key => $label)
                            <div>
                                <label for="{{ $key }}">{{ $label }}</label>
                                <input id="{{ $key }}" name="{{ $key }}" type="date" class="form-control @error($key) is-invalid @enderror"
                                       value="{{ old($key, $filters[$key] ?? '') }}" aria-describedby="pr-date-help">
                            </div>
                        @endforeach
                    </div>
                    <p id="pr-date-help">Deja ambas fechas en blanco para consultar todo el historial.</p>
                    @foreach ($errors->all() as $error)
                        <div class="text-danger" role="alert">{{ $error }}</div>
                    @endforeach
                    <div class="pr-actions">
                        <button class="btn btn-secondary" type="submit"><i class="fas fa-search mr-1" aria-hidden="true"></i> Ver resultados</button>
                        <a href="{{ route('reportes.pendientes-entrega') }}">Limpiar filtros</a>
                    </div>
                </form>
            @endif

            <section class="pr-step pr-review" aria-labelledby="pr-results">
                <h2 id="pr-results"><span>{{ ++$step }}</span> Revisa los resultados</h2>
                <p class="pr-count"><strong>{{ $number::format($total) }}</strong> {{ $total === 1 ? 'guía pendiente' : 'guías pendientes' }}</p>
                <ul class="pr-scope">
                    <li><i class="fas fa-box-open" aria-hidden="true"></i>{{ $serviceLabel }}</li>
                    <li><i class="fas fa-map-marker-alt" aria-hidden="true"></i>{{ $departmentLabel }}</li>
                    <li><i class="far fa-calendar-alt" aria-hidden="true"></i>{{ $period }}</li>
                </ul>
                @if ($total > 0)
                    <nav class="pr-jumps" aria-label="Ver las guías por servicio">
                        @foreach ($sections as $key => $section)
                            @if ($section['rows']->total())
                                <a href="#{{ $key }}">
                                    @if (count($sections) === 1)
                                        Ver las guías
                                    @else
                                        {{ $section['label'] }} ({{ $number::format($section['rows']->total()) }})
                                    @endif
                                    <i class="fas fa-arrow-down" aria-hidden="true"></i>
                                </a>
                            @endif
                        @endforeach
                    </nav>
                @else
                    <p>No hay guías pendientes para estos filtros. @if ($canFilter) Prueba otro servicio o amplía el rango de fechas. @endif</p>
                @endif
            </section>

            @if ($canDownload)
                <section id="pr-download" class="pr-step" aria-labelledby="pr-download-title">
                    <h2 id="pr-download-title"><span>{{ ++$step }}</span> Descarga el reporte</h2>
                    <div id="pr-formats">
                        @if ($total > 0)
                            <p>El archivo incluye {{ $total === 1 ? 'la guía encontrada' : 'las '.$number::format($total).' guías de todas las páginas' }}.</p>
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
                                    <span><strong>Descargar PDF</strong><small>Listado de guías listo para imprimir o compartir.</small></span>
                                    <i class="fas fa-download" aria-hidden="true"></i>
                                </a>
                            @endif
                        @else
                            <p>La descarga estará disponible cuando haya guías pendientes.</p>
                        @endif
                    </div>
                    @if ($canFilter)
                        <div role="status">
                            <p id="pr-changed" hidden>Cambiaste los filtros. Pulsa <strong>Ver resultados</strong> antes de descargar el reporte.
                                <a href="#pr-filters" class="d-block mt-2">Volver a los filtros</a>
                            </p>
                        </div>
                    @endif
                </section>
            @endif
        </div>

        <details class="pr-help">
            <summary><i class="far fa-question-circle" aria-hidden="true"></i> ¿Qué fechas se usan y cómo se determina el responsable?</summary>
            <p><strong>Fechas.</strong> Contratos usa el día del recojo. EMS y Delivery Express usan el primer ingreso a almacén o, si falta, el registro del envío. El último evento puede ser posterior al período elegido.</p>
            <p><strong>Responsable actual.</strong> Si hay cartero asignado, se muestra su nombre. Sin cartero, la oficina de origen responde por las guías en almacén y la de recepción por las recibidas. En tránsito se muestra quién registró la última salida.</p>
            <p><strong>Historial.</strong> El estado actual determina si la guía está pendiente. El último cartero y quien registró el último evento pueden ser personas distintas del responsable actual.</p>
        </details>

        @foreach ($total ? $sections : [] as $key => $section)
            @php($rows = $section['rows'])
            <section id="{{ $key }}" class="card pr-list" aria-labelledby="{{ $key }}-heading">
                <div class="pr-list-head">
                    <h2 id="{{ $key }}-heading">{{ $section['label'] }}</h2>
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
                    <div class="table-responsive">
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
                                        <td><strong>{{ $row['code'] }}</strong><small>{{ $row['company'] }}</small></td>
                                        <td>
                                            {{ $row['pickup'] ? \Carbon\Carbon::parse($row['pickup'])->format('d/m/Y') : 'Sin fecha' }}
                                            <small>{{ $row['origin'] }} → {{ $row['destination'] }}</small>
                                        </td>
                                        <td><span class="pr-state" data-state="{{ $row['state'] }}">{{ $row['state'] }}</span></td>
                                        <td>
                                            <strong>{{ $row['holderKey'] === 'regional' ? 'Regional · '.$row['region'] : $row['holder'] }}</strong>
                                            <small>{{ $row['holderKey'] === 'regional' ? '' : $row['region'].' · ' }}{{ $row['reason'] }}</small>
                                        </td>
                                        <td>{{ $row['courier'] }}</td>
                                        <td>
                                            {{ $row['event'] }}
                                            @if ($row['eventDate'])
                                                <small>{{ \Carbon\Carbon::parse($row['eventDate'])->format('d/m/Y H:i:s') }}</small>
                                            @endif
                                        </td>
                                        <td>{{ $row['actor'] }}<small>{{ $row['actorRegion'] }}</small></td>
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
    @if ($canFilter)
        <script src="{{ asset('js/pendientes-entrega.js') }}?v={{ filemtime(public_path('js/pendientes-entrega.js')) }}"></script>
    @endif
@endpush
