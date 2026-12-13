@php
    $listedSongs = $featured ?? (($clips ?? null) instanceof \Illuminate\Pagination\AbstractPaginator ? $clips->items() : ($clips ?? []));
    $songLanguagesShown = collect($listedSongs)->prepend($clip ?? $generationJob->clip ?? null)->pluck('language');
@endphp
@if(! (($interfaceFontLoaded ?? false) && app()->isLocale('ur')) && (app()->isLocale('ur') || $songLanguagesShown->contains('ur')))
    <link rel="preload" href="{{ asset('css/urdu/noto-nastaliq-urdu.woff2') }}" as="font" type="font/woff2" crossorigin>
@endif
@if(empty($publicStyle) && !($isRtl ?? false) && $songLanguagesShown->intersect(['ps', 'fa_af', 'fa_ir', 'fa', 'ar'])->isNotEmpty())
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700&display=swap">
@endif
