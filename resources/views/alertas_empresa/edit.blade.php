@extends('adminlte::page')

@section('title', 'Editar alerta')

@section('content_header')
    <h1>Editar alerta</h1>
@stop

@section('content')
    <div class="card shadow-sm border-0">
        <form method="POST" action="{{ route('alertas-empresa.update', $alerta, false) }}" enctype="multipart/form-data">
            @csrf
            @method('PATCH')
            <div class="card-body">
                @include('alertas_empresa.partials.form-fields')
            </div>
            <div class="card-footer bg-white text-right">
                <a class="btn btn-secondary" href="{{ route('alertas-empresa.index', [], false) }}">Cancelar</a>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1" aria-hidden="true"></i>Guardar cambios</button>
            </div>
        </form>
    </div>
@stop
