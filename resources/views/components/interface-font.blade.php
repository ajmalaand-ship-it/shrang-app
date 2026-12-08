@php $interfaceFont = \App\Services\LanguageService::interfaceProfile(); @endphp
@isset($interfaceFont['font_preload'])
    <link rel="preload" href="{{ asset($interfaceFont['font_preload']) }}" as="font" type="font/woff2" crossorigin>
@endisset
@isset($interfaceFont['font_stylesheet'])
    <link rel="stylesheet" href="{{ $interfaceFont['font_stylesheet'] }}">
@endisset
@isset($interfaceFont['font'])
    <style>html { {{ $interfaceFont['direction'] === 'rtl' ? '--sh-font-rtl' : '--sh-font-en' }}: {{ $interfaceFont['font'] }}; }</style>
@endisset
