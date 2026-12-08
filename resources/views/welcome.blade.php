@extends('layouts.public')

@section('title', \App\Services\ArabicCount::label('seo.home.meta_title', ['count' => count($songLanguages)]))

@section('head_extra')
    <meta name="description" content="{{ \App\Services\ArabicCount::label('seo.home.meta_description', ['count' => count($songLanguages)]) }}">
@endsection

@section('content')

@if(session('success') === __('ui.notices_labels.account_your_account_has_been_deleted'))
    <div style="max-width: 1200px; margin: 24px auto 0; padding: 0 24px;">
        <div class="sh-notice sh-notice--success" role="status">{{ session('success') }}</div>
    </div>
@endif

{{-- HERO --}}
@php
    $heroCover = $heroClip?->mediaAssets->firstWhere('type', 'cover_image');
    $heroReel = $heroClip?->mediaAssets->firstWhere('type', 'reel_video');
    $freeBonus = $pricing['free_tier_bonus'];
    $languageCount = count($songLanguages);
    $moreLanguages = array_diff_key($songLanguages, $highlightedLanguages);
    $languageName = fn ($code) => $songLanguages[$code === 'fa' ? 'fa_af' : $code]['english'] ?? strtoupper($code);
@endphp


<section class="home-hero @guest home-hero--guest @endguest {{ $heroClip ? 'home-hero--split' : '' }}">
    <div class="home-hero__inner">
        <div class="home-hero__text">
            <div class="home-hero__waveform" aria-hidden="true">
                @for($i = 0; $i < 40; $i++)
                    <div class="home-hero__bar" style="animation-delay: {{ $i * 0.05 }}s; height: {{ 24 + (($i * 29) % 69) }}%"></div>
                @endfor
            </div>
            <p class="home-section__label">{{ __('pages.home.hero_eyebrow') }}</p>
            <h1 class="home-hero__headline-en">{{ __('pages.home.hero_headline') }}</h1>
            <div class="home-hero__languages">
                @foreach($heroLanguages as $code => $language)
                    <a href="{{ route('create', ['lang' => $code]) }}"><bdi lang="{{ str_replace('_', '-', $code) }}" dir="{{ app(\App\Services\LanguageService::class)->getDirection($code)->value }}">{{ $language['native'] }}</bdi>@if(($isRtl ?? false) && $language['native'] !== $language['english']) / <bdi>{{ $language['english'] }}</bdi>@endif</a>
                @endforeach
                @if($moreLanguages)
                    <a href="#song-languages">{{ __('pages.home.more_languages', ['count' => $languageCount - count($heroLanguages)]) }}</a>
                @endif
            </div>
            <p class="home-hero__sub">{{ \App\Services\ArabicCount::label('pages.home.hero_sub', ['count' => $languageCount]) }}</p>
            <div class="home-hero__actions">
                @auth
                    <a href="{{ route('create') }}" class="sh-btn sh-btn--primary home-hero__cta">{{ __('pages.home.create_song_cta') }}</a>
                    <a href="{{ route('dashboard') }}" class="home-hero__ghost">{{ __('pages.home.hero_my_clips') }}</a>
                @else
                    <a href="{{ \App\Services\InterfaceLinks::route('register') }}" class="sh-btn sh-btn--primary home-hero__cta">{{ __('pages.home.create_song_cta') }}</a>
                    <a href="#examples" class="home-hero__ghost">{{ __('pages.home.hero_listen') }}</a>
                @endauth
            </div>
            <p class="home-hero__promise">{{ \App\Services\ArabicCount::label('pages.home.hero_promise', ['bonus' => $freeBonus]) }}</p>
            @guest
                <p class="home-hero__login">{{ __('pages.home.hero_login_prompt') }} <a href="{{ \App\Services\InterfaceLinks::route('login') }}">{{ __('ui.nav.login') }}</a></p>
            @endguest
        </div>
        @if($heroClip)
        <div class="home-hero__showcase">
            <div class="home-hero__card">
                <a href="{{ \App\Services\InterfaceLinks::route('player.show', $heroClip->slug) }}" aria-label="{{ __('ui.home.open_clip', ['title' => $heroClip->public_display_title]) }}">
                    <div class="home-hero__card-media">
                        @if($heroReel)
                            <video id="hero-reel" class="home-hero__card-video" src="{{ $heroReel->delivery_url }}" autoplay muted loop playsinline preload="metadata" @if($heroCover) poster="{{ $heroCover->delivery_url }}" @endif></video>
                            <span class="sh-badge sh-badge--reel home-hero__card-badge">{{ __('ui.home.badge_reel') }}</span>
                        @elseif($heroCover)
                            <img src="{{ $heroCover->delivery_url }}" alt="{{ $heroClip->public_display_title }}" class="home-hero__card-video">
                            <span class="sh-badge sh-badge--lang home-hero__card-badge">{{ $languageName($heroClip->language) }}</span>
                        @else
                            <div class="home-featured__placeholder"><span>♪</span><small>{{ __('ui.home.brand') }}</small></div>
                        @endif
                    </div>
                </a>
                @if($heroReel)
                    <button type="button" class="home-hero__sound" id="hero-sound" aria-pressed="false" aria-label="{{ __('pages.home.reel_sound') }}">🔇</button>
                @endif
            </div>
        </div>
        @endif
    </div>
</section>

{{-- FEATURED CLIPS --}}
<section class="home-section home-section--featured" id="examples">
    <div class="home-section__inner">
        <h2 class="home-section__title">{{ __('pages.home.featured_title') }}</h2>
        <div class="home-featured">
            @forelse($featured as $clip)
            @php
                $cover = $clip->mediaAssets->firstWhere('type', 'cover_image');
                $audio = $clip->mediaAssets->first(fn ($asset) => in_array($asset->type, ['song_audio', 'bed_audio'], true));
                $reel = $clip->mediaAssets->firstWhere('type', 'reel_video');
                $type = $audio?->type === 'bed_audio' ? __('ui.home.type_background') : __('ui.home.type_song');
            @endphp
            <a href="{{ \App\Services\InterfaceLinks::route('player.show', $clip->slug) }}" class="home-featured__card" aria-label="{{ __('ui.home.open_clip', ['title' => $clip->public_display_title]) }}">
                <div class="home-featured__cover">
                    @if($cover)
                        <img src="{{ $cover->delivery_url }}" alt="{{ $clip->public_display_title }}" class="home-featured__img" loading="lazy">
                    @elseif($reel)
                        <video class="home-featured__img" src="{{ $reel->delivery_url }}" muted playsinline preload="metadata"></video>
                    @else
                        <div class="home-featured__placeholder">
                            <span>♪</span>
                            <small>{{ __('ui.home.brand') }}</small>
                        </div>
                    @endif
                </div>
                <div class="home-featured__info">
                    <div class="home-featured__title{{ ($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'ar'], true)) ? ' sh-song-text' : '' }}"@if(($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'ar'], true))) lang="{{ str_replace('_', '-', $clip->language) }}"@endif dir="{{ $clip->script_direction ?? 'auto' }}">{{ $clip->public_display_title }}</div>
                    <div class="home-featured__meta">
                        <span class="sh-badge sh-badge--lang">{{ $languageName($clip->language) }}</span>
                        @if($reel)
                            <span class="sh-badge sh-badge--reel">{{ __('ui.home.badge_reel') }}</span>
                        @else
                            <span class="sh-badge">{{ $type }}</span>
                        @endif
                        <span class="home-featured__likes">♥ {{ \App\Services\InterfaceFormat::number($clip->stat?->like_count ?? 0) }}</span>
                    </div>
                </div>
            </a>
            @empty
                <p class="home-section__sub">{{ __('pages.home.examples_empty') }}</p>
            @endforelse
        </div>
        <div class="home-section__more">
            <a href="{{ \App\Services\InterfaceLinks::route('discover') }}" class="home-hero__ghost">{{ \App\Services\InterfaceFormat::navigationLabel('pages.home.featured_explore', true) }}</a>
        </div>
    </div>
</section>

{{-- HOW IT WORKS --}}
<section class="home-section home-section--dark" id="how">
    <div class="home-section__inner">
        <h2 class="home-section__title">{{ __('pages.home.how_title') }}</h2>
        <div class="home-steps">
            <div class="home-step">
                <div class="home-step__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="26" height="26"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg></div>
                <div class="home-step__number">1</div>
                <h4 class="home-step__title">{{ __('pages.home.step1_title') }}</h4>
                <p class="home-step__text">{{ __('pages.home.step1_text') }}</p>
            </div>
            <div class="home-step">
                <div class="home-step__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="26" height="26"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg></div>
                <div class="home-step__number">2</div>
                <h4 class="home-step__title">{{ __('pages.home.step2_title') }}</h4>
                <p class="home-step__text">{{ __('pages.home.step2_text') }}</p>
            </div>
            <div class="home-step">
                <div class="home-step__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="26" height="26"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/></svg></div>
                <div class="home-step__number">3</div>
                <h4 class="home-step__title">{{ __('pages.home.step3_title') }}</h4>
                <p class="home-step__text">{{ __('pages.home.step3_text') }}</p>
            </div>
        </div>
        <div class="home-section__more">
            <a href="{{ \App\Services\InterfaceLinks::route('home', absolute: false) }}#how" class="home-hero__ghost">{{ \App\Services\InterfaceFormat::navigationLabel('pages.home.how_learn_more', true) }}</a>
        </div>
    </div>
</section>

{{-- LANGUAGES --}}
<section class="home-section" id="song-languages">
    <div class="home-section__inner home-section__center">
        <h2 class="home-section__title">{{ \App\Services\ArabicCount::label('pages.home.langs_title', ['count' => $languageCount]) }}</h2>
        <p class="home-section__sub">{{ __('pages.home.langs_tagline') }}</p>
        <div class="home-langs">
            @foreach($highlightedLanguages as $code => $language)
                <a class="home-lang" href="{{ route('create', ['lang' => $code]) }}">
                    <bdi class="home-lang__script" lang="{{ str_replace('_', '-', $code) }}" dir="{{ app(\App\Services\LanguageService::class)->getDirection($code)->value }}">{{ $language['native'] }}</bdi>
                    @if((! ($isRtl ?? false) && ! app()->isLocale('hi')) || $language['native'] !== $language['english'])<span class="home-lang__name">{{ $language['english'] }}</span>@endif
                </a>
            @endforeach
        </div>
        <div class="home-langs home-langs--compact">
            @foreach($moreLanguages as $code => $language)
                <a class="home-lang home-lang--compact" href="{{ route('create', ['lang' => $code]) }}">
                    <bdi lang="{{ str_replace('_', '-', $code) }}" dir="{{ app(\App\Services\LanguageService::class)->getDirection($code)->value }}">{{ $language['native'] }}</bdi>
                    @if($language['native'] !== $language['english']) <span class="home-lang__name">{{ $language['english'] }}</span> @endif
                </a>
            @endforeach
        </div>
    </div>
</section>

{{-- PRICING --}}
<section class="home-section home-section--dark">
    <div class="home-section__inner">
        <h2 class="home-section__title">{{ __('pages.home.pricing_title') }}</h2>
        <p class="home-section__sub">
            {{ \App\Services\ArabicCount::label('pages.home.pricing_sub', ['bonus' => $freeBonus]) }}<br>
            {{ \App\Services\ArabicCount::label('pages.home.pricing_song_note', ['credits' => $pricing['credit_cost_song_60']]) }}
        </p>
        <div class="home-pricing">
            <div class="home-pricing__free">
                <div class="home-pricing__free-badge">{{ __('pages.home.free_badge') }}</div>
                <div class="home-pricing__free-credits">{{ \App\Services\ArabicCount::label('pages.home.free_credits', ['bonus'=>$freeBonus]) }}</div>
                <p class="home-pricing__free-desc">{{ \App\Services\ArabicCount::label('pages.home.free_desc', ['bonus'=>$freeBonus]) }} @if(app(\App\Services\EmailVerificationPolicy::class)->enabled()){{ __('ui.product.confirm_for_credits') }}@endif</p>
                @guest
                <a href="{{ \App\Services\InterfaceLinks::route('register') }}" class="sh-btn sh-btn--primary" style="margin-top:1rem;">{{ __('pages.home.get_started_free') }}</a>
                @endguest
            </div>
            <div class="home-pricing__packages">
                @foreach($packages as $pkg)
                <div class="home-pricing__pkg">
                    <div class="home-pricing__pkg-name">{{ $pkg->displayName() }}</div>
                    <div class="home-pricing__pkg-credits">{{ \App\Services\ArabicCount::points($pkg->credits, 'ui.home.credits_word', group: true) }}</div>
                    <div class="home-pricing__pkg-price">{{ (\App\Services\LanguageService::interfaceProfile()['localized_home_prices'] ?? false)
                        ? \App\Services\InterfaceFormat::price($pkg->price_cents, $pkg->currency)
                        : ($pkg->currency === 'USD' ? '$' : $pkg->currency.' ').\App\Services\InterfaceFormat::number($pkg->price_cents / 100, 2) }}</div>
                    @include('partials.package-song-count',['packageCredits'=>$pkg->credits])
                </div>
                @endforeach
            </div>
        </div>
        <div style="text-align:center;margin-top:1.5rem;">
            <a href="{{ \App\Services\InterfaceLinks::route('pricing') }}" class="home-hero__ghost">{{ \App\Services\InterfaceFormat::navigationLabel('pages.home.pricing_see_full', true) }}</a>
        </div>
    </div>
</section>

{{-- FINAL CTA --}}
<section class="home-section home-cta-section">
    <div class="home-section__inner" style="text-align:center;">
        <h2 class="home-section__title">{{ __('pages.home.cta_title') }}</h2>
        <p class="home-section__sub">{{ \App\Services\ArabicCount::label('pages.home.free_desc', ['bonus' => $freeBonus]) }}</p>
        @auth
            <a href="{{ route('create') }}" class="sh-btn sh-btn--primary sh-btn--lg home-cta__button">{{ __('pages.home.create_song_cta') }}</a>
        @else
            <a href="{{ \App\Services\InterfaceLinks::route('register') }}" class="sh-btn sh-btn--primary sh-btn--lg home-cta__button">{{ __('pages.home.create_song_cta') }}</a>
        @endauth
    </div>
</section>

@endsection

@section('page_js')
<script src="{{ asset('js/homepage.js') }}?v={{ filemtime(public_path('js/homepage.js')) }}" defer></script>
@endsection
