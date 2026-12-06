@extends('pages.help.layout')
@section('title', __('help.title').' | Shrang')
@section('help_content')
<h1 class="sh-heading">{{ __('help.heading') }}</h1>
<form action="{{ route('help.index') }}" method="get" role="search" class="help-search">
    <input class="sh-input" type="search" name="q" value="{{ $query }}" maxlength="120" aria-label="{{ __('help.search') }}" placeholder="{{ __('help.search') }}">
    <button class="sh-btn sh-btn--primary" type="submit">{{ __('help.search_button') }}</button>
</form>
@if($query !== '')
    <section>
        <h2 class="sh-heading--sm">{{ __('help.search_results', ['query' => $query]) }}</h2>
        @if($articles->isEmpty())
            <p class="sh-text-muted">{{ __('help.no_results') }}</p>
        @else
            @include('pages.help.list', ['items' => $articles])
            {{ $articles->links() }}
        @endif
    </section>
@else
    <div class="help-links">
        @foreach(\App\Services\HelpContent::QUICK_LINKS as $slug)
            @if($quick->has($slug))
                <a class="sh-btn sh-btn--ghost" href="{{ $quick[$slug]->publicUrl() }}">{{ __('help.quick.'.$slug) }}</a>
            @endif
        @endforeach
    </div>
    <section>
        <h2 class="sh-heading--sm">{{ __('help.browse') }}</h2>
        <div class="help-grid">
            @foreach($topics as $topic)
                <a class="sh-card help-card" href="{{ route('help.topic', $topic) }}">
                    <strong>{{ $topic->title }}</strong>
                    <span class="sh-text-muted">{{ $topic->short_text }}</span>
                    <small class="sh-text-muted">{{ trans_choice('help.article_count', $topic->articles_count) }}</small>
                </a>
            @endforeach
        </div>
    </section>
    @if($popular->isNotEmpty())
        <section>
            <h2 class="sh-heading--sm">{{ __('help.popular') }}</h2>
            @include('pages.help.list', ['items' => $popular])
        </section>
    @endif
    <section class="sh-card help-panel">
        <h2 class="sh-heading--sm">{{ __('help.error_heading') }}</h2>
        <ul class="help-list">
        @foreach(\App\Services\HelpContent::COMMON_ERRORS as $key)
            <li><a href="{{ route('help.error', $key) }}">{{ __('help.common_errors.'.$key) }}</a></li>
        @endforeach
        </ul>
        <a href="{{ route('help.topic', 'fixing-problems') }}">{{ __('help.all_errors') }}</a>
    </section>
@endif
@if($helperEnabled && $query === '')
    @include('pages.help.helper-card')
@endif
@include('pages.help.contact')
@endsection
