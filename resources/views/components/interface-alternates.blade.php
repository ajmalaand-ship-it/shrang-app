@php $alternates = \App\Services\InterfaceLinks::alternates(request()); @endphp
@php [, $interfacePage] = \App\Services\InterfaceLinks::split(request()->route()?->getName()); @endphp
@if(request()->attributes->get('interface_preview'))
    <meta name="robots" content="noindex, nofollow">
@else
    @if(($duplicateSong ?? false) || in_array($interfacePage, [
        'login', 'register', 'password.request', 'password.reset', 'verification.notice', 'auth.google.confirm',
    ], true))
        <meta name="robots" content="noindex">
    @endif
    @if(isset($alternates[app()->getLocale()]))
        <link rel="canonical" href="{{ $playerCanonical ?? $alternates[app()->getLocale()] }}">
    @endif
    @foreach(!isset($playerCanonical) && count($alternates) > 2 ? $alternates : [] as $language => $address)
        <link rel="alternate" hreflang="{{ config('interface.locales.'.$language.'.hreflang', $language) }}" href="{{ $address }}">
    @endforeach
@endif

@if($alternates && $interfacePage !== 'home')
    <meta name="description" content="{{ $topicDescription ?? $songDescription ?? __('seo.descriptions.'.str_replace('.', '_', $interfacePage), [
        'title' => isset($article) && \App\Services\LanguageService::usesTranslatedInterface() ? app(\App\Services\HelpContent::class)->articleTitle($article) : ($article->title ?? $clip->public_display_title ?? ''),
        'topic' => $topic->title ?? '',
    ]) }}">
@endif
