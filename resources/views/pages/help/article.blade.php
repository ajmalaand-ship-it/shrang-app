@extends('pages.help.layout')
@php $regionalHeading = \Illuminate\Support\Facades\Lang::get('seo.headings', fallback: false)[$article->slug] ?? null; @endphp
@section('title', __('seo.title_formats.title_shrang_2', ['title' => app(\App\Services\HelpContent::class)->articleTitle($article)]))
@section('help_content')
<div class="help-article">
    <nav class="help-breadcrumb" aria-label="{{ __('ui.help.breadcrumb') }}">
        <a href="{{ \App\Services\InterfaceLinks::route('help.index') }}">{{ __('ui.help.title') }}</a>
        <span aria-hidden="true">/</span>
        <a href="{{ \App\Services\InterfaceLinks::route('help.topic', $topic) }}">{{ $topic->title }}</a>
    </nav>
    <article lang="{{ app(\App\Services\HelpContent::class)->articleLocale($article) }}">
        <h1 class="sh-heading">{{ $regionalHeading ?? app(\App\Services\HelpContent::class)->articleTitle($article) }}</h1>
        <p class="sh-text-muted">{{ __('ui.help.updated', ['date' => \App\Services\InterfaceFormat::date($article->updated_at, 'F Y')]) }}</p>
        @if($expiryPending)
            <p class="sh-text-muted">{{ __('ui.help.expiry_pending') }}</p>
        @endif
        <div class="help-body">{!! $body !!}</div>
        @if(in_array($article->slug, ['free-credits', 'song-lengths'], true))
            @php($plan = app(\App\Services\AdminSettingsService::class))
            @if(auth()->check() ? ! $plan->canMakeFullSong(auth()->user()) : ! $plan->get(\App\Services\AdminSettingsService::FREE_FULL_SONGS, false))
                <p>{{ __('checkout.unlock_full') }}</p>
            @endif
        @endif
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
