<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="rtl">
<head>
    <meta charset="utf-8">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700&display=swap">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    <link rel="stylesheet" href="{{ asset('css/shrang.css') }}">
</head>
<body>
    <main>
        <div class="sh-page-wrap sh-page-wrap--narrow">
            <div class="sh-card">
                <div class="sh-card__body">
                    <h1 class="sh-heading">@yield('code') · @yield('message')</h1>
                    <a href="{{ \App\Services\InterfaceLinks::route('home') }}">{{ __('Home') }}</a>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
