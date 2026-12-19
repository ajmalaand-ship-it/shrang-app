@php $alternates = \App\Services\InterfaceLinks::alternates(request()); @endphp
@php [, $interfacePage] = \App\Services\InterfaceLinks::split(request()->route()?->getName()); @endphp
@if(request()->attributes->get('interface_preview'))
    <meta name="robots" content="noindex, nofollow">
@else
    @if(in_array($interfacePage, [
        'login', 'register', 'password.request', 'password.reset', 'verification.notice', 'auth.google.confirm',
    ], true))
        <meta name="robots" content="noindex">
    @endif
    @if(isset($alternates[app()->getLocale()]))
        <link rel="canonical" href="{{ $playerCanonical ?? $alternates[app()->getLocale()] }}">
    @endif
    @foreach($alternates as $language => $address)
        <link rel="alternate" hreflang="{{ config('interface.locales.'.$language.'.hreflang', $language) }}" href="{{ $address }}">
    @endforeach
@endif

@if($alternates && !in_array($interfacePage, ['home', 'password.request'], true))
    <meta name="description" content="{{ $styleDescription ?? $articleDescription ?? $topicDescription ?? $songDescription ?? __('seo.descriptions.'.str_replace('.', '_', $interfacePage), [
        'title' => isset($article) && \App\Services\LanguageService::usesTranslatedInterface() ? app(\App\Services\HelpContent::class)->articleTitle($article) : ($article->title ?? $clip->public_display_title ?? ''),
        'topic' => $topic->title ?? '',
    ]) }}">
@endif
