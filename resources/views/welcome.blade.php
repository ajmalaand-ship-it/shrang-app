@extends('layouts.public')

@section('title', __('ui.home.meta_title'))

@section('content')

@if(session('success') === 'Your account has been deleted.')
    <div style="max-width: 1200px; margin: 24px auto 0; padding: 0 24px;">
        <div class="sh-notice sh-notice--success" role="status">{{ session('success') }}</div>
    </div>
@endif

{{-- HERO --}}
@php
    $heroClip = App\Models\Clip::join('clip_features', 'clips.id', '=', 'clip_features.clip_id')
        ->leftJoin('clip_stats', 'clips.id', '=', 'clip_stats.clip_id')
        ->where('clips.visibility', 'public')
        ->where('clips.moderation_status', 'active')
        ->where('clips.status', 'ready')
        ->where('clip_features.is_blocked', false)
        ->orderByDesc('clip_features.is_pinned')
        ->orderByDesc('clip_features.featured_at')
        ->first(['clips.*', 'clip_stats.like_count']);
    $heroCover = $heroClip?->mediaAssets()->where('type','cover_image')->where('is_primary',true)->where('lifecycle_status','ready')->first();
    $heroReel  = $heroClip?->mediaAssets()->where('type','reel_video')->where('is_primary',true)->where('lifecycle_status','ready')->first();
    $freeBonus = $pricing['free_tier_bonus'];
    $heroLangNames = ["ps"=>"Pashto","fa_af"=>"Dari","fa_ir"=>"Farsi","fa"=>"Dari","ur"=>"Urdu","ar"=>"Arabic","hi"=>"Hindi","en"=>"English"];
@endphp
<section class="home-hero {{ $heroClip ? 'home-hero--split' : '' }}">
    <div class="home-hero__inner">
        <div class="home-hero__text">
            <div class="home-hero__waveform">
                @for($i = 0; $i < 40; $i++)
                    <div class="home-hero__bar" style="animation-delay: {{ $i * 0.05 }}s; height: {{ rand(20, 100) }}%"></div>
                @endfor
            </div>
            <h1 class="home-hero__headline-en">{{ __('ui.home.hero_headline') }}</h1>
            <p class="home-hero__sub">{{ __('ui.home.hero_sub') }}</p>
            <div class="home-hero__actions">
                @auth
                    <a href="{{ route('create') }}" class="sh-btn sh-btn--primary home-hero__cta">{{ __('ui.home.hero_cta_auth') }}</a>
                    <a href="{{ route('dashboard') }}" class="home-hero__ghost home-hero__ghost--mobile-hide">{{ __('ui.home.hero_my_clips') }}</a>
                @else
                    <a href="{{ route('register') }}" class="sh-btn sh-btn--primary home-hero__cta">{{ __('ui.home.hero_cta_guest', ['count' => $freeBonus]) }}</a>
                    <a href="#how-it-works" class="home-hero__ghost">{{ __('ui.home.hero_see_how') }}</a>
                @endauth
            </div>
            @guest
                <p class="home-hero__login">{{ __('ui.home.hero_login_prompt') }} <a href="{{ route('login') }}">{{ __('ui.nav.login') }}</a></p>
            @endguest
        </div>
        @if($heroClip)
        <div class="home-hero__showcase">
            <a href="{{ route('player.show', $heroClip->slug) }}" class="home-hero__card">
                <div class="home-hero__card-media">
                    @if($heroReel)
                        <video id="hero-reel" class="home-hero__card-video" src="{{ $heroReel->delivery_url }}" autoplay muted loop playsinline preload="metadata" @if($heroCover) poster="{{ $heroCover->delivery_url }}" @endif></video>
                        <span class="sh-badge sh-badge--reel home-hero__card-badge">{{ __('ui.home.badge_reel') }}</span>
                        <button type="button" class="home-hero__sound" id="hero-sound" onclick="event.preventDefault();event.stopPropagation();toggleHeroSound(this);" aria-label="Toggle sound">🔇</button>
                    @elseif($heroCover)
                        <img src="{{ $heroCover->delivery_url }}" alt="{{ $heroClip->public_display_title }}" class="home-hero__card-video">
                        <span class="sh-badge sh-badge--lang home-hero__card-badge">{{ $heroLangNames[$heroClip->language] ?? strtoupper($heroClip->language) }}</span>
                    @else
                        <div class="home-featured__placeholder"><span>♪</span><small>Shrang</small></div>
                    @endif
                </div>
            </a>
        </div>
        @endif
    </div>
</section>

{{-- FEATURED CLIPS --}}
@php
    $featured = App\Models\Clip::join('clip_features', 'clips.id', '=', 'clip_features.clip_id')
        ->leftJoin('clip_stats', 'clips.id', '=', 'clip_stats.clip_id')
        ->where('clips.visibility', 'public')
        ->where('clips.moderation_status', 'active')
        ->where('clips.status', 'ready')
        ->where('clip_features.is_blocked', false)
        ->orderByDesc('clip_features.is_pinned')
        ->orderByDesc('clip_features.featured_at')
        ->limit(5)
        ->get(['clips.*', 'clip_stats.play_count', 'clip_stats.like_count']);
@endphp

@if($featured->count() > 0)
<section class="home-section home-section--featured">
    <div class="home-section__inner">
        <p class="home-section__label">{{ __('ui.home.featured_label') }}</p>
        <h3 class="home-section__title">{{ __('ui.home.featured_title') }}</h3>
        <div class="home-featured">
            @foreach($featured as $clip)
            @php
                $cover = $clip->mediaAssets()->where('type','cover_image')->where('is_primary',true)->where('lifecycle_status','ready')->first();
                $audio = $clip->mediaAssets()->whereIn('type',['song_audio','bed_audio'])->where('is_primary',true)->where('lifecycle_status','ready')->first();
                $reel  = $clip->mediaAssets()->where('type','reel_video')->where('is_primary',true)->where('lifecycle_status','ready')->first();
                $type  = $audio?->type === 'bed_audio' ? __('ui.home.type_background') : __('ui.home.type_song');
                $langNames = ["ps"=>"Pashto","fa_af"=>"Dari","fa_ir"=>"Farsi","fa"=>"Dari","ur"=>"Urdu","ar"=>"Arabic","hi"=>"Hindi","en"=>"English"];
            @endphp
            <a href="{{ route('player.show', $clip->slug) }}" class="home-featured__card" aria-label="{{ __('ui.home.open_clip', ['title' => $clip->public_display_title]) }}">
                <div class="home-featured__cover">
                    @if($cover)
                        <img src="{{ $cover->delivery_url }}" alt="{{ $clip->public_display_title }}" class="home-featured__img">
                    @else
                        <div class="home-featured__placeholder">
                            <span>♪</span>
                            <small>Shrang</small>
                        </div>
                    @endif
                </div>
                <div class="home-featured__info">
                    <div class="home-featured__title" dir="{{ $clip->script_direction ?? 'auto' }}">{{ $clip->public_display_title }}</div>
                    <div class="home-featured__meta">
                        <span class="sh-badge sh-badge--lang">{{ $langNames[$clip->language] ?? strtoupper($clip->language) }}</span>
                        @if($reel)
                            <span class="sh-badge sh-badge--reel">{{ __('ui.home.badge_reel') }}</span>
                        @else
                            <span class="sh-badge">{{ $type }}</span>
                        @endif
                        <span class="home-featured__likes">♥ {{ number_format($clip->like_count ?? 0) }}</span>
                    </div>
                </div>
            </a>
            @endforeach
        </div>
        <div style="text-align:center;margin-top:2rem;">
            <a href="{{ route('discover') }}" class="home-hero__ghost">{{ __('ui.home.featured_explore') }}</a>
        </div>
    </div>
</section>
@endif

{{-- HOW IT WORKS --}}
<section class="home-section home-section--dark" id="how-it-works">
    <div class="home-section__inner">
        <p class="home-section__label">{{ __('ui.home.how_label') }}</p>
        <h3 class="home-section__title">{{ __('ui.home.how_title') }}</h3>
        <p class="home-section__sub">{{ __('ui.home.how_sub') }}</p>
        <div class="home-steps">
            <div class="home-step">
                <div class="home-step__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="26" height="26"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg></div>
                <div class="home-step__number">1</div>
                <h4 class="home-step__title">{{ __('ui.home.step1_title') }}</h4>
                <p class="home-step__text">{{ __('ui.home.step1_text') }}</p>
            </div>
            <div class="home-step">
                <div class="home-step__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="26" height="26"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg></div>
                <div class="home-step__number">2</div>
                <h4 class="home-step__title">{{ __('ui.home.step2_title') }}</h4>
                <p class="home-step__text">{{ __('ui.home.step2_text') }}</p>
            </div>
            <div class="home-step">
                <div class="home-step__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="26" height="26"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/></svg></div>
                <div class="home-step__number">3</div>
                <h4 class="home-step__title">{{ __('ui.home.step3_title') }}</h4>
                <p class="home-step__text">{{ __('ui.home.step3_text') }}</p>
            </div>
        </div>
        <div class="home-section__more">
            <a href="{{ route('how-it-works') }}" class="home-hero__ghost">{{ __('ui.home.how_learn_more') }}</a>
        </div>
    </div>
</section>

{{-- LANGUAGES --}}
<section class="home-section">
    <div class="home-section__inner" style="text-align:center;">
        <p class="home-section__label">{{ __('ui.home.langs_label') }}</p>
        <h3 class="home-section__title">{{ __('ui.home.langs_title') }}</h3>
        <div class="home-langs">
            <div class="home-lang"><span class="home-lang__script">پښتو</span><span class="home-lang__name">Pashto</span></div>
            <div class="home-lang"><span class="home-lang__script">دری</span><span class="home-lang__name">Dari</span></div>
            <div class="home-lang"><span class="home-lang__script">اردو</span><span class="home-lang__name">Urdu</span></div>
            <div class="home-lang"><span class="home-lang__script">العربية</span><span class="home-lang__name">Arabic</span></div>
            <div class="home-lang"><span class="home-lang__script">हिन्दी</span><span class="home-lang__name">Hindi</span></div>
            <div class="home-lang"><span class="home-lang__script">English</span><span class="home-lang__name">English</span></div>
        </div>
    </div>
</section>

{{-- PRICING --}}
<section class="home-section home-section--dark">
    <div class="home-section__inner">
        <p class="home-section__label">{{ __('ui.home.pricing_label') }}</p>
        <h3 class="home-section__title">{{ __('ui.home.pricing_title') }}</h3>
        <p class="home-section__sub">{{ __('ui.home.pricing_sub') }}</p>
        <div class="home-pricing">
            <div class="home-pricing__free">
                <div class="home-pricing__free-badge">{{ __('ui.home.free_badge') }}</div>
                <div class="home-pricing__free-credits">{{ __('ui.home.free_credits',['bonus'=>$freeBonus]) }}</div>
                <p class="home-pricing__free-desc">{{ __('ui.home.free_desc',['bonus'=>$freeBonus]) }}</p>
                @guest
                <a href="{{ route('register') }}" class="sh-btn sh-btn--primary" style="margin-top:1rem;">{{ __('ui.home.get_started_free') }}</a>
                @endguest
            </div>
            <div class="home-pricing__packages">
                @foreach(App\Models\CreditPackage::where('is_active',true)->orderBy('sort_order')->get() as $pkg)
                <div class="home-pricing__pkg">
                    <div class="home-pricing__pkg-name">{{ $pkg->name }}</div>
                    <div class="home-pricing__pkg-credits">{{ number_format($pkg->credits) }} {{ __('ui.home.credits_word') }}</div>
                    <div class="home-pricing__pkg-price">${{ number_format($pkg->price_cents/100,2) }}</div>
                    @include('partials.package-song-count',['packageCredits'=>$pkg->credits])
                </div>
                @endforeach
            </div>
        </div>
        <div style="text-align:center;margin-top:1.5rem;">
            <a href="{{ route('pricing') }}" class="home-hero__ghost">{{ __('ui.home.pricing_see_full') }}</a>
        </div>
    </div>
</section>

{{-- FINAL CTA --}}
<section class="home-section home-cta-section">
    <div class="home-section__inner" style="text-align:center;">
        <h3 class="home-section__title">{{ __('ui.home.cta_title') }}</h3>
        <p class="home-section__sub">{{ __('ui.home.cta_sub') }}</p>
        @auth
            <a href="{{ route('create') }}" class="pub-nav__cta" style="font-size:1rem;padding:0.875rem 2.5rem;">{{ __('ui.home.cta_auth') }}</a>
        @else
            <a href="{{ route('register') }}" class="pub-nav__cta" style="font-size:1rem;padding:0.875rem 2.5rem;">{{ __('ui.home.cta_guest') }}</a>
        @endauth
    </div>
</section>

@endsection

@section('page_js')
<script>
function toggleHeroSound(btn){
    var v = document.getElementById('hero-reel');
    if(!v){ return; }
    v.muted = !v.muted;
    btn.textContent = v.muted ? '\u{1F507}' : '\u{1F50A}';
    if(!v.muted){ v.play(); }
}
var homePlayer = new Audio();
var homePlaying = null;
function homePlay(btn, url) {
    if (homePlaying === btn) {
        homePlayer.pause();
        btn.textContent = '▶';
        homePlaying = null;
        return;
    }
    if (homePlaying) { homePlaying.textContent = '▶'; }
    homePlayer.src = url;
    homePlayer.play();
    btn.textContent = '⏸';
    homePlaying = btn;
}
</script>
@endsection
