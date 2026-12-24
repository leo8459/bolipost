@extends('adminlte::page')

@section('title', 'Diseños')

@section('content_header')
    <div class="d-flex flex-wrap align-items-center justify-content-between" style="gap: 12px">
        <div>
            <h1 class="mb-1">Diseños</h1>
            <p class="text-muted mb-0">
                Elige una festividad para todo Bolipost. El cambio se verá al cargar cada página y seguirá activo hasta que lo cambies.
            </p>
        </div>
        @if($activeTheme === 'off')
            <span class="badge badge-light border p-2">Sin diseño festivo</span>
        @else
            <form method="POST" action="{{ route('admin.designs.update') }}">
                @csrf
                @method('PUT')
                <button type="submit" name="theme" value="off" class="btn btn-outline-secondary">
                    <i class="fas fa-power-off mr-1" aria-hidden="true"></i>
                    Desactivar {{ $themes[$activeTheme]['name'] }}
                </button>
            </form>
        @endif
    </div>
@stop

@section('content')
    @if(session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('admin.designs.update') }}" class="bp-gallery">
        @csrf
        @method('PUT')
        @foreach($themes as $slug => $theme)
            @php($isActive = $activeTheme === $slug)
            <article class="bp-sample {{ $isActive ? 'is-current' : '' }}"
                style="--bp-primary: {{ $theme['primary'] }}; --bp-accent: {{ $theme['accent'] }}; --bp-light: {{ $theme['light'] }}">
                <div class="bp-sample__art">
                    @include('partials.festive.scene', ['slug' => $slug])
                </div>
                <div class="bp-sample__body">
                    <h2>{{ $theme['name'] }}</h2>
                    <p>{{ $theme['message'] }}</p>
                    <div class="bp-sample__footer">
                        @if($isActive)
                            <span class="bp-sample__status"><i class="fas fa-check-circle mr-1" aria-hidden="true"></i>Activo</span>
                        @else
                            <span class="bp-sample__swatches" aria-hidden="true"></span>
                        @endif
                        <button class="bp-switch" type="submit" name="theme" value="{{ $isActive ? 'off' : $slug }}"
                            aria-label="{{ $isActive ? 'Desactivar' : 'Activar' }} {{ $theme['name'] }}">
                            {{ $isActive ? 'Desactivar' : 'Activar' }}
                        </button>
                    </div>
                </div>
            </article>
        @endforeach
    </form>
@stop
