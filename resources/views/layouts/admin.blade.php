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
    <title>@yield('title', 'Admin') — Shrang Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/shrang.css') }}?v={{ filemtime(public_path('css/shrang.css')) }}">
    @include('components.east-asian-fonts')
    @stack('head')
</head>
<body class="admin-body{{ request()->routeIs('admin.interface-languages') ? ' admin-body--language-settings' : '' }}">

<div class="admin-layout">

    {{-- Sidebar --}}
    <aside class="admin-sidebar">
        <div class="admin-sidebar__logo">
            <a href="{{ route('admin.dashboard') }}">
                <span class="admin-sidebar__logo-arabic">شرنګ</span>
                <span class="admin-sidebar__logo-latin">Admin</span>
            </a>
        </div>

        <nav class="admin-sidebar__nav">
            <a href="{{ route('admin.dashboard') }}"
               class="admin-sidebar__link admin-sidebar__dashboard-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                📊 Dashboard
            </a>

            <div class="admin-sidebar__section">
                <div class="admin-sidebar__section-label">People</div>
                <a href="{{ route('admin.users.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}">👥 Users</a>
            </div>

            <div class="admin-sidebar__section">
                <div class="admin-sidebar__section-label">Content</div>
                <a href="{{ route('admin.clips.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.clips.*') ? 'active' : '' }}">🎵 Clips</a>
                <a href="{{ route('admin.user-songs.index') }}"
                   class="admin-sidebar__link {{ request()->routeIs('admin.user-songs.*', 'admin.moderation.reports') ? 'active' : '' }}"
                   @if(request()->routeIs('admin.user-songs.*', 'admin.moderation.reports')) aria-current="page" @endif>{{ __('user_songs.title') }}</a>
                <a href="{{ route('admin.discover.index') }}"
                   class="admin-sidebar__link {{ request()->routeIs('admin.discover.*') ? 'active' : '' }}"
                   @if(request()->routeIs('admin.discover.*')) aria-current="page" @endif>{{ __('showcase.title') }}</a>
            </div>

            <div class="admin-sidebar__section">
                <div class="admin-sidebar__section-label">Generation</div>
                <a href="{{ route('admin.jobs.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.jobs.*') ? 'active' : '' }}">⚙️ Jobs</a>
                <a href="{{ route('admin.error-messages') }}" class="admin-sidebar__link {{ request()->routeIs('admin.error-messages') ? 'active' : '' }}">Error messages</a>
            </div>

            <div class="admin-sidebar__section">
                <div class="admin-sidebar__section-label">Credits &amp; Payments</div>
                <a href="{{ route('admin.packages.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.packages.*') ? 'active' : '' }}">💳 Credit Packages</a>
                <a href="{{ route('admin.payments.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.payments.*') ? 'active' : '' }}">💰 Payments</a>
            </div>

            <div class="admin-sidebar__section">
                <div class="admin-sidebar__section-label">AI &amp; Providers</div>
                <a href="{{ route('admin.ai-usage.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.ai-usage.*') ? 'active' : '' }}">🤖 AI Usage</a>
                <a href="{{ route('admin.ai.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.ai.*', 'admin.lyrics-writer.*') ? 'active' : '' }}">🤖 AI / Models</a>
            </div>

            <div class="admin-sidebar__section">
                <div class="admin-sidebar__section-label">Language</div>
                <a href="{{ route('admin.interface-languages') }}" class="admin-sidebar__link {{ request()->routeIs('admin.interface-languages*') ? 'active' : '' }}">{{ __('interface_admin.title') }}</a>
                <a href="{{ route('admin.pashto-pronunciation.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.pashto-pronunciation.*') ? 'active' : '' }}">Pashto pronunciation</a>
                <a href="{{ route('admin.dari-pronunciation.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.dari-pronunciation.*') ? 'active' : '' }}">{{ __('admin_pronunciation.title') }}</a>
            </div>

            <div class="admin-sidebar__section">
                <div class="admin-sidebar__section-label">Operations</div>
                <a href="{{ route('admin.email') }}" class="admin-sidebar__link {{ request()->routeIs('admin.email*') ? 'active' : '' }}">{{ __('reminders.email') }}</a>
                <a href="{{ route('admin.analytics.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.analytics.*') ? 'active' : '' }}">📈 Analytics</a>
                <a href="{{ route('admin.notes.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.notes.*') ? 'active' : '' }}">📝 Notes</a>
                <a href="{{ route('admin.audit-log.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.audit-log.*') ? 'active' : '' }}">📋 Audit Log</a>
            </div>

            <div class="admin-sidebar__section">
                <div class="admin-sidebar__section-label">Support</div>
                <a href="{{ route('admin.support.messages.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.support.messages.*') ? 'active' : '' }}">
                    Messages @if($newSupportCount)<span class="sh-badge">{{ $newSupportCount }} new</span>@endif
                </a>
                <a href="{{ route('admin.help.articles.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.help.articles.*') ? 'active' : '' }}">Help articles</a>
                <a href="{{ route('admin.help.helper.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.help.helper.*') ? 'active' : '' }}">Helper</a>
            </div>

            <div class="admin-sidebar__section">
                <div class="admin-sidebar__section-label">Settings</div>
                <a href="{{ route('admin.settings.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}">⚙️ Settings</a>
            </div>
        </nav>

        <div class="admin-sidebar__footer">
            <a href="{{ route('dashboard') }}" class="admin-sidebar__link">← Back to App</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="admin-sidebar__logout">Log out</button>
            </form>
        </div>
    </aside>

    {{-- Main content --}}
    <div class="admin-main">
    @include('components.interface-preview-bar')
        <header class="admin-topbar">
            <h1 class="admin-topbar__title">@yield('title', 'Admin')</h1>
            <div class="admin-topbar__user">
                {{ auth()->user()->name }}
                <span class="sh-badge">Admin</span>
            </div>
        </header>

        <div class="admin-content @yield('admin-content-class')">
            @if(session('success'))
                <div class="sh-notice sh-notice--success">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="sh-notice sh-notice--danger">{{ session('error') }}</div>
            @endif
            @if(session('warning'))
                <div class="sh-notice sh-notice--warning">{{ session('warning') }}</div>
            @endif

            @yield('content')
            <div class="sh-text-muted" style="font-size:.8rem;margin-top:1rem;">@include('partials.ip-attribution')</div>
        </div>
    </div>

</div>

    @include('components.dialogs')
</body>
</html>
