@extends('pages.help.layout')
@php $regionalHeading = \Illuminate\Support\Facades\Lang::get('seo.headings', fallback: false)[$article->slug] ?? null; @endphp
@php
    $answer = Str::squish(html_entity_decode(strip_tags(preg_replace('~<[^>]+>~', ' ', $body)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $articleTitle = app(\App\Services\HelpContent::class)->articleTitle($article);
    $articleHeading = $regionalHeading ?? $articleTitle;
    $articleDescription = Str::limit($articleHeading.' · '.$answer, 160, preserveWords: true);
    if (preg_match('/Google|Gemini|Lyria|OpenAI|Anthropic|Suno|13 languages/iu', $articleDescription)) {
        $articleDescription = __('seo.descriptions.help_article', ['title' => $articleTitle]);
    }
@endphp
@section('title', $articleHeading)
@section('help_schema')
    <meta property="og:title" content="{{ $articleTitle }}">
    @if($answer !== '' && preg_match('/[?؟？]$/u', trim($articleHeading)))
        @php
            $faq = [
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => [[
                    '@type' => 'Question', 'name' => $articleHeading,
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer],
                ]],
            ];
        @endphp
        <script type="application/ld+json">{!! \Illuminate\Support\Js::encode($faq) !!}</script>
    @endif
@endsection
@section('help_content')
<div class="help-article">
    <nav class="help-breadcrumb" aria-label="{{ __('ui.help.breadcrumb') }}">
        <a href="{{ \App\Services\InterfaceLinks::route('help.index') }}">{{ __('ui.help.title') }}</a>
        <span aria-hidden="true">/</span>
        <a href="{{ \App\Services\InterfaceLinks::route('help.topic', $topic) }}">{{ $topic->title }}</a>
    </nav>
    <article lang="{{ app(\App\Services\HelpContent::class)->articleLocale($article) }}">
        <h1 class="sh-heading">{{ $articleHeading }}</h1>
        <p class="sh-text-muted">{{ __('ui.help.updated', ['date' => \App\Services\InterfaceFormat::date($article->updated_at, 'F Y')]) }}</p>
        @if($expiryPending)
            <p class="sh-text-muted">{{ __('ui.help.expiry_pending') }}</p>
        @endif
        <div class="help-body">{!! $body !!}</div>
        @if($article->slug === 'file-retention')
            <p>{{ __('ui.help.showcase_retention', ['days' => \App\Services\FileRetention::MINIMUM_SHOWCASE_GRACE_DAYS]) }}</p>
        @endif
    </article>
    <section id="helpful">
        <h2 class="sh-heading--sm">{{ __('ui.help.helpful') }}</h2>
        @if($vote === null)
            <form method="post" action="{{ \App\Services\InterfaceLinks::route('help.vote', [$topic, $article->slug]) }}" class="help-links">
                @csrf
                <button class="sh-btn sh-btn--ghost" name="helpful" value="1">{{ __('ui.help.yes') }}</button>
                <button class="sh-btn sh-btn--ghost" name="helpful" value="0">{{ __('ui.help.no') }}</button>
            </form>
        @else
            <p role="status">{{ __('ui.help.vote_saved') }}</p>
            @if(! $vote)
                @if($helperEnabled) @include('pages.help.helper-card') @endif
                <a href="{{ \App\Services\InterfaceLinks::route('support') }}">{{ __('ui.help.contact') }}</a>
            @endif
        @endif
    </section>
    @if($related->isNotEmpty())
        <section>
            <h2 class="sh-heading--sm">{{ __('ui.help.related') }}</h2>
            @include('pages.help.list', ['items' => $related])
        </section>
    @endif
    @include('pages.help.contact')
</div>
@endsection
