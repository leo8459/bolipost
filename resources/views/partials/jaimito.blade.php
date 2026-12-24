@php
    $portrait = match ($themeSlug) {
        'navidad' => 'jaimito-navidad.webp',
        'anio-nuevo' => 'jaimito-anio-nuevo.webp',
        default => 'MONITO.webp',
    };
    $withAccessory = $themeSlug !== 'off' && $portrait === 'MONITO.webp';
@endphp
<div @class(['hero-img reveal jaimito', 'jaimito--hat' => $withAccessory])>
    <img src="{{ asset('images/'.$portrait) }}" width="1024" height="1536"
         alt="Jaimito, el cartero de Correos de Bolivia" fetchpriority="high" decoding="async">
    @if($withAccessory)
        @include('partials.festive.jaimito-hat')
    @endif
</div>
