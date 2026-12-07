@extends('adminlte::page')

@section('title', 'Bitácoras pendientes')

@section('content')
    <div class="national-report py-3">
        @foreach (['status' => 'success', 'warning' => 'warning', 'error' => 'danger'] as $key => $type)
            @if (session('pending_bitacora_'.$key))
                <div class="alert alert-{{ $type }}" role="status">{{ session('pending_bitacora_'.$key) }}</div>
            @endif
        @endforeach
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        <header class="pb-hero mb-3">
            <div class="pb-brand">
                <img src="{{ asset('images/correos-de-bolivia-logo.png') }}" alt="Correos de Bolivia" width="148">
            </div>
            <div class="pb-hero-copy">
                <h1>Bitácoras pendientes</h1>
                <p>Seguimiento nacional de despachos CN-33</p>
            </div>
            <div class="pb-national">
                <span>Total nacional</span>
                <strong>{{ \App\Support\BolivianNumber::format($report['total']) }}</strong>
                <span>CN-33 pendientes</span>
            </div>
        </header>

        <div class="pb-cutoff mb-3">
            <span><i class="far fa-clock mr-1" aria-hidden="true"></i> Despachos desde el {{ $report['startDate']->format('d/m/Y') }} con al menos {{ $report['graceHours'] }} horas sin bitácora</span>
            <span>Actualizado el {{ $report['generatedAt']->format('d/m/Y') }} a las {{ $report['generatedAt']->format('H:i') }}</span>
        </div>

        <div class="row">
            <div class="col-xl-6">
                <section class="card pb-panel" aria-labelledby="titulo-informe-nacional">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                        <div>
                            <h2 id="titulo-informe-nacional"><i class="far fa-envelope mr-1" aria-hidden="true"></i> Enviar informe nacional</h2>
                            <p>El correo incluye la imagen actualizada con los nueve departamentos.</p>
                        </div>
                        <a href="{{ route('pending-bitacora-email.national.preview') }}" class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener">
                            <i class="far fa-image mr-1" aria-hidden="true"></i> Vista previa
                        </a>
                    </div>
                    <div class="card-body">
                        @include('configuracion.partials.national-report-recipients', ['scope' => $nationalScope])
                    </div>
                </section>

                <section class="card pb-panel" aria-labelledby="resumen-departamentos">
                    <div class="card-header">
                        <h2 id="resumen-departamentos">Resumen por departamento</h2>
                        <p>Seleccione un departamento para ver sus pendientes y sus responsables.</p>
                    </div>
                    <div class="table-responsive">
                        <table class="table pb-summary mb-0" data-no-responsive>
                            <thead>
                                <tr>
                                    <th scope="col">Departamento</th>
                                    <th scope="col" class="text-center">Pendientes</th>
                                    <th scope="col">Responsables</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($report['departments'] as $key => $item)
                                    @php($count = $item['rows']->count())
                                    <tr @class(['pb-selected' => $key === $selectedDepartment])>
                                        <th scope="row">
                                            <a href="{{ route('pending-bitacora-email.index', ['department' => $key]) }}#detalle-regional"
                                                @if ($key === $selectedDepartment) aria-current="true" @endif>
                                                <i class="fas fa-map-marker-alt mr-1" aria-hidden="true"></i> {{ $item['label'] }}
                                                <i class="fas fa-chevron-right ml-1 small" aria-hidden="true"></i>
                                            </a>
                                        </th>
                                        <td class="text-center">
                                            <span @class(['pb-count', 'pb-clear' => $count === 0])>
                                                {{ \App\Support\BolivianNumber::format($count) }}
                                            </span>
                                        </td>
                                        <td>
                                            @if (! empty($recipients[$key]))
                                                {{ implode(', ', array_unique($recipients[$key])) }}
                                            @else
                                                <span class="text-muted">Sin asignar</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <div class="col-xl-6">
                <section class="card pb-panel" id="detalle-regional" aria-labelledby="departamento-seleccionado">
                    @php($dispatchCount = $department['rows']->count())
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                        <div>
                            <h2 id="departamento-seleccionado">{{ $department['label'] }}</h2>
                            <p>Detalle de los CN-33 sin bitácora</p>
                        </div>
                        <span @class(['pb-count', 'pb-clear' => $dispatchCount === 0])>
                            @if ($dispatchCount === 0)
                                Al día
                            @else
                                {{ \App\Support\BolivianNumber::format($dispatchCount) }} {{ $dispatchCount === 1 ? 'pendiente' : 'pendientes' }}
                            @endif
                        </span>
                    </div>
                    @if ($department['rows']->isEmpty())
                        <div class="card-body text-muted">
                            <i class="fas fa-check-circle text-success mr-1" aria-hidden="true"></i>
                            No hay despachos pendientes de registro.
                        </div>
                    @else
                        <div class="table-responsive pb-details" tabindex="0" role="region" aria-label="Listado de CN-33 pendientes">
                            <table class="table table-sm mb-0" data-no-responsive>
                                <thead>
                                    <tr>
                                        <th scope="col">CN-33</th>
                                        <th scope="col">Fecha y hora de despacho</th>
                                        <th scope="col" class="text-right">Días de retraso</th>
                                        <th scope="col" class="text-right">Envíos</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($department['rows'] as $dispatch)
                                        <tr>
                                            <th scope="row">{{ $dispatch->cod_especial }}</th>
                                            <td class="text-nowrap">{{ $dispatch->dispatch_created_at->format('d/m/Y H:i') }}</td>
                                            <td class="text-right">{{ \App\Support\BolivianNumber::format((int) $dispatch->days_delay) }}</td>
                                            <td class="text-right">{{ \App\Support\BolivianNumber::format($dispatch->total_registros) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>

                @if ($canManageRegionalContacts)
                    <section class="card pb-panel" id="responsables-regionales" aria-labelledby="titulo-responsables">
                        <div class="card-header">
                            <h2 id="titulo-responsables"><i class="fas fa-users mr-1" aria-hidden="true"></i> Responsables de {{ $department['label'] }}</h2>
                            <p>Los nombres guardados aquí aparecen en la imagen del informe nacional.</p>
                        </div>
                        <div class="card-body">
                            @include('configuracion.partials.national-report-recipients', ['scope' => $selectedDepartment])
                        </div>
                    </section>
                @else
                    <div class="alert alert-warning">Identifique el departamento del despacho para asignar un responsable.</div>
                @endif
            </div>
        </div>
    </div>
@stop

@section('css')
    @include('configuracion.partials.national-report-styles')
@stop

@section('js')
    @include('configuracion.partials.national-report-scripts')
@stop
