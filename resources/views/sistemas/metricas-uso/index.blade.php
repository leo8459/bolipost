@extends('adminlte::page')

@section('title', 'Métricas de uso del sistema')

@section('content_header')
    <div class="d-flex flex-wrap justify-content-between align-items-center">
        <div>
            <h1 class="mb-1"><i class="fas fa-chart-bar text-primary mr-2" aria-hidden="true"></i>Métricas de uso del sistema</h1>
            <p class="text-muted mb-0">Actividad registrada en Bolipost, resumida para entender qué se usa más.</p>
        </div>
    </div>
@stop

@section('content')
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="card card-outline card-primary">
        <div class="card-body">
            <form method="GET" action="{{ route('sistemas.metricas-uso.index') }}" class="form-row align-items-end">
                <div class="form-group col-md-3 mb-2">
                    <label for="desde">Desde</label>
                    <input type="date" class="form-control" id="desde" name="desde" value="{{ $filters['desde'] }}" min="{{ $defaultPeriod['from'] }}" max="{{ $defaultPeriod['to'] }}" required>
                </div>
                <div class="form-group col-md-3 mb-2">
                    <label for="hasta">Hasta</label>
                    <input type="date" class="form-control" id="hasta" name="hasta" value="{{ $filters['hasta'] }}" min="{{ $defaultPeriod['from'] }}" max="{{ $defaultPeriod['to'] }}" required>
                </div>
                <div class="form-group col-md-2 mb-2">
                    <button class="btn btn-primary btn-block" type="submit"><i class="fas fa-filter mr-1" aria-hidden="true"></i>Aplicar periodo</button>
                </div>
                <div class="form-group col-md-4 mb-2 d-flex flex-wrap justify-content-md-end">
                    <a class="btn btn-outline-danger mr-2 mb-1" href="{{ route('sistemas.metricas-uso.pdf', $filters) }}"><i class="fas fa-file-pdf mr-1" aria-hidden="true"></i>PDF</a>
                    <a class="btn btn-outline-success mr-2 mb-1" href="{{ route('sistemas.metricas-uso.excel', $filters) }}"><i class="fas fa-file-excel mr-1" aria-hidden="true"></i>Excel</a>
                    <a class="btn btn-outline-primary mb-1" href="{{ route('sistemas.metricas-uso.powerpoint', $filters) }}"><i class="fas fa-file-powerpoint mr-1" aria-hidden="true"></i>PowerPoint</a>
                </div>
            </form>
            <div class="small text-muted mt-1">Periodo mostrado: <strong>{{ $report['period']['label'] }}</strong>. El valor inicial abarca todos los registros disponibles.</div>
        </div>
    </div>

    @php
        $fmt = fn ($value) => number_format((int) $value, 0, ',', '.');
        $monthMax = max(1, (int) collect($report['monthly'])->max('entries'));
        $moduleMax = max(1, (int) collect($report['modules'])->max('entries'));
        $departmentMax = max(1, (int) collect($report['departments'])->max('entries'));
        $screenMax = max(1, (int) collect($report['screens'])->take(6)->max('entries'));
        $functionMax = max(1, (int) collect($report['functions'])->take(6)->max('invocations'));
        $userMax = max(1, (int) collect($report['users'])->max('entries'));
    @endphp

    <div class="row">
        <div class="col-lg-4 col-md-6">
            <div class="small-box bg-white border-left-primary">
                <div class="inner"><h3>{{ $fmt($report['totals']['screen_entries']) }}</h3><p>Entradas a pantallas</p><small class="text-muted">Cuentas activas: {{ $fmt($report['totals']['active_accounts']) }}</small></div>
                <div class="icon text-primary"><i class="fas fa-door-open"></i></div>
            </div>
        </div>
        <div class="col-lg-4 col-md-6">
            <div class="small-box bg-white border-left-danger">
                <div class="inner"><h3>{{ $fmt($report['highlights']['module']['entries']) }}</h3><p>Área con más actividad: {{ $report['highlights']['module']['label'] }}</p><small class="text-muted">{{ number_format($report['highlights']['module']['share'], 1, ',', '.') }}% del total</small></div>
                <div class="icon text-danger"><i class="fas fa-boxes"></i></div>
            </div>
        </div>
        <div class="col-lg-4 col-md-6">
            <div class="small-box bg-white border-left-info">
                <div class="inner"><h3 class="text-truncate">{{ $report['highlights']['screen']['label'] }}</h3><p>Pantalla más visitada</p><small class="text-muted">{{ $fmt($report['highlights']['screen']['entries']) }} entradas</small></div>
                <div class="icon text-info"><i class="fas fa-window-maximize"></i></div>
            </div>
        </div>
        <div class="col-lg-4 col-md-6">
            <div class="small-box bg-white border-left-success">
                <div class="inner"><h3 class="text-truncate">{{ $report['highlights']['function']['label'] }}</h3><p>Función más utilizada</p><small class="text-muted">{{ $fmt($report['highlights']['function']['invocations']) }} invocaciones</small></div>
                <div class="icon text-success"><i class="fas fa-search"></i></div>
            </div>
        </div>
        <div class="col-lg-4 col-md-6">
            <div class="small-box bg-white border-left-secondary">
                <div class="inner"><h3>{{ $report['highlights']['department']['label'] }}</h3><p>Departamento con más entradas</p><small class="text-muted">Solo cuentas sin empresa: {{ $fmt($report['highlights']['department']['entries']) }} entradas, {{ $fmt($report['highlights']['department']['active_accounts']) }} cuentas</small></div>
                <div class="icon text-secondary"><i class="fas fa-map-marker-alt"></i></div>
            </div>
        </div>
        <div class="col-lg-4 col-md-6">
            <div class="small-box bg-white border-left-warning">
                <div class="inner"><h3 class="text-truncate">{{ $report['highlights']['user']['name'] }}</h3><p>Cuenta con más entradas a pantallas</p><small class="text-muted">{{ $fmt($report['highlights']['user']['entries']) }} entradas · {{ $report['highlights']['user']['regional'] }}</small></div>
                <div class="icon text-warning"><i class="fas fa-user"></i></div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-xl-6">
            <div class="card card-outline card-primary h-100">
                <div class="card-header"><h2 class="card-title">Actividad por mes</h2><span class="float-right text-muted small">Entradas a pantallas</span></div>
                <div class="card-body">
                    @forelse ($report['monthly'] as $row)
                        <div class="metric-row">
                            <div class="metric-label">{{ $row['label'] }}</div>
                            <div class="metric-track"><div class="metric-bar {{ $loop->first ? 'metric-bar-primary' : '' }}" style="width: {{ min(100, ($row['entries'] / $monthMax) * 100) }}%"></div></div>
                            <div class="metric-value">{{ $fmt($row['entries']) }}</div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No hay entradas a pantallas en este periodo.</p>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card card-outline card-danger h-100">
                <div class="card-header"><h2 class="card-title">Uso por área</h2><span class="float-right text-muted small">Porcentaje de entradas</span></div>
                <div class="card-body">
                    @foreach ($report['modules'] as $row)
                        <div class="metric-row">
                            <div class="metric-label">{{ $row['label'] }}</div>
                            <div class="metric-track"><div class="metric-bar {{ $loop->first ? 'metric-bar-primary' : '' }}" style="width: {{ min(100, ($row['entries'] / $moduleMax) * 100) }}%"></div></div>
                            <div class="metric-value">{{ $fmt($row['entries']) }} <span class="text-muted">({{ number_format($row['share'], 1, ',', '.') }}%)</span></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-xl-6">
            <div class="card card-outline card-secondary h-100">
                <div class="card-header"><h2 class="card-title">Entradas por departamento</h2><span class="float-right text-muted small">Solo usuarios sin empresa asociada</span></div>
                <div class="card-body">
                    @forelse ($report['departments'] as $row)
                        <div class="metric-row">
                            <div class="metric-label">{{ $row['label'] }}</div>
                            <div class="metric-track"><div class="metric-bar {{ $loop->first ? 'metric-bar-primary' : '' }}" style="width: {{ min(100, ($row['entries'] / $departmentMax) * 100) }}%"></div></div>
                            <div class="metric-value">{{ $fmt($row['entries']) }} <span class="text-muted">· {{ $fmt($row['active_accounts']) }} cuentas</span></div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No hay cuentas sin empresa con entradas en este periodo.</p>
                    @endforelse
                </div>
                <div class="card-footer small text-muted">{{ $fmt($report['department_scope']['unassigned_entries']) }} entradas de {{ $fmt($report['department_scope']['unassigned_accounts']) }} cuentas sin Regional reconocida no se asignan a un departamento.</div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card card-outline card-info h-100">
                <div class="card-header"><h2 class="card-title">Pantallas más visitadas</h2></div>
                <div class="card-body">
                    @forelse (collect($report['screens'])->take(6) as $row)
                        <div class="metric-row">
                            <div class="metric-label">{{ $row['label'] }}</div>
                            <div class="metric-track"><div class="metric-bar {{ $loop->first ? 'metric-bar-primary' : '' }}" style="width: {{ min(100, ($row['entries'] / $screenMax) * 100) }}%"></div></div>
                            <div class="metric-value">{{ $fmt($row['entries']) }}</div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No hay pantallas registradas en este periodo.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-xl-6">
            <div class="card card-outline card-success h-100">
                <div class="card-header"><h2 class="card-title">Funciones más utilizadas</h2><span class="float-right text-muted small">Invocaciones de búsqueda</span></div>
                <div class="card-body">
                    @forelse (collect($report['functions'])->take(6) as $row)
                        <div class="metric-row">
                            <div class="metric-label">{{ $row['label'] }}</div>
                            <div class="metric-track"><div class="metric-bar {{ $loop->first ? 'metric-bar-primary' : '' }}" style="width: {{ min(100, ($row['invocations'] / $functionMax) * 100) }}%"></div></div>
                            <div class="metric-value">{{ $fmt($row['invocations']) }}</div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No hay invocaciones de búsqueda registradas en este periodo.</p>
                    @endforelse
                </div>
                <div class="card-footer small text-muted">La auditoría no diferencia entre presionar un botón y usar Enter.</div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card card-outline card-warning h-100">
                <div class="card-header"><h2 class="card-title">Cuentas con más entradas</h2><span class="float-right text-muted small">Todas las cuentas</span></div>
                <div class="card-body">
                    @forelse ($report['users'] as $row)
                        <div class="metric-row">
                            <div class="metric-label">{{ $row['rank'] }}. {{ $row['name'] }} <span class="text-muted">· {{ $row['regional'] }}</span></div>
                            <div class="metric-track"><div class="metric-bar {{ $loop->first ? 'metric-bar-primary' : '' }}" style="width: {{ min(100, ($row['entries'] / $userMax) * 100) }}%"></div></div>
                            <div class="metric-value">{{ $fmt($row['entries']) }}</div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No hay cuentas con entradas en este periodo.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <div class="alert alert-light border small text-muted mb-4">
        <strong>Cómo leerlo:</strong> una entrada corresponde a una pantalla abierta y registrada. Una cuenta puede generar muchas entradas; por eso estos valores no representan personas únicas ni clics exactos. El ranking de departamentos incluye solo usuarios sin empresa asociada.
    </div>
@stop

@section('css')
    <style>
        .border-left-primary { border-left: 4px solid #1e40af !important; }
        .border-left-danger { border-left: 4px solid #dc2626 !important; }
        .border-left-info { border-left: 4px solid #0891b2 !important; }
        .border-left-success { border-left: 4px solid #15803d !important; }
        .border-left-secondary { border-left: 4px solid #475569 !important; }
        .border-left-warning { border-left: 4px solid #d97706 !important; }
        .small-box.bg-white { color: #173655; box-shadow: 0 1px 5px rgba(20, 40, 60, .12); }
        .small-box.bg-white .inner { min-height: 112px; padding-right: 58px; }
        .small-box.bg-white h3 { font-size: 1.55rem; white-space: normal; overflow-wrap: anywhere; }
        .small-box.bg-white .icon { top: 15px; right: 15px; font-size: 40px; opacity: .35; }
        .metric-row { display: grid; grid-template-columns: minmax(150px, 1.15fr) minmax(90px, 2fr) minmax(120px, .9fr); gap: 12px; align-items: center; margin-bottom: 12px; }
        .metric-label { font-size: .9rem; line-height: 1.25; }
        .metric-track { height: 12px; border-radius: 8px; background: #e9eef4; overflow: hidden; }
        .metric-bar { height: 100%; border-radius: inherit; background: #24549a; }
        .metric-bar-primary { background: #dc2626; }
        .metric-value { text-align: right; font-size: .83rem; font-weight: 600; white-space: nowrap; }
        @media (max-width: 767px) {
            .metric-row { grid-template-columns: minmax(115px, 1fr) minmax(55px, .7fr); gap: 6px 9px; }
            .metric-track { grid-column: 1 / 2; grid-row: 2; }
            .metric-value { grid-column: 2; grid-row: 1 / span 2; }
        }
    </style>
@stop
