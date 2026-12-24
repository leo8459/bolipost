@props([
    'cardMaxWidth' => '460px',
    'cardClasses' => '',
    'showLogo' => true,
    'fullScreen' => false,
    'title' => null,
])

@php($activeDesignTheme = \App\Support\FestiveDesign::activeTheme())

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ?: config('app.name', 'Laravel') }}</title>
        <link rel="stylesheet" href="{{ asset('css/pdf-generation-modal.css') }}">

        @include('partials.google-analytics-lazy', ['trackingId' => 'G-H41CHNHCL0'])

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
        <noscript><link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet"></noscript>

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @include('partials.system-responsive-assets')
        @include('partials.festive-design-styles', ['activeDesignTheme' => $activeDesignTheme])
    </head>
    <body class="font-sans antialiased text-[#041e42] {{ $activeDesignTheme !== 'off' ? 'bp-festive design-theme-'.$activeDesignTheme : '' }} {{ $fullScreen ? 'bg-[#fff8df]' : 'bg-[radial-gradient(circle_at_top,rgba(254,203,52,0.30),transparent_48%),linear-gradient(180deg,#f8fbff_0%,#eef3fb_100%)]' }}">
        @include('partials.festive-design-banner', ['bannerClass' => 'bp-postcard--guest'])
        @if ($fullScreen)
            {{ $slot }}
        @else
            <div class="min-h-screen flex flex-col justify-center items-center px-4 py-8">
                @if ($showLogo)
                    <div class="mb-5">
                        <a href="/">
                            <img src="{{ asset('images/AGBClogo1.png') }}" alt="Correos de Bolivia" class="w-48 h-auto object-contain drop-shadow-sm">
                        </a>
                    </div>
                @endif

                <div
                    class="relative w-full px-6 py-5 bg-white/95 border border-[#20539A]/20 shadow-[0_18px_40px_rgba(15,39,74,0.18)] overflow-hidden rounded-2xl backdrop-blur {{ $cardClasses }}"
                    style="max-width: {{ $cardMaxWidth }};"
                >
                    @if ($showLogo)
                        <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-[linear-gradient(90deg,#FECC36_0%,#FECC36_50%,#FECC36_100%)]"></div>
                    @endif
                    {{ $slot }}
                </div>
            </div>
        @endif
        @include('partials.pdf-generation-modal')
        <script src="{{ asset('js/pdf-generation-modal.js') }}"></script>
    </body>
</html>

