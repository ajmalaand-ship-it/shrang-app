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
    <link rel="stylesheet" href="{{ asset('css/admin-navigation.css') }}?v={{ filemtime(public_path('css/admin-navigation.css')) }}">
    @stack('head')
</head>
<body class="admin-body{{ request()->routeIs('admin.interface-languages') ? ' admin-body--language-settings' : '' }}">

<div class="admin-layout">

    @include('layouts.admin-navigation')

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
            @include('layouts.admin-tabs')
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
