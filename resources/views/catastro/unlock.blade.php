@extends('adminlte::page')

@section('title', 'Catastro privado')

@section('css')
<link rel="stylesheet" href="{{ asset('css/catastro.css') }}">
@stop

@section('content')
<div class="catastro-unlock">
    <div class="catastro-lock-icon"><i class="fas fa-lock" aria-hidden="true"></i></div>
    <h1>Catastro privado</h1>
    @if ($configurado)
        <p>Ingresa la contraseña del catastro para abrir el mapa de Bolivia.</p>
        <form method="POST" action="{{ route('catastro.unlock') }}">
            @csrf
            <label for="catastro-password">Contraseña del catastro</label>
            <input id="catastro-password" name="password" type="password" class="form-control"
                   autocomplete="current-password" maxlength="72" required autofocus>
            @error('password')
                <p class="text-danger mt-2" role="alert">{{ $message }}</p>
            @enderror
            <button class="catastro-primary mt-3" type="submit">Abrir el mapa <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
        </form>
    @else
        <p>Falta configurar la contraseña del catastro en BoliPost.</p>
    @endif
</div>
@stop
