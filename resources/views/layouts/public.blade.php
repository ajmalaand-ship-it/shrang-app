<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $direction ?? 'ltr' }}">
<head>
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
    <link rel="canonical" href="{{ url()->current() }}">
    <title>@yield('title', 'Shrang')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    @if($isRtl ?? false)
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700&family=Amiri:wght@400;700&display=swap" rel="stylesheet">
    @endif
    <link rel="stylesheet" href="{{ asset('css/shrang.css') }}?v={{ filemtime(public_path('css/shrang.css')) }}">
    @yield('head_extra')
    @include('components.analytics')
</head>
<body class="public-body{{ ($worldHome ?? false) ? ' public-body--world' : '' }}">

@include('components.nav')

<main class="pub-main">
    @yield('content')
</main>

<footer class="pub-footer">
    <div class="pub-footer__inner">
        <div class="pub-footer__brand">
            <a href="/" class="pub-footer__logo" style="display:inline-block;margin-bottom:1rem;">
                <img src="/favicons/shrang-mark-flat.png" alt="{{ ($worldHome ?? false) ? '' : __('ui.home.brand') }}" width="32" height="32">
                @if($worldHome ?? false)<span>{{ __('ui.home.brand') }}</span>@endif
            </a>
            <p class="pub-footer__tagline">{{ ($worldHome ?? false) ? __('ui.home.footer_tagline') : __('ui.footer.public_tagline') }}</p>
            <div class="pub-footer__langs">
                @foreach(['ps'=>'پښتو','fa'=>'دری','ur'=>'اردو','ar'=>'عربي','hi'=>'हि','en'=>'EN'] as $code=>$label)
                    <a href="{{ route('lang.switch', $code) }}">{{ $label }}</a>
                @endforeach
            </div>
        </div>
        <div class="pub-footer__cols">
            <div class="pub-footer__col">
                <h4>{{ __('ui.footer.product') }}</h4>
                <a href="{{ route('how-it-works') }}">{{ __('ui.footer.how_it_works') }}</a>
                <a href="{{ route('pricing') }}">{{ __('ui.footer.pricing') }}</a>
                <a href="{{ route('discover') }}">{{ __('ui.footer.discover') }}</a>
                <a href="{{ route('create') }}">{{ __('ui.footer.public_create') }}</a>
            </div>
            <div class="pub-footer__col">
                <h4>{{ __('ui.footer.support') }}</h4>
                <a href="{{ route('help.index') }}">{{ __('help.title') }}</a>
                <a href="{{ route('support') }}">{{ __('ui.footer.contact') }}</a>
                <a href="{{ route('about') }}">{{ __('ui.footer.public_about') }}</a>
            </div>
            <div class="pub-footer__col">
                <h4>{{ __('ui.footer.legal') }}</h4>
                <a href="{{ route('terms') }}">{{ __('ui.footer.terms') }}</a>
                <a href="{{ route('privacy') }}">{{ __('ui.footer.privacy') }}</a>
            </div>
        </div>
    </div>
    <div class="pub-footer__bottom">
        <span>{!! __('ui.footer.copyright', ['year' => date('Y')]) !!}</span>
    </div>
</footer>



    @auth
    <nav class="sh-bottom-nav">
        <a href="{{ route('create') }}" class="sh-bottom-nav__item {{ request()->routeIs('create*') ? 'active' : '' }}">
            <span class="sh-bottom-nav__icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
            </span>
            <span class="sh-bottom-nav__label">{{ __('ui.nav.create') }}</span>
        </a>
        <a href="{{ route('discover') }}" class="sh-bottom-nav__item {{ request()->routeIs('discover*') ? 'active' : '' }}">
            <span class="sh-bottom-nav__icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
            </span>
            <span class="sh-bottom-nav__label">{{ __('ui.nav.discover') }}</span>
        </a>
        <a href="{{ route('dashboard') }}" class="sh-bottom-nav__item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
            <span class="sh-bottom-nav__icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
            </span>
            <span class="sh-bottom-nav__label">{{ __('ui.nav.my_clips') }}</span>
        </a>
        <a href="{{ route('account') }}" class="sh-bottom-nav__item {{ request()->routeIs('account*') ? 'active' : '' }}">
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
</body>
</html>
