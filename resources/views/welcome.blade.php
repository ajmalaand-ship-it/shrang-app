@extends('layouts.public')

@section('title', __('seo.home.meta_title'))

@section('head_extra')
    @include('pages.studio.partials.workspace-assets')
    @include('partials.pack-layout')
    @include('components.search-data', ['questions' => __('questions')])
    <meta name="description" content="{{ __('seo.home.meta_description') }}">
@endsection

@section('content')
@php $homeCreateRoute = auth()->guest() ? 'register' : 'create'; @endphp

@if(session('success') === __('ui.notices_labels.account_your_account_has_been_deleted'))
    <div style="max-width: 1200px; margin: 24px auto 0; padding: 0 24px;">
        <div class="sh-notice sh-notice--success" role="status">{{ session('success') }}</div>
    </div>
@endif

{{-- HERO --}}
@php
    $freeBonus = $pricing['free_tier_bonus'];
    $moreLanguages = array_diff_key($songLanguages, $highlightedLanguages);
@endphp


<section class="home-hero @guest home-hero--guest @endguest">
    <div class="home-hero__inner">
        <div class="home-hero__text">
            <div class="home-hero__waveform" aria-hidden="true">
                @for($i = 0; $i < 40; $i++)
                    <div class="home-hero__bar" style="--wave-duration: {{ 540 + (($i * 137) % 530) }}ms; --wave-delay: -{{ $i * 47 }}ms; height: {{ 24 + (($i * 29) % 77) }}%"></div>
                @endfor
            </div>
            <p class="home-section__label">{{ __('pages.home.hero_eyebrow') }}</p>
            <h1 class="home-hero__headline">{{ __('pages.home.hero_headline') }}</h1>
            <p class="home-hero__sub">{{ __('pages.home.hero_sub') }}</p>
            <div class="home-hero__actions">
                @auth
                    <a href="{{ \App\Services\InterfaceLinks::route('create') }}" class="sh-btn sh-btn--primary home-hero__cta">{{ __('pages.home.create_song_cta') }}</a>
                    <a href="{{ \App\Services\InterfaceLinks::route('dashboard') }}" class="home-hero__ghost">{{ __('pages.home.hero_my_clips') }}</a>
                @else
                    <a rel="nofollow" href="{{ \App\Services\InterfaceLinks::route('register') }}" class="sh-btn sh-btn--primary home-hero__cta">{{ __('pages.home.create_song_cta') }}</a>
                    <a href="#examples" class="home-hero__ghost">{{ __('pages.home.hero_listen') }}</a>
                @endauth
            </div>
            @guest
                <a href="#home-pricing" data-invite="home" class="home-hero__pricing">{{ __('ui.nav.pricing') }} ↓</a>
            @endguest
        </div>
        <div class="home-hero__assurance">
            @php $promise = \App\Services\ArabicCount::label('pages.home.hero_promise', ['bonus' => $freeBonus]); @endphp
            <p class="home-hero__promise">{{ $showFreeSong ? $promise : trim(Str::after($promise, '·')) }}</p>
            @guest
                <p class="home-hero__login">{{ __('pages.home.hero_login_prompt') }} <a rel="nofollow" href="{{ \App\Services\InterfaceLinks::route('login') }}">{{ __('ui.nav.login') }}</a></p>
            @endguest
        </div>
    </div>
</section>

{{-- FEATURED CLIPS --}}
<section class="home-section home-section--featured" id="examples">
    <div class="home-section__inner">
        <h2 class="home-section__title">{{ __('pages.home.featured_title') }}</h2>
        @if($featured->isEmpty())
            <p class="home-section__sub" data-showcase-empty>{{ app()->getLocale() === 'en' ? __('pages.home.examples_empty') : __('showcase_public.empty') }}</p>
        @else
            <div class="ws-public">
                @foreach($heroClip ? $featured->concat([$heroClip]) : $featured as $clip)
                    @php
                        $cover = $clip->mediaAssets->firstWhere('type', 'cover_image');
                        $audio = $clip->mediaAssets->firstWhere('type', 'song_audio');
                    @endphp
                    @include('pages.dashboard.row', ['publicRow'=>true])
                @endforeach
            </div>
        @endif
        <div class="home-section__more">
            <a href="{{ \App\Services\InterfaceLinks::route('styles.index') }}" class="home-hero__ghost">{{ __('styles.title') }}</a>
            @if($featured->isEmpty() && app()->getLocale() !== 'en')
                <a href="{{ route('discover') }}" class="home-hero__ghost">{{ __('ui.discover.lang_all') }}</a>
            @else
                <a href="{{ \App\Services\InterfaceLinks::route('discover') }}" class="home-hero__ghost">{{ \App\Services\InterfaceFormat::navigationLabel('pages.home.featured_explore', true) }}</a>
            @endif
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
        <h2 class="home-section__title">{{ __('pages.home.langs_title') }}</h2>
        <p class="home-section__sub">{{ __('pages.home.langs_tagline') }}</p>
        <div class="home-langs">
            @foreach($highlightedLanguages as $code => $language)
                <a @if(($homeCreateRoute ?? 'create') === 'register')rel="nofollow"@endif class="home-lang" href="{{ \App\Services\InterfaceLinks::route($homeCreateRoute, ['lang' => $code]) }}">
                    <bdi class="home-lang__script" lang="{{ str_replace('_', '-', $code) }}" dir="{{ app(\App\Services\LanguageService::class)->getDirection($code)->value }}">{{ $language['native'] }}</bdi>
                    @if($language['native'] !== $language['english'])<bdi class="home-lang__name">{{ $language['english'] }}</bdi>@endif
                </a>
            @endforeach
        </div>
        <div class="home-langs home-langs--compact">
            @foreach($moreLanguages as $code => $language)
                <a @if(($homeCreateRoute ?? 'create') === 'register')rel="nofollow"@endif class="home-lang home-lang--compact" href="{{ \App\Services\InterfaceLinks::route($homeCreateRoute, ['lang' => $code]) }}">
                    <bdi lang="{{ str_replace('_', '-', $code) }}" dir="{{ app(\App\Services\LanguageService::class)->getDirection($code)->value }}">{{ $language['native'] }}</bdi>
                    @if($language['native'] !== $language['english']) <bdi class="home-lang__name">{{ $language['english'] }}</bdi> @endif
                </a>
            @endforeach
        </div>
    </div>
</section>

{{-- PRICING --}}
<section id="home-pricing" style="scroll-margin-top:6rem" class="home-section home-section--dark">
    <div class="home-section__inner">
        <h2 class="home-section__title">{{ __('pages.home.pricing_title') }}</h2>
        <p class="home-section__sub">
            {{ \App\Services\ArabicCount::label('pages.home.pricing_sub', ['bonus' => $freeBonus]) }}
        </p>
        @if(app(\App\Services\CheckoutLocation::class)->blocked(request()) || app(\App\Services\GeoLiteCountry::class)->forRequest(request()) === 'AF')
            @include('partials.checkout-payment-notes')
        @endif
        <div class="home-pricing" @if($packages->count() === 3) data-three-packs @endif>
            @if($showFreeSong)
            <div class="home-pricing__free">
                <div class="home-pricing__free-badge">{{ __('pages.home.free_badge') }}</div>
                <div class="home-pricing__free-credits">{{ \App\Services\ArabicCount::label('pages.home.free_credits', ['bonus'=>$freeBonus]) }}</div>
                <p class="home-pricing__free-desc">{{ \App\Services\ArabicCount::label('pages.home.free_desc', ['bonus'=>$freeBonus]) }} @if(app(\App\Services\EmailVerificationPolicy::class)->enabled()){{ __('ui.product.confirm_for_credits') }}@endif</p>
                @guest
                <a rel="nofollow" href="{{ \App\Services\InterfaceLinks::route('register') }}" class="sh-btn sh-btn--primary" style="margin-top:1rem;">{{ __('pages.home.get_started_free') }}</a>
                @endguest
            </div>
            @endif
            <div class="home-pricing__packages">
                @foreach($packages as $package)
                    @include('partials.credit-pack')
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
        @if($showFreeSong)
            <p class="home-section__sub">{{ \App\Services\ArabicCount::label('pages.home.free_desc', ['bonus' => $freeBonus]) }}</p>
        @endif
        @auth
            <a href="{{ \App\Services\InterfaceLinks::route('create') }}" class="sh-btn sh-btn--primary sh-btn--lg home-cta__button">{{ __('pages.home.create_song_cta') }}</a>
        @else
            <a rel="nofollow" href="{{ \App\Services\InterfaceLinks::route('register') }}" class="sh-btn sh-btn--primary sh-btn--lg home-cta__button">{{ __('pages.home.create_song_cta') }}</a>
        @endauth
    </div>
</section>

@if($latestSongs->isNotEmpty())
    <div class="home-section__inner">
        @include('components.song-links', ['songs' => $latestSongs, 'heading' => __('search.latest')])
    </div>
@endif

<section class="home-section" id="faq">
    <div class="home-section__inner" style="max-width:48rem">
        <h2 class="home-section__title">{{ __('pages.faq.heading') }}</h2>
        @foreach(__('questions') as [$question, $answer])
            <details style="padding-block:.75rem">
                <summary style="cursor:pointer;font-weight:600">{{ $question }}</summary>
                <p style="margin-block:.5rem">{{ !$showFreeSong && $loop->index === 2 ? \App\Services\ArabicCount::label('pages.home.pricing_sub', ['bonus' => $freeBonus]) : $answer }}</p>
            </details>
        @endforeach
        <a href="{{ \App\Services\InterfaceLinks::route('help.article', ['getting-started', 'what-is-shrang']) }}">{{ __('questions.0.0') }}</a>
    </div>
</section>
@endsection
