@extends('adminlte::page')

@section('title', 'Pendientes en CARTERO')

@section('content')
    <div class="national-report py-3">
        @foreach (['status' => 'success', 'warning' => 'warning', 'error' => 'danger'] as $key => $type)
            @if (session('pending_cartero_'.$key))
                <div class="alert alert-{{ $type }}" role="status">{{ session('pending_cartero_'.$key) }}</div>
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
                <h1>Envíos pendientes en CARTERO</h1>
                <p>Seguimiento nacional de paquetes asignados para entrega</p>
            </div>
            <div class="pb-national">
                <span>Total nacional</span>
                <strong>{{ \App\Support\BolivianNumber::format($report['total']) }}</strong>
                <span>Paquetes pendientes</span>
            </div>
        </header>

        <div class="pb-cutoff mb-3">
            <span>{{ $report['description'] }}</span>
            <span>Actualizado el {{ $report['generatedAt']->format('d/m/Y') }} a las {{ $report['generatedAt']->format('H:i') }}</span>
        </div>

        <div class="row">
            <div class="col-xl-5">
                <section class="card pb-panel" aria-labelledby="titulo-informe-nacional">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                        <div>
                            <h2 id="titulo-informe-nacional"><i class="far fa-envelope mr-1" aria-hidden="true"></i> Enviar informe nacional</h2>
                            <p>El correo incluye la imagen actualizada con los nueve departamentos.</p>
                        </div>
                        <a href="{{ route('pending-cartero-email.national.preview') }}" class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener">
                            <i class="far fa-image mr-1" aria-hidden="true"></i> Vista previa
                        </a>
                    </div>
                    <div class="card-body">
                        @include('configuracion.partials.national-report-recipients', ['scope' => $nationalScope])
                    </div>
                </section>
            </div>

            <div class="col-xl-7">
                <section class="card pb-panel" aria-labelledby="resumen-departamentos">
                    <div class="card-header">
                        <h2 id="resumen-departamentos">Resumen por departamento</h2>
                    </div>
                    <div class="table-responsive" tabindex="0" role="region" aria-label="Pendientes en CARTERO por departamento">
                        <table class="table pb-summary mb-0" data-no-responsive>
                            <thead>
                                <tr>
                                    <th scope="col">Departamento</th>
                                    <th scope="col" class="text-center">Paquetes pendientes</th>
                                    <th scope="col" class="text-center">Carteros con pendientes</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($report['departments'] as $department)
                                    <tr>
                                        <th scope="row">
                                            <i class="fas fa-map-marker-alt mr-1" aria-hidden="true"></i> {{ $department['label'] }}
                                        </th>
                                        <td class="text-center">
                                            <span @class(['pb-count', 'pb-clear' => $department['total'] === 0])>
                                                {{ \App\Support\BolivianNumber::format($department['total']) }}
                                            </span>
                                        </td>
                                        <td class="text-center">{{ $department['detail'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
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
