@unless($privateShare ?? false)
{{-- Only the stable internal ID is exposed; no email, credentials or profile details. --}}
@if(config('analytics.posthog_token') && is_file(public_path('js/analytics-build/manifest.json')))
    <meta name="shrang-analytics-user" content="{{ auth()->id() ?? '' }}">
    <meta name="shrang-analytics-project" content="{{ config('analytics.posthog_token') }}">
    <meta name="shrang-analytics-host" content="{{ config('analytics.posthog_host') }}">
    @vite('resources/js/app.js', 'js/analytics-build')
@endif

@endunless
