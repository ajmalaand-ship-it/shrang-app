@php $interfaceFont = \App\Services\LanguageService::interfaceProfile(); @endphp
@isset($interfaceFont['font_preload'])
    <link rel="preload" href="{{ asset($interfaceFont['font_preload']) }}" as="font" type="font/woff2" crossorigin>
@endisset
@isset($interfaceFont['font_stylesheet'])
    <link rel="stylesheet" href="{{ $interfaceFont['font_stylesheet'] }}">
@endisset
@isset($interfaceFont['font'])
    @php($fontFamily = match (app()->getLocale()) {
        'ko' => $interfaceFont['font'],
        'ja' => str_replace('sans-serif', 'Noto Sans KR, sans-serif', $interfaceFont['font']),
        default => str_replace('sans-serif', 'Noto Sans JP, Noto Sans KR, sans-serif', $interfaceFont['font']),
    })
    <style>html { {{ $interfaceFont['direction'] === 'rtl' ? '--sh-font-rtl' : '--sh-font-en' }}: {{ $fontFamily }}; }</style>
@endisset

@include('components.east-asian-fonts')
