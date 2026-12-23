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
    @include('components.interface-alternates')
    @include('components.interface-font')
    @include('components.urdu-font', ['interfaceFontLoaded' => true])
    @include('components.hindi-font', ['interfaceFontLoaded' => true])
    @php [, $pageRoute] = \App\Services\InterfaceLinks::split(request()->route()?->getName()); @endphp
    @if(in_array($pageRoute, ['create', 'progress.show', 'studio.show', 'dashboard'], true) && app()->getLocale() !== 'en')
        <meta name="description" content="{{ __('seo.descriptions.'.str_replace('.', '_', $pageRoute)) }}">
    @endif
    @if(! \App\Services\InterfaceLinks::localized(\App\Services\InterfaceLinks::split(request()->route()?->getName())[1]) && ! request()->attributes->get('interface_preview'))
    <link rel="canonical" href="{{ url()->current() }}">
    @endif
    <title>{{ \App\Services\InterfaceFormat::pageTitle(html_entity_decode($__env->yieldContent('title', e(__('ui.home.brand'))), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), true) }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    @if($isRtl ?? false)
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700&family=Amiri:wght@400;700&display=swap" rel="stylesheet">
    @endif
    <link rel="stylesheet" href="{{ asset('css/shrang.css') }}?v={{ filemtime(public_path('css/shrang.css')) }}">
    @yield('head_extra')
</head>
<body>
@includeWhen(\App\Services\GoogleMeasurement::enabled() && ! request()->is('admin', 'admin/*'), 'components.google-measurement.body')
    @include('components.nav')
    <main>
        @include('components.interface-preview-bar')
        @if(auth()->check() && session()->pull('full_song_notice') === auth()->id())
            <div class="sh-notice sh-notice--success" role="status" id="full-song-notice">
                {{ __('plan.notice') }}
                <button type="button" class="sh-btn sh-btn--ghost sh-btn--sm" aria-label="{{ __('plan.dismiss') }}" onclick="this.parentElement.remove()">×</button>
            </div>
        @endif
        @if(auth()->user()?->email && \App\Services\MailReputation::undeliverable(auth()->user()->email))
            <div role="alert" class="sh-notice sh-notice--danger">
                {{ __('reminders.undeliverable') }}
                <a href="{{ auth()->user()->hasVerifiedEmail() ? route('account').'#account-email' : route('verification.notice') }}">{{ __('reminders.corrected_email') }}</a>
            </div>
        @endif
        @include('partials.gift-cards')
        @auth
            <p hidden id="credits-ready" role="status" class="sh-notice sh-notice--success">{{ __('offer.ready') }}</p>
            <script>
                try {
                    const key = @js('shrang.returnToCreate.'.auth()->id().'.ready');
                    if (sessionStorage.getItem(key) === location.pathname) {
                        sessionStorage.removeItem(key);
                        document.getElementById('credits-ready').hidden = false;
                    }
                } catch {}
            </script>
        @endauth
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