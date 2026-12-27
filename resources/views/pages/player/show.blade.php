@extends('layouts.public')
@section('title', $songTitle)
@section('head_extra')
@include('pages.studio.partials.actions-assets')
@if($recording ?? null)
<script type="application/ld+json">{!! \Illuminate\Support\Js::encode($recording) !!}</script>
<script type="application/ld+json">{!! \Illuminate\Support\Js::encode($breadcrumbs) !!}</script>
@endif
<link rel="stylesheet" href="{{ asset('css/studio.css') }}?v={{ filemtime(public_path('css/studio.css')) }}">
<script src="{{ asset('js/song-studio.js') }}?v={{ filemtime(public_path('js/song-studio.js')) }}" defer></script>
<x-og-meta
    :title="__('seo.title_formats.title_shrang', ['title' => $clip->public_display_title])"
    :description="$clip->lyrics_public ? Str::limit(preg_replace('/\s+/u', ' ', trim($clip->lyrics_input ?? '')), 160) : ''"
    :imageUrl="$ogImageUrl ?? ''"
    :pageUrl="$playerCanonical"
/>
@endsection
@section('content')
<div class="sh-page-wrap song-studio public-song" data-song-page>
    <div class="studio-context">
        @php $mine = auth()->check() && auth()->id() === $clip->user_id; @endphp
        <a class="studio-context__back song-back" data-song-back href="{{ $mine ? \App\Services\InterfaceLinks::route('studio.show', $clip) : \App\Services\InterfaceLinks::route('discover') }}">
            @include('pages.studio.partials.icon', ['icon' => 'back']) <span>{{ __($mine ? 'workspace.back' : 'ui.player.back_to_discover') }}</span>
        </a>
    </div>

    <div class="song-studio-grid">
        @include('pages.studio.partials.studio-player', ['publicPlayer' => true])

        <div class="public-song__details">
            <div class="song-studio-identity">
                <h1 class="studio-hero__title sh-song-text" lang="{{ str_replace('_', '-', $clip->language) }}" dir="auto">{{ $clip->public_display_title }}</h1>
            </div>

            <ul class="studio-detail-labels">
                <li>{{ $langLabel }}</li>
                @if($clip->type === 'bed_music')
                    <li>{{ __('ui.player.background_music') }}</li>
                @endif
                @if($durationLabel)
                    <li>{{ $durationLabel }}</li>
                @endif
                @if($songStyle)
                    <li><a href="{{ \App\Services\StyleGuide::songUrl($clip, $style) }}">{{ $songStyle }}</a></li>
                @endif
                @if($songVoice)
                    <li>{{ $songVoice }}</li>
                @endif
                @if($clip->created_at)
                    <li><time datetime="{{ $clip->created_at->toDateString() }}">{{ \App\Services\InterfaceFormat::date($clip->created_at, 'M j, Y') }}</time></li>
                @endif
            </ul>

            <div class="player-like-row">
                <button type="button"
                        class="sh-btn sh-btn--sm {{ $liked ? 'sh-btn--primary' : 'sh-btn--ghost' }} player-like-btn"
                        data-slug="{{ $clip->slug }}"
                        data-liked="{{ $liked ? '1' : '0' }}"
                        aria-pressed="{{ $liked ? 'true' : 'false' }}">
                    <span class="like-icon" aria-hidden="true">♥</span>
                    <span class="like-label">{{ __('ui.player.like') }}</span>
                    <span class="like-count">{{ \App\Services\InterfaceFormat::number($likeCount ?? 0) }}</span>
                </button>
            </div>

            @if($reelDownloadUrl || $downloadUrl)
                <div class="song-studio-actions">
                    @if($reelUrl && $reelDownloadUrl)
                        <a href="{{ $reelDownloadUrl }}" download class="sh-btn sh-btn--primary">
                            @include('pages.studio.partials.icon', ['icon' => 'download'])
                            {{ __('ui.player.download_reel') }}
                        </a>
                    @endif
                    @if($downloadUrl)
                        <a href="{{ $downloadUrl }}" download class="sh-btn sh-btn--ghost">
                            @include('pages.studio.partials.icon', ['icon' => 'download'])
                            {{ __('ui.player.download_mp3') }}
                        </a>
                    @endif
                </div>
            @endif

            <section class="player-cta" aria-labelledby="public-song-create">
                <h2 id="public-song-create">{{ __('ui.player.create_own_heading') }}</h2>
                <a data-song-create href="{{ \App\Services\InterfaceLinks::route('create', ['lang' => $language], locale: \App\Services\InterfaceLinks::playerLocale($clip)) }}" class="sh-btn sh-btn--primary">
                    {{ __('search.create') }}
                </a>
            </section>

            <div class="player-brand-mark">
                <span class="player-brand-mark__label">{{ __('publication.made') }}</span>
                <a href="{{ \App\Services\InterfaceLinks::route('home') }}" class="player-brand-mark__logo">
                    <span class="player-brand-mark__logo-en">{{ __('ui.home.brand') }}</span>
                </a>
            </div>

                @if(auth()->id() !== $clip->user_id)
                    <details class="player-share-box player-share-box--collapsible">
                        <summary class="player-share-box__summary">{{ __('ui.player_text_labels.report') }}</summary>
                        <form method="POST" action="{{ route('clips.report', $clip->slug) }}" style="margin-top:0.75rem;">
                            @csrf
                            <div class="sh-field">
                                <label class="sh-label" for="report-reason">{{ __('ui.credits.table_reason') }}</label>
                                <select data-shrang-select hidden tabindex="-1" aria-hidden="true" id="report-reason" name="reason" class="sh-input" required>
                                    <option value="">{{ __('ui.player_text_labels.select_a_reason') }}</option>
                                    <option value="personal_information">{{ __('publication.personal') }}</option>
                                    <option value="abuse_harmful">{{ __('publication.offensive') }}</option>
                                    <option value="copyright_ownership">{{ __('ui.player_text_labels.copyright_or_ownership') }}</option>
                                    <option value="other">{{ __('ui.player_text_labels.other') }}</option>
                                </select>
                            </div>
                            <div class="sh-field">
                                <label class="sh-label" for="report-details">{{ __('publication.note') }}</label>
                                <textarea id="report-details" name="details" class="sh-input" maxlength="1000" rows="3"></textarea>
                            </div>
                            <button type="submit" class="sh-btn sh-btn--ghost sh-btn--sm">{{ __('ui.player_text_labels.submit_report') }}</button>
                        </form>
                    </details>
                @endif

        </div>
    </div>

    {{-- Lyrics --}}
    @if($clip->lyrics_public && $clip->lyrics_input && $audioUrl)
    <div class="sh-card player-lyrics-card">
        <div class="sh-card__header player-lyrics-card__header">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="18" height="18"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
            <span>{{ $clip->script_direction === 'rtl' ? __('ui.player.lyrics_poem') : __('ui.player.lyrics_heading') }}</span>
        </div>
        <div class="sh-card__body">
            <div class="studio-lyrics {{ $clip->script_direction === 'rtl' ? 'studio-lyrics--rtl' : 'studio-lyrics--ltr' }}{{ ($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true)) ? ' sh-song-text' : '' }}"@if(($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true))) lang="{{ str_replace('_', '-', $clip->language) }}"@endif dir="{{ $clip->script_direction }}">{{ $clip->lyrics_input }}</div>
        </div>
    </div>
    @endif

    @include('components.song-links', ['songs' => $songLinks, 'heading' => __('search.related')])
</div>
@endsection
@section('page_js')
<script>
document.querySelectorAll('.player-like-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        var slug = this.dataset.slug;
        var liked = this.dataset.liked === '1';
        var url = liked ? '/discover/' + slug + '/unlike' : '/discover/' + slug + '/like';
        var csrf = document.querySelector('meta[name=csrf-token]').content;

        fetch(url, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json'
            }
        })
        .then(function(response) { return response.json(); })
        .then(function(data) {
            if (data.ok !== false) {
                btn.dataset.liked = liked ? '0' : '1';
                btn.setAttribute('aria-pressed', liked ? 'false' : 'true');
                btn.classList.toggle('sh-btn--primary');
                btn.classList.toggle('sh-btn--ghost');
                btn.querySelector('.like-count').textContent = Number(data.count || 0).toLocaleString();
            }
        });
    });
});
</script>
@endsection
