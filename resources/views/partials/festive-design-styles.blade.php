@if($activeDesignTheme !== 'off' || request()->routeIs('admin.designs.index'))
    <link rel="stylesheet" href="{{ asset('css/festive-design.css') }}?v={{ filemtime(public_path('css/festive-design.css')) }}" media="screen">
    <style media="print">.bp-postcard { display: none !important; }</style>
    @if($activeDesignTheme !== 'off')
        @php($palette = \App\Support\FestiveDesign::details($activeDesignTheme))
        <style media="screen">
            body.bp-festive {
                --bp-primary: {{ $palette['primary'] }};
                --bp-accent: {{ $palette['accent'] }};
                --bp-light: {{ $palette['light'] }};
            }
        </style>
    @endif
@endif
