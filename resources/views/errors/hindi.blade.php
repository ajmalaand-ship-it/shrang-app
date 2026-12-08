<!doctype html>
<html lang="hi" dir="ltr">
<head>
    <meta charset="utf-8">
    @include('components.hindi-font')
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
                    <a href="{{ url('/hi') }}">{{ __('Home') }}</a>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
