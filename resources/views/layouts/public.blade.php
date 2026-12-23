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
    <meta name="google-site-verification" content="nqSEyOMBTJZYxW6itl0sSyXmPOgVwLKwpu-CnUx9QQw">
    @unless($missingPage ?? false)
        @include('components.interface-alternates')
    @endunless
    @php
        [, $publicRoute] = \App\Services\InterfaceLinks::split(request()->route()?->getName());
        if ($missingPage ?? false) {
            $publicRoute = null;
        }
        $publicStyle = match ($publicRoute) {
            'home', 'pricing', 'discover' => $publicRoute,
            'player.show' => 'player',
            default => null,
        };
    @endphp
    @if($publicStyle)
        <link rel="stylesheet" href="{{ asset('css/language-labels.css') }}?v={{ filemtime(public_path('css/language-labels.css')) }}">
    @endif
    @include('components.interface-font')
    @include('components.urdu-font', ['interfaceFontLoaded' => true])
    @include('components.hindi-font', ['interfaceFontLoaded' => true])
    @if(! ($missingPage ?? false) && ! \App\Services\InterfaceLinks::localized(\App\Services\InterfaceLinks::split(request()->route()?->getName())[1]) && ! request()->attributes->get('interface_preview'))
    <link rel="canonical" href="{{ url()->current() }}">
    @endif
    @if(in_array($publicRoute, ['pricing', 'discover', 'about', 'support', 'terms', 'privacy'], true))
        <title>{{ __('seo.title_formats.title_shrang_2', ['title' => __('search.'.$publicRoute)]) }}</title>
    @elseif($publicRoute === 'help.article')
        <title>{{ $articleHeading }} · {{ $topic->title }} | {{ __('ui.home.brand') }}</title>
    @elseif(isset($regionalHeading))
        <title>{{ str_contains($regionalHeading, __('ui.home.brand')) ? $regionalHeading : __('seo.title_formats.title_shrang_2', ['title' => $regionalHeading]) }}</title>
    @elseif(in_array($publicRoute, ['home', 'player.show'], true))
        <title>@yield('title')</title>
    @else
        <title>{{ \App\Services\InterfaceFormat::pageTitle(html_entity_decode($__env->yieldContent('title', e(__('ui.home.brand'))), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) }}</title>
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    @if($publicStyle)
        @include('components.public-styles')
    @else
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    @if($isRtl ?? false)
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700&family=Amiri:wght@400;700&display=swap" rel="stylesheet">
    @endif
    <link rel="stylesheet" href="{{ asset('css/shrang.css') }}?v={{ filemtime(public_path('css/shrang.css')) }}">
    @endif
    @yield('head_extra')
</head>
<body class="public-body{{ ($isHomepage ?? false) ? ' public-body--homepage' : '' }}">
@includeWhen(\App\Services\GoogleMeasurement::enabled() && ! request()->is('admin', 'admin/*'), 'components.google-measurement.body')

@include('components.nav')

<main class="pub-main">
        @include('components.interface-preview-bar')
    @include('partials.gift-cards')
    @yield('content')
</main>

@include('components.footer')



    @auth
    <nav class="sh-bottom-nav">
        <a href="{{ \App\Services\InterfaceLinks::route('create') }}" class="sh-bottom-nav__item {{ request()->routeIs('create*', 'interface.*.create*') ? 'active' : '' }}">
            <span class="sh-bottom-nav__icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
            </span>
            <span class="sh-bottom-nav__label">{{ __('seo.titles.create_title') }}</span>
        </a>
        <a href="{{ \App\Services\InterfaceLinks::route('discover') }}" class="sh-bottom-nav__item {{ request()->routeIs('discover*', 'interface.*.discover*') ? 'active' : '' }}">
            <span class="sh-bottom-nav__icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
            </span>
            <span class="sh-bottom-nav__label">{{ __('ui.nav.discover') }}</span>
        </a>
        <a href="{{ \App\Services\InterfaceLinks::route('dashboard') }}" class="sh-bottom-nav__item {{ request()->routeIs('dashboard', 'interface.*.dashboard') ? 'active' : '' }}">
            <span class="sh-bottom-nav__icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
            </span>
            <span class="sh-bottom-nav__label">{{ __('ui.nav.my_clips') }}</span>
        </a>
        <a href="{{ \App\Services\InterfaceLinks::route('account') }}" class="sh-bottom-nav__item {{ request()->routeIs('account*', 'interface.*.account*') ? 'active' : '' }}">
            <span class="sh-bottom-nav__icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            </span>
            <span class="sh-bottom-nav__label">{{ __('ui.nav.account') }}</span>
        </a>
    </nav>
    @endauth
<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.sh-select').forEach(function(sel) {
        if (sel.closest('.sh-select-wrap')) return;
        var wrap = document.createElement('div');
        wrap.className = 'sh-select-wrap' + (sel.classList.contains('sh-select--sm') ? ' sh-select-wrap--sm' : '');
        sel.parentNode.insertBefore(wrap, sel);
        wrap.appendChild(sel);
    });
});
</script>
@yield('page_js')
    @include('components.dialogs')
    <script src="{{ asset('js/shrang-select.js') }}?v={{ filemtime(public_path('js/shrang-select.js')) }}" defer></script>
@includeWhen(\App\Services\GoogleMeasurement::enabled() && ! request()->is('admin', 'admin/*'), 'components.google-measurement.banner')
@auth
    @includeUnless(isset($fullOffer), 'pages.create.partials.credit-offer')
@endauth
</body>
</html>
