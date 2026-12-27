@once
    <link rel="stylesheet" href="{{ asset('css/song-actions.css') }}?v={{ filemtime(public_path('css/song-actions.css')) }}">
    <script src="{{ asset('js/song-actions.js') }}?v={{ filemtime(public_path('js/song-actions.js')) }}" defer></script>
@endonce
