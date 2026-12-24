@php($activeDesignTheme = \App\Support\FestiveDesign::activeTheme())

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ config('app.name', 'Laravel') }}</title>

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
    <body class="font-sans antialiased {{ $activeDesignTheme !== 'off' ? 'bp-festive design-theme-'.$activeDesignTheme : '' }}">
        <div class="min-h-screen bg-gray-100">
            @include('layouts.navigation')
            @include('partials.festive-design-banner', ['bannerClass' => 'bp-postcard--app'])

            <!-- Page Heading -->
            @isset($header)
                <header class="bg-white shadow">
                    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <!-- Page Content -->
            <main>
                {{ $slot }}
            </main>
        </div>
        @include('toast::messages')
    </body>
</html>
