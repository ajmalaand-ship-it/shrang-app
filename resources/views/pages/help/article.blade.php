@extends('pages.help.layout')
@section('title', app(\App\Services\HelpContent::class)->articleTitle($article).' | Shrang')
@section('help_content')
<div class="help-article">
    <nav class="help-breadcrumb" aria-label="{{ __('help.breadcrumb') }}">
        <a href="{{ route('help.index') }}">{{ __('help.title') }}</a>
        <span aria-hidden="true">/</span>
        <a href="{{ route('help.topic', $topic) }}">{{ $topic->title }}</a>
    </nav>
    <article lang="{{ $article->locale }}" dir="auto">
        <h1 class="sh-heading">{{ app(\App\Services\HelpContent::class)->articleTitle($article) }}</h1>
        <p class="sh-text-muted">{{ __('help.updated', ['date' => $article->updated_at->translatedFormat('F Y')]) }}</p>
        @if($expiryPending)
            <p class="sh-text-muted">{{ __('help.expiry_pending') }}</p>
        @endif
        <div class="help-body">{!! $body !!}</div>
    </article>
    <section id="helpful">
        <h2 class="sh-heading--sm">{{ __('help.helpful') }}</h2>
        @if($vote === null)
            <form method="post" action="{{ route('help.vote', [$topic, $article->slug]) }}" class="help-links">
                @csrf
                <button class="sh-btn sh-btn--ghost" name="helpful" value="1">{{ __('help.yes') }}</button>
                <button class="sh-btn sh-btn--ghost" name="helpful" value="0">{{ __('help.no') }}</button>
            </form>
        @else
            <p role="status">{{ __('help.vote_saved') }}</p>
            @if(! $vote)
                @if($helperEnabled) @include('pages.help.helper-card') @endif
                <a href="{{ route('support') }}">{{ __('help.contact') }}</a>
            @endif
        @endif
    </section>
    @if($related->isNotEmpty())
        <section>
            <h2 class="sh-heading--sm">{{ __('help.related') }}</h2>
            @include('pages.help.list', ['items' => $related])
        </section>
    @endif
    @include('pages.help.contact')
</div>
@endsection
