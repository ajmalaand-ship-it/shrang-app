@unless($privateShare ?? false)
{{-- Only the stable internal ID is exposed; no email, credentials or profile details. --}}
@if(is_file(public_path('build/manifest.json')) || is_file(public_path('hot')))
    <meta name="shrang-analytics-user" content="{{ auth()->id() ?? '' }}">
    @vite('resources/js/app.js')
@endif

@endunless
