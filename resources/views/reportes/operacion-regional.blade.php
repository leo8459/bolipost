@extends('adminlte::page')

@section('title', 'Operación regional')

@section('content_header')
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start">
        <div>
            <h1>Operación regional</h1>
            @if ($report)
                <p class="mb-0 text-muted">{{ $report['departmentLabel'] }} · {{ $report['periodLabel'] }}</p>
            @endif
        </div>
        @if ($report)
            @php($downloadFilters = $canFilter ? array_filter(['desde' => $report['from'], 'hasta' => $report['to'], 'departamento' => $report['department']]) : [])
            @canany(['feature.reportes.operacion-regional.export-pdf', 'feature.reportes.operacion-regional.export-excel'])
                <div class="d-flex flex-wrap mt-2 mt-md-0" role="group" aria-label="Descargas del reporte">
                    @can('feature.reportes.operacion-regional.export-pdf')
                        <a href="{{ route('reportes.operacion-regional.pdf', $downloadFilters) }}" class="btn btn-outline-danger mr-2 mb-2"><i class="fas fa-file-pdf mr-1" aria-hidden="true"></i> Descargar PDF</a>
                    @endcan
                    @can('feature.reportes.operacion-regional.export-excel')
                        <a href="{{ route('reportes.operacion-regional.excel', $downloadFilters) }}" class="btn btn-outline-success mb-2"><i class="fas fa-file-excel mr-1" aria-hidden="true"></i> Descargar Excel</a>
                    @endcan
                </div>
            @endcanany
        @endif
    </div>
@stop

@section('content')
    @if (!$report)
        <div class="alert alert-warning" role="alert">Tu cuenta necesita un departamento asignado para consultar este reporte.</div>
    @else
        @if ($canFilter)
            <div class="card mb-3">
                <div class="card-body py-3">
                    <form id="operacion-regional-filtros" method="GET" action="{{ route('reportes.operacion-regional') }}" class="form-row align-items-end">
                        @if ($departments)
                            <div class="col-12 col-md-4 mb-2 mb-md-0">
                                <label for="departamento">Departamento</label>
                                <select name="departamento" id="departamento" class="form-control @error('departamento') is-invalid @enderror">
                                    <option value="">Todos los departamentos</option>
                                    @foreach ($departments as $code => $label)
                                        <option value="{{ $code }}" @selected(old('departamento', $report['department']) === $code)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('departamento') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        @endif
                        <div class="col-6 col-md-3 mb-2 mb-md-0">
                            <label for="desde">Desde</label>
                            <input type="date" name="desde" id="desde" class="form-control @error('desde') is-invalid @enderror" value="{{ old('desde', $report['from']) }}" required>
                            @error('desde') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-6 col-md-3 mb-2 mb-md-0">
                            <label for="hasta">Hasta</label>
                            <input type="date" name="hasta" id="hasta" class="form-control @error('hasta') is-invalid @enderror" value="{{ old('hasta', $report['to']) }}" required>
                            @error('hasta') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-12 col-md-auto">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-search mr-1" aria-hidden="true"></i> Aplicar</button>
                        </div>
                    </form>
                </div>
            </div>
            @include('partials.cartero-loading-dialog', [
                'id' => 'operacion-regional-aplicando',
                'title' => 'Aplicando cambios…',
                'message' => 'Actualizando el reporte con los filtros seleccionados.',
            ])
        @endif

        @php($number = \App\Support\BolivianNumber::class)
        <div class="row">
            @foreach ([
                ['Carga de salida', $report['totals']['dispatched'], $number::format($report['totals']['dispatch_weight'], 3).' kg', 'fa-arrow-up', 'primary'],
                ['Carga de entrada', $report['totals']['received'], $number::format($report['totals']['receipt_weight'], 3).' kg', 'fa-arrow-down', 'info'],
                ['Guías entregadas por carteros', $report['totals']['courier_deliveries'], null, 'fa-clipboard-check', 'success'],
                ['Guías de contrato movidas', $report['services']['contratos']['moved'], null, 'fa-file-contract', 'secondary'],
            ] as [$label, $count, $weight, $icon, $color])
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="info-box">
                        <span class="info-box-icon bg-{{ $color }}"><i class="fas {{ $icon }}" aria-hidden="true"></i></span>
                        <div class="info-box-content">
                            <span class="font-weight-bold text-wrap">{{ $label }}</span>
                            <span class="info-box-number">{{ $number::format($count) }}{{ $weight ? ' guías · '.$weight : '' }}</span>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        @include('reportes.partials.operacion-regional-tables', $report)
    @endif
@stop

@if ($report && $canFilter)
    @push('css')
        <link rel="stylesheet" href="{{ asset('css/eventos-contrato.css') }}?v={{ filemtime(public_path('css/eventos-contrato.css')) }}">
    @endpush
    @push('js')
        <script>
            (() => {
                const form = document.getElementById('operacion-regional-filtros');
                const dialog = document.getElementById('operacion-regional-aplicando');
                if (!form || typeof dialog?.showModal !== 'function') return;

                form.addEventListener('submit', event => {
                    if (event.defaultPrevented) return;
                    event.preventDefault();
                    if (dialog.open) return;

                    dialog.showModal();
                    // Give the browser time to display the dialog before navigating.
                    window.setTimeout(() => HTMLFormElement.prototype.submit.call(form), 100);
                });

                dialog.addEventListener('cancel', event => event.preventDefault());
                window.addEventListener('pageshow', event => {
                    if (event.persisted && dialog.open) dialog.close();
                });
            })();
        </script>
    @endpush
@endif
