@php($japaneseFontCss = 'css/noto-sans-jp/noto-sans-jp.css')
@php($japaneseFontUrl = asset($japaneseFontCss).'?v='.filemtime(public_path($japaneseFontCss)))
@if(app()->isLocale('ja'))
    <link rel="stylesheet" href="{{ $japaneseFontUrl }}">
@else
    <script src="{{ asset('js/japanese-font.js') }}?v={{ filemtime(public_path('js/japanese-font.js')) }}"
            data-font-stylesheet="{{ $japaneseFontUrl }}" defer></script>
@endif
