@extends('adminlte::page')

@section('title', 'Eventos Postal Shopper')

@section('content')
    <div id="eventos-postal-shopper-listado">
        @livewire('eventos-tabla', ['tipo' => 'postal-shopper'])
    </div>
@endsection
