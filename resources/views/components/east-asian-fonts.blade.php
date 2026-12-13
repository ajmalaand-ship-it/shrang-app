@php($asianFontPaths = ['ja' => 'css/noto-sans-jp/noto-sans-jp.css', 'ko' => 'css/noto-sans-kr/noto-sans-kr.css'])
@php($asianFontUrl = fn (string $path) => asset($path).'?v='.filemtime(public_path($path)))
@foreach($asianFontPaths as $language => $path)
    @if(app()->isLocale($language))
        <link rel="stylesheet" href="{{ $asianFontUrl($path) }}">
    @endif
@endforeach
<script @if(!empty($publicStyle)) data-label-fonts @endif src="{{ $asianFontUrl('js/east-asian-fonts.js') }}"
        @foreach($asianFontPaths as $language => $path)
            @unless(app()->isLocale($language)) data-{{ $language }}-stylesheet="{{ $asianFontUrl($path) }}" @endunless
        @endforeach
        defer></script>
