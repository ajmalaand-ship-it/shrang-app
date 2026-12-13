<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $direction ?? 'ltr' }}">
<head>
@includeWhen(\App\Services\GoogleMeasurement::enabled() && ! request()->is('admin', 'admin/*'), 'components.google-measurement.head')
    {{-- Shrang favicon --}}
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicons/favicon-16x16.png">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicons/favicon-32x32.png">
    <link rel="apple-touch-icon" href="/favicons/apple-touch-icon.png">
    <link rel="icon" type="image/png" sizes="192x192" href="/favicons/android-chrome-192x192.png">
    <link rel="icon" type="image/png" sizes="512x512" href="/favicons/android-chrome-512x512.png">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('components.interface-alternates')
    @include('components.interface-font')
    @include('components.urdu-font', ['interfaceFontLoaded' => true])
    @include('components.hindi-font', ['interfaceFontLoaded' => true])
    @isset($regionalHeading)
        <title>{{ str_contains($regionalHeading, __('ui.home.brand')) ? $regionalHeading : __('seo.title_formats.title_shrang_2', ['title' => $regionalHeading]) }}</title>
    @else
        <title>{{ \App\Services\InterfaceFormat::pageTitle(html_entity_decode($__env->yieldContent('title', e(__('ui.home.brand'))), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), true) }}</title>
    @endisset
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    @if($isRtl ?? false)
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700&family=Amiri:wght@400;700&display=swap" rel="stylesheet">
    @endif
    <link rel="stylesheet" href="{{ asset('css/shrang.css') }}?v={{ filemtime(public_path('css/shrang.css')) }}">
</head>
<body class="sh-auth-page">
@includeWhen(\App\Services\GoogleMeasurement::enabled() && ! request()->is('admin', 'admin/*'), 'components.google-measurement.body')
    @include('components.interface-preview-bar')
    <main class="sh-auth-body">
    <div class="sh-auth-wrap">
        <div class="sh-auth-card">
            <a href="{{ \App\Services\InterfaceLinks::route('home', absolute: false) }}" class="sh-auth-logo">
                <img src="/favicons/shrang-mark-flat.png" alt="{{ __('ui.home.brand') }}" class="sh-auth-logo__icon" width="40" height="40">
                @if(\App\Services\LanguageService::interfaceProfile()['direction'] === 'rtl')
                    <span class="sh-auth-logo__text sh-auth-logo__text--ar">{{ __('ui.home.brand') }}</span>
                @else
                    <span class="sh-auth-logo__text sh-auth-logo__text--en">{{ \App\Services\LanguageService::interfaceProfile()['auth_brand'] ?? \App\Services\LanguageService::interfaceProfile()['brand'] }}</span>
                @endif
            </a>
            @yield('content')
        </div>
    </div>
    </main>
    @include('components.footer')
@includeWhen(\App\Services\GoogleMeasurement::enabled() && ! request()->is('admin', 'admin/*'), 'components.google-measurement.banner')
</body>
</html>
