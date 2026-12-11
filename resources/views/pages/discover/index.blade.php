@extends('layouts.public')
@section('title', __('seo.discover_text_labels.title'))
@section('content')
@php
    $fixedLanguage ??= null;
@endphp
<div class="sh-page-wrap sh-page-wrap--wide">

    <div class="discover-header discover-header--polished">
        <div class="discover-header__copy">
            <div class="discover-kicker">{{ __('ui.discover.community_label') }}</div>
            <h1 class="sh-heading discover-title">{{ __('ui.discover.heading') }}</h1>
            <p class="sh-text-muted discover-subtitle">{{ __('ui.discover.sub') }}</p>
        </div>

    </div>

    @if($fixedLanguage)
        <p class="discover-language-lock">
            <span class="sh-badge sh-badge--lang">{{ $songLanguages[$fixedLanguage]['english'] }}</span>
            <a href="{{ route('discover') }}" data-discover-all-languages>{{ __('ui.discover.lang_all') }}</a>
        </p>
    @endif

    {{-- Filters --}}
    <div class="discover-filter-shell">
        <button type="button"
                class="discover-filter-toggle"
                aria-expanded="false"
                aria-controls="discoverFilters">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M4 6h16M7 12h10M10 18h4"/>
            </svg>
            <span>{{ __('ui.discover.filters_button') }}</span>
        </button>

        <form method="GET" action="{{ \App\Services\InterfaceLinks::route('discover') }}" class="discover-filters" id="discoverFilters">
        <div class="discover-filters__row">
            <input type="search" class="sh-input" name="q" maxlength="120" value="{{ $filters['search'] ?? '' }}"
                aria-label="{{ __('admin_song.search_label') }}" placeholder="{{ __('admin_song.search_label') }}">
            <button type="submit" class="sh-btn sh-btn--sm sh-btn--primary">{{ __('admin_song.search') }}</button>
            <select data-shrang-select hidden tabindex="-1" aria-hidden="true" name="sort" @if(\Illuminate\Support\Facades\Lang::hasForLocale('filters.sort', app()->getLocale())) aria-label="{{ __('filters.sort') }}" @endif class="sh-select discover-filters__select" onchange="this.form.submit()">
                <option value="featured" {{ ($filters['sort'] ?? '') === 'featured' ? 'selected' : '' }}>{{ __('ui.discover.sort_featured') }}</option>
                <option value="latest" {{ ($filters['sort'] ?? '') === 'latest' ? 'selected' : '' }}>{{ __('ui.discover.sort_latest') }}</option>
                <option value="liked" {{ ($filters['sort'] ?? '') === 'liked' ? 'selected' : '' }}>{{ __('ui.discover.sort_liked') }}</option>
                <option value="played" {{ ($filters['sort'] ?? '') === 'played' ? 'selected' : '' }}>{{ __('ui.discover.sort_played') }}</option>
                <option value="downloaded" {{ ($filters['sort'] ?? '') === 'downloaded' ? 'selected' : '' }}>{{ __('ui.discover.sort_downloaded') }}</option>
            </select>
            @unless($fixedLanguage)
            <select data-shrang-select hidden tabindex="-1" aria-hidden="true" name="type" @if(\Illuminate\Support\Facades\Lang::hasForLocale('filters.sort', app()->getLocale())) aria-label="{{ __('filters.type') }}" @endif class="sh-select discover-filters__select" onchange="this.form.submit()">
                <option value="" {{ empty($filters['type']) ? 'selected' : '' }}>{{ __('ui.discover.type_all') }}</option>
                <option value="song" {{ ($filters['type'] ?? '') === 'song' ? 'selected' : '' }}>{{ __('ui.discover.type_songs') }}</option>
                <option value="bed" {{ ($filters['type'] ?? '') === 'bed' ? 'selected' : '' }}>{{ __('ui.discover.type_bed') }}</option>
            </select>
            <select data-shrang-select hidden tabindex="-1" aria-hidden="true" name="lang" @if(\Illuminate\Support\Facades\Lang::hasForLocale('filters.sort', app()->getLocale())) aria-label="{{ __('filters.lang') }}" @endif class="sh-select discover-filters__select" onchange="this.form.submit()">
                <option value="" {{ empty($filters['language']) ? 'selected' : '' }}>{{ __('ui.discover.lang_all') }}</option>
                @foreach($songLanguages as $code => $language)
                    <option value="{{ $code }}" @selected(($filters['language'] ?? '') === $code)>{{ $language['english'] }}</option>
                @endforeach
            </select>
            @endunless
        </div>
    </form>
    </div>

    <div class="discover-result-count">
        {{ \App\Services\ArabicCount::choice('ui.discover.result_count', $clips->total(), ['count' => $clips->total()]) }}
        @if(count(array_filter($filters)) > 0)
            <span>· {{ \App\Services\ArabicCount::choice('ui.discover.filter_count', count(array_filter($filters)), ['count' => count(array_filter($filters))]) }}</span>
        @endif
    </div>

    {{-- Clips grid --}}
    @if($clips->isEmpty())
        <div class="sh-card" style="text-align:center;padding:4rem 2rem;">
            <p class="sh-text-muted">{{ $fixedLanguage && empty($filters['search']) ? __('showcase_public.empty') : __('ui.discover.no_clips') }}</p>
            @if($fixedLanguage)
                <a href="{{ route('discover') }}">{{ __('ui.discover.lang_all') }}</a>
            @endif
        </div>
    @else
        <div class="discover-grid">
            @foreach($clips as $clip)
            @php
                $cover = $clip->mediaAssets()->where('type','cover_image')->where('is_primary',true)->where('lifecycle_status','ready')->first();
                $audio = $clip->mediaAssets()->whereIn('type',['song_audio','bed_audio'])->where('is_primary',true)->where('lifecycle_status','ready')->first();
                $reel  = $clip->mediaAssets()->where('type','reel_video')->where('is_primary',true)->where('lifecycle_status','ready')->first();
                $liked = in_array($clip->id, $likedIds);
                $type  = $audio?->type === 'bed_audio' ? __('ui.product.background_music') : __('ui.media_display.song');
            @endphp
            <div class="discover-card {{ !$cover ? 'discover-card--no-cover' : '' }} {{ $reel ? 'discover-card--has-reel' : '' }}"
                 data-slug="{{ $clip->slug }}"
                 data-song-language="{{ $clip->language }}"
                 data-url="{{ \App\Services\InterfaceLinks::route('player.show', $clip->slug) }}"
                 role="link"
                 tabindex="0">

                {{-- Cover --}}
                <div class="discover-card__cover">
                    @if($cover)
                        <img src="{{ $cover->delivery_url }}" alt="{{ $clip->public_display_title }}" class="discover-card__cover-img">
                    @endif

                    @if($reel)
                        <video class="discover-card__cover-reel" src="{{ $reel->delivery_url }}" muted loop playsinline preload="metadata" @if($cover) poster="{{ $cover->delivery_url }}" @endif></video>
                        <span class="discover-card__media-badge">{{ __('ui.player.badge_reel') }}</span>
                    @elseif(!$cover)
                        <div class="discover-card__cover-placeholder">
                            <span class="discover-card__cover-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" width="40" height="40"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg></span>
                        </div>
                    @endif

                    <div class="discover-card__cover-overlay"></div>
                    <span class="discover-card__play-btn" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
                    </span>
                </div>

                {{-- Info --}}
                <div class="discover-card__body">
                    @php $langNames = ['ps'=>__('ui.progress.languages.ps'), 'fa_af'=>__('ui.progress.languages.fa_af'), 'fa_ir'=>__('ui.progress.languages.fa_ir'), 'fa'=>__('ui.progress.languages.fa_af'), 'ur'=>__('ui.progress.languages.ur'), 'ar'=>__('ui.progress.languages.ar'), 'hi'=>__('ui.progress.languages.hi'), 'en'=>__('ui.progress.languages.en')]; @endphp
                    <div class="discover-card__title{{ ($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true)) ? ' sh-song-text' : '' }}"@if(($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true))) lang="{{ str_replace('_', '-', $clip->language) }}"@endif dir="{{ $clip->script_direction ?? 'auto' }}">{{ $clip->public_display_title }}</div>
                    <div class="discover-card__meta-tags">
                        <span>{{ $langNames[$clip->language] ?? (\Illuminate\Support\Facades\Lang::hasForLocale('filters.sort', app()->getLocale()) ? ($songLanguages[$clip->language]['english'] ?? strtoupper($clip->language)) : strtoupper($clip->language)) }}</span>
                        <span>{{ $type }}</span>
                        @if($clip->is_pinned) <span>{{ __('ui.discover.featured_badge') }}</span> @endif
                        <button class="discover-like-chip {{ $liked ? 'is-liked' : '' }} discover-like-btn"
                                data-slug="{{ $clip->slug }}"
                                data-liked="{{ $liked ? '1' : '0' }}">
                            ♥ <span class="like-count">{{ \App\Services\InterfaceFormat::number($clip->like_count ?? 0) }}</span>
                        </button>
                    </div>
                    @if($clip->lyrics_public && $clip->lyrics_input)
                        <div class="discover-card__excerpt {{ $clip->script_direction === 'rtl' ? 'sh-script-rtl' : '' }}{{ ($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true)) ? ' sh-song-text' : '' }}"@if(($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true))) lang="{{ str_replace('_', '-', $clip->language) }}"@endif dir="{{ $clip->script_direction }}">
                            {{ Str::limit($clip->lyrics_input, 80) }}
                        </div>
                    @endif


                </div>
            </div>
            @endforeach
        </div>
        <div style="margin-top:2rem;">{{ $clips->links() }}</div>

        <div class="discover-cta-strip">
            <div>
                <strong>{{ __('ui.discover.cta_heading') }}</strong>
                <span>{{ __('ui.discover.cta_sub') }}</span>
            </div>
            <a href="{{ \App\Services\InterfaceLinks::route('create') }}" class="sh-btn sh-btn--primary">{{ __('ui.discover.cta_button') }}</a>
        </div>
    @endif
</div>

@endsection

@section('page_js')
<script>
const csrfToken = document.querySelector('meta[name=csrf-token]').content;

document.querySelectorAll('.discover-card').forEach(card => {
    card.addEventListener('click', function(e) {
        if (e.target.closest('button, a')) return;
        window.location.href = this.dataset.url;
    });

    card.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' || e.key === ' ') {
            if (e.target.closest('button, a')) return;
            e.preventDefault();
            window.location.href = this.dataset.url;
        }
    });
});

document.querySelectorAll('.discover-like-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const slug = this.dataset.slug;
        const liked = this.dataset.liked === '1';
        const url = liked ? '/discover/' + slug + '/unlike' : '/discover/' + slug + '/like';
        fetch(url, {method:'POST', headers:{'X-CSRF-TOKEN':csrfToken,'Accept':'application/json'}})
        .then(r => r.json())
        .then(data => {
            if (data.ok !== false) {
                this.dataset.liked = liked ? '0' : '1';
                this.classList.toggle('sh-btn--primary');
                this.classList.toggle('sh-btn--ghost');
                this.querySelector('.like-count').textContent = data.count.toLocaleString();
            }
        });
    });
});

// ── Mobile Discover filter panel ───────────────────────────────
(function() {
    var shell = document.querySelector('.discover-filter-shell');
    var toggle = document.querySelector('.discover-filter-toggle');
    if (!shell || !toggle) return;

    toggle.addEventListener('click', function() {
        var isOpen = shell.classList.toggle('is-open');
        toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });
})();

// ── Reel preview on Discover cards: hover desktop, in-view mobile ──
(function() {
    var reels = document.querySelectorAll('.discover-card__cover-reel');
    if (!reels.length) return;

    reels.forEach(function(video) {
        var card = video.closest('.discover-card');
        if (!card) return;

        card.addEventListener('mouseenter', function() {
            card.classList.add('is-reel-visible');
            var p = video.play();
            if (p && p.catch) p.catch(function(){});
        });

        card.addEventListener('mouseleave', function() {
            card.classList.remove('is-reel-visible');
            video.pause();
            video.currentTime = 0;
        });
    });

    if ('IntersectionObserver' in window) {
        var observer = new IntersectionObserver(function(entries) {
            entries.forEach(function(entry) {
                var video = entry.target;
                var card = video.closest('.discover-card');
                if (!card) return;

                if (entry.isIntersecting && window.matchMedia('(max-width: 760px)').matches) {
                    card.classList.add('is-reel-visible');
                    var p = video.play();
                    if (p && p.catch) p.catch(function(){});
                } else if (!entry.isIntersecting) {
                    card.classList.remove('is-reel-visible');
                    video.pause();
                    video.currentTime = 0;
                }
            });
        }, { threshold: 0.65 });

        reels.forEach(function(video) {
            observer.observe(video);
        });
    }
})();
</script>
@endsection
