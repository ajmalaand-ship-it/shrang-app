@php
    $hindiSongList = $featured ?? (($clips ?? null) instanceof \Illuminate\Pagination\AbstractPaginator ? $clips->items() : ($clips ?? []));
@endphp
@if(! (($interfaceFontLoaded ?? false) && app()->isLocale('hi')) && (app()->isLocale('hi') || collect($hindiSongList)->prepend($clip ?? $generationJob->clip ?? null)->contains('language', 'hi') || ($defaultSongLanguage ?? null) === 'hi'))
    <link rel="preload" href="{{ asset('css/hindi/noto-sans-devanagari.woff2') }}" as="font" type="font/woff2" crossorigin>
@endif
