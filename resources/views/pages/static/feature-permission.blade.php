<!doctype html>
@php
    $permissionLocale = \App\Services\LanguageService::interfaceProfile()['permission_document'] ?? app()->getLocale();
    $permissionDirection = \App\Services\LanguageService::interfaceProfile($permissionLocale)['direction'];
@endphp
<html lang="{{ $permissionLocale }}"@if($permissionLocale !== 'en') dir="{{ $permissionDirection }}"@endif>
<head>
@includeWhen(\App\Services\GoogleMeasurement::enabled() && ! request()->is('admin', 'admin/*'), 'components.google-measurement.head')
    <meta charset="utf-8">
    @include('components.urdu-font')
    @include('components.hindi-font')
    @if(in_array(app()->getLocale(), ['fa', 'fa-ir', 'ar'], true))
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700&display=swap">
    @endif
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('ui.feature-permission_labels.featuring_permission_shrang') }}</title>
    <link rel="stylesheet" href="{{ asset('css/shrang.css') }}">
</head>
<body>
@includeWhen(\App\Services\GoogleMeasurement::enabled() && ! request()->is('admin', 'admin/*'), 'components.google-measurement.body')
<main class="sh-page-wrap sh-page-wrap--narrow">
    <h1 class="sh-heading">{{ __('ui.feature-permission_labels.featuring_permission') }}</h1>
    <p>{{ $title }}</p>
    @if($saved)
        <p>{{ $choice === 'keep' ? __('ui.feature_permission.saved') : __('ui.feature_permission.withdrawn') }}</p>
    @else
        <p>{{ $choice === 'keep' ? __('ui.feature_permission.allow') : __('ui.feature_permission.withdraw') }}</p>
        <form method="POST" action="{{ request()->fullUrl() }}">
            @csrf
            <button class="sh-btn sh-btn--primary" type="submit">{{ $choice === 'keep' ? __('pages.mail.feature_keep') : __('pages.mail.feature_stop') }}</button>
        </form>
    @endif
</main>
@include('components.footer')
@includeWhen(\App\Services\GoogleMeasurement::enabled() && ! request()->is('admin', 'admin/*'), 'components.google-measurement.banner')
</body>
</html>
