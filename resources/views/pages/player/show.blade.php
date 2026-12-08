@extends('layouts.public')
@section('title', __('seo.title_formats.title_shrang', ['title' => $clip->public_display_title]))
@section('head_extra')
<link rel="stylesheet" href="{{ asset('css/studio.css') }}?v={{ filemtime(public_path('css/studio.css')) }}">
<script src="{{ asset('js/song-studio.js') }}?v={{ filemtime(public_path('js/song-studio.js')) }}" defer></script>
<x-og-meta
    :title="__('seo.title_formats.title_shrang', ['title' => $clip->public_display_title])"
    :description="$clip->lyrics_public ? Str::limit(preg_replace('/\s+/u', ' ', trim($clip->lyrics_input ?? '')), 160) : ''"
    :imageUrl="$ogImageUrl ?? ''"
    :pageUrl="\App\Services\InterfaceLinks::route('player.show', $clip->slug)"
/>
@endsection
@section('content')
<div class="sh-page-wrap song-studio" data-song-page>

    <a href="{{ \App\Services\InterfaceLinks::route('discover') }}" class="player-back-link">{{ \App\Services\InterfaceFormat::navigationArrow(false) }} {{ __('ui.player.back_to_discover') }}</a>

    {{-- Reel / Cover --}}
    @php
        $langNames = app(\App\Services\LanguageService::class)->generationLanguages();
        $langLabel = $langNames[$clip->language === 'fa' ? 'fa_af' : $clip->language]['english'] ?? strtoupper($clip->language);
    @endphp
    <div class="song-studio-grid">

    @include('pages.studio.partials.player')

    <div class="sh-card player-card">
        <div class="sh-card__body">
            <div class="player-info-head">
                <h1 class="player-info-head__title{{ ($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'ar'], true)) ? ' sh-song-text' : '' }}"@if(($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'ar'], true))) lang="{{ str_replace('_', '-', $clip->language) }}"@endif dir="auto">{{ $clip->public_display_title }}</h1>
            </div>

            {{-- Metadata --}}
            <div class="player-meta-row">
                <span>{{ $langLabel }}</span>
                <span>{{ $clip->type === 'bed_music' ? __('ui.player.background_music') : __('ui.player.song') }}</span>
                <span>{{ $clip->created_at ? \App\Services\InterfaceFormat::date($clip->created_at, 'M j, Y') : '' }}</span>
            </div>

            {{-- Like --}}
            <div class="player-like-row">
                <button type="button"
                        class="sh-btn sh-btn--sm {{ $liked ? 'sh-btn--primary' : 'sh-btn--ghost' }} player-like-btn"
                        data-slug="{{ $clip->slug }}"
                        data-liked="{{ $liked ? '1' : '0' }}">
                    <span class="like-icon">♥</span>
                    <span class="like-label">{{ __('ui.player.like') }}</span>
                    <span class="like-count">{{ \App\Services\InterfaceFormat::number($likeCount ?? 0) }}</span>
                </button>
            </div>

            {{-- Download row (primary actions) --}}
            @if($clip->allow_download)
            <div class="player-actions player-actions--downloads">
                @if($reelDownloadUrl)
                    <a href="{{ $reelDownloadUrl }}" download class="sh-btn sh-btn--primary">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        {{ __('ui.player.download_reel') }}
                    </a>
                    @if($downloadUrl)
                    <a href="{{ $downloadUrl }}" download class="sh-btn sh-btn--ghost">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        {{ __('ui.player.download_mp3') }}
                    </a>
                    @endif
                @elseif($downloadUrl)
                    <a href="{{ $downloadUrl }}" download class="sh-btn sh-btn--primary">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        {{ __('ui.player.download_mp3') }}
                    </a>
                @endif
            </div>

            @endif

            @auth
                @if(auth()->id() !== $clip->user_id)
                    <details class="player-share-box player-share-box--collapsible">
                        <summary class="player-share-box__summary">{{ __('ui.player_text_labels.report') }}</summary>
                        <form method="POST" action="{{ route('clips.report', $clip->slug) }}" style="margin-top:0.75rem;">
                            @csrf
                            <div class="sh-field">
                                <label class="sh-label" for="report-reason">{{ __('ui.credits.table_reason') }}</label>
                                <select data-shrang-select hidden tabindex="-1" aria-hidden="true" id="report-reason" name="reason" class="sh-input" required>
                                    <option value="">{{ __('ui.player_text_labels.select_a_reason') }}</option>
                                    <option value="spam">{{ __('ui.player_text_labels.spam') }}</option>
                                    <option value="abuse_harmful">{{ __('ui.player_text_labels.abuse_or_harmful_content') }}</option>
                                    <option value="copyright_ownership">{{ __('ui.player_text_labels.copyright_or_ownership') }}</option>
                                    <option value="other">{{ __('ui.player_text_labels.other') }}</option>
                                </select>
                            </div>
                            <div class="sh-field">
                                <label class="sh-label" for="report-details">{{ __('ui.player_text_labels.details') }}</label>
                                <textarea id="report-details" name="details" class="sh-input" maxlength="1000" rows="3"></textarea>
                            </div>
                            <button type="submit" class="sh-btn sh-btn--ghost sh-btn--sm">{{ __('ui.player_text_labels.submit_report') }}</button>
                        </form>
                    </details>
                @endif
            @endauth

            {{-- Shrang brand mark --}}
            <div class="player-brand-mark">
                <span class="player-brand-mark__label">{{ __('ui.player.made_with') }}</span>
                <a href="/" class="player-brand-mark__logo">
                    <span class="player-brand-mark__logo-en">{{ __('ui.home.brand') }}</span>
                </a>
            </div>
        </div>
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
            <div class="studio-lyrics {{ $clip->script_direction === 'rtl' ? 'studio-lyrics--rtl' : 'studio-lyrics--ltr' }}{{ ($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'ar'], true)) ? ' sh-song-text' : '' }}"@if(($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'ar'], true))) lang="{{ str_replace('_', '-', $clip->language) }}"@endif dir="{{ $clip->script_direction }}">{{ $clip->lyrics_input }}</div>
        </div>
    </div>
    @endif


    {{-- Visitor CTA --}}
    <div class="player-cta">
        <div class="player-cta__text">
            <strong>{{ __('ui.player.create_own_heading') }}</strong>
            <span>{{ __('ui.player.create_own_sub') }}</span>
        </div>
        <a href="{{ route('create') }}" class="sh-btn sh-btn--primary">
            {{ __('ui.player.start_creating') }}
        </a>
    </div>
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
                btn.classList.toggle('sh-btn--primary');
                btn.classList.toggle('sh-btn--ghost');
                btn.querySelector('.like-count').textContent = Number(data.count || 0).toLocaleString();
            }
        });
    });
});
</script>
@endsection
