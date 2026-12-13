{{-- The split bundles only apply to the four audited public page types. --}}
@php
    $publicStyles = ['shared'];
    if ($publicStyle !== 'pricing') {
        $publicStyles[] = $publicStyle;
    }
@endphp
@foreach($publicStyles as $sheet)
    @php($path = 'css/public-'.$sheet.'.css')
    <link rel="stylesheet" href="{{ asset($path) }}?v={{ filemtime(public_path($path)) }}">
@endforeach
