@php $interfaceLanguages = app(\App\Services\LanguageService::class)->interfaceLocales(); @endphp
<nav class="sh-nav @auth sh-nav--authenticated @endauth" id="sh-nav">
    <div class="sh-nav__inner">
        <a href="{{ \App\Services\InterfaceLinks::route('home', absolute: false) }}" class="sh-nav__logo">
            <img src="/favicons/shrang-mark-flat.png" alt="{{ __('ui.home.brand') }}" class="sh-nav__logo-icon" width="32" height="32">
            @if(in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true) || (! ($isHomepage ?? false) && app()->isLocale('ps')))
                <span class="sh-nav__logo-text sh-nav__logo-text--ar">{{ __('ui.home.brand') }}</span>
            @else
                <span class="sh-nav__logo-text sh-nav__logo-text--en">{{ __('ui.home.brand') }}</span>
            @endif
        </a>
        <ul class="sh-nav__links">
            @auth
                <li><a href="{{ \App\Services\InterfaceLinks::route('create') }}" class="{{ request()->routeIs('create*', 'interface.*.create*') ? 'active' : '' }}">{{ __('seo.titles.create_title') }}</a></li>
                <li><a href="{{ \App\Services\InterfaceLinks::route('discover') }}" class="{{ request()->routeIs('discover*', 'interface.*.discover*') ? 'active' : '' }}">{{ __('ui.nav.discover') }}</a></li>
                <li><a href="{{ \App\Services\InterfaceLinks::route('dashboard') }}" class="{{ request()->routeIs('dashboard', 'interface.*.dashboard') ? 'active' : '' }}">{{ __('ui.nav.my_clips') }}</a></li>
            @else
                <li><a href="{{ \App\Services\InterfaceLinks::route('home', absolute: false) }}#how">{{ __('ui.nav.how_it_works') }}</a></li>
                <li><a href="{{ \App\Services\InterfaceLinks::route('discover') }}" class="{{ request()->routeIs('discover*', 'interface.*.discover*') ? 'active' : '' }}">{{ __('ui.nav.discover') }}</a></li>
                <li><a href="{{ \App\Services\InterfaceLinks::route('pricing') }}" class="{{ request()->routeIs('pricing', 'interface.*.pricing') ? 'active' : '' }}">{{ __('ui.nav.pricing') }}</a></li>
            @endauth
            <li><a @if(($homeCreateRoute ?? 'create') === 'register')rel="nofollow"@endif data-bed-nav href="{{ \App\Services\InterfaceLinks::route($homeCreateRoute ?? 'create', ['mode' => 'bed']) }}">{{ __('ui.product.background_music') }}</a></li>
            <li><a data-help-nav href="{{ \App\Services\InterfaceLinks::route('help.index') }}" @class(['active' => request()->routeIs('help.*', 'interface.*.help.*')])>{{ __('ui.help.title') }}</a></li>
        </ul>
        <div class="sh-nav__right">
            @auth
                @php
                    // Reuse the page's authoritative available balance when already loaded.
                    $headerCreditBalance = $songSpendable ?? $regenerationSpendable
                        ?? (request()->routeIs('credits') && isset($balance)
                            ? $balance
                            : app(\App\Services\CreditService::class)->spendableBalance(auth()->user()));
                @endphp
                <a href="{{ \App\Services\InterfaceLinks::route('pricing') }}" class="sh-nav__credits-pill">
                    <span class="sh-nav__credits-label">{{ __('ui.nav.credits') }}{{ \App\Services\InterfaceFormat::labelColon() }}</span>
                    <strong><bdi>{{ \App\Services\InterfaceFormat::number($headerCreditBalance) }}</bdi></strong>
                </a>
            @endauth
            @if(count($interfaceLanguages) > 1)
            <div class="sh-nav__lang" id="sh-lang-wrap">
                <button class="sh-nav__lang-btn" id="sh-lang-btn" aria-expanded="false" aria-controls="sh-lang-drop" aria-label="{{ __('ui.studio.meta_language') }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                    <span>{{ \App\Services\LanguageService::interfaceProfile()['short'] ?? \App\Services\LanguageService::interfaceProfile()['name'] }}</span>
                </button>
                <div class="sh-nav__lang-drop" id="sh-lang-drop">
                    @foreach($interfaceLanguages as $code => $language)
                        <a @if(request()->routeIs('login', 'interface.*.login', 'register', 'interface.*.register', 'password.*', 'interface.*.password.*')) rel="nofollow" @endif href="{{ \App\Services\InterfaceLinks::switchUrl(request(), $code) }}" class="{{ ($locale ?? 'en') === $code ? 'active' : '' }}">{{ $language['name'] }}</a>
                    @endforeach
                </div>
            </div>
            @endif
            @auth
                <div class="sh-nav__avatar-wrap" id="sh-avatar-wrap">
                    <button class="sh-nav__avatar-btn" id="sh-avatar-btn" aria-expanded="false" aria-controls="sh-avatar-drop" aria-label="{{ __('ui.nav.account') }}">
                        {{ in_array(app()->getLocale(), ['ps', 'ar', 'hi'], true)
                            ? mb_strtoupper(mb_substr(auth()->user()->name, 0, 1))
                            : strtoupper(substr(auth()->user()->name, 0, 1)) }}
                    </button>
                    <div class="sh-nav__avatar-drop" id="sh-avatar-drop">
                        <div class="sh-nav__drop-header">
                            <strong>{{ auth()->user()->name }}</strong>
                            <span>@if(app()->isLocale('ar')){{ \App\Services\ArabicCount::phrase('points', (int) auth()->user()->credit_balance) }}@else{{ in_array(app()->getLocale(), ['fa', 'fa-ir'], true) ? \App\Services\InterfaceFormat::number((int) auth()->user()->credit_balance) : auth()->user()->credit_balance }} {{ __('ui.credits.unit') }}@endif</span>
                        </div>
                        <div class="sh-nav__drop-divider"></div>
                        <a href="{{ \App\Services\InterfaceLinks::route('dashboard') }}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                            {{ __('ui.nav.my_clips') }}
                        </a>
                        <a data-bed-account href="{{ \App\Services\InterfaceLinks::route('create', ['mode' => 'bed']) }}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M9 18V5l12-3v13M9 9l12-3"/><ellipse cx="6" cy="18" rx="3" ry="2.5"/><ellipse cx="18" cy="15" rx="3" ry="2.5"/></svg>
                            {{ __('ui.product.background_music') }}
                        </a>
                        <a data-help-account href="{{ \App\Services\InterfaceLinks::route('help.index') }}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 4 2c-1 .7-1.5 1-1.5 2.5M12 17h.01"/></svg>
                            {{ __('ui.help.title') }}
                        </a>
                        <a href="{{ route('credits') }}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                            {{ __('ui.nav.credits_billing') }}
                        </a>
                        <a href="{{ \App\Services\InterfaceLinks::route('account') }}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            {{ __('ui.nav.account_settings') }}
                        </a>
                        <a href="{{ \App\Services\InterfaceLinks::route('support') }}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                            {{ __('ui.nav.support') }}
                        </a>
                        <div class="sh-nav__drop-divider"></div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                                {{ __('ui.nav.logout') }}
                            </button>
                        </form>
                    </div>
                </div>
            @else
                <a rel="nofollow" href="{{ \App\Services\InterfaceLinks::route('login') }}" class="sh-btn sh-btn--ghost sh-btn--sm sh-nav__desktop-only">{{ __('ui.nav.login') }}</a>
                <a rel="nofollow" href="{{ \App\Services\InterfaceLinks::route('register') }}" class="sh-btn sh-btn--primary sh-btn--sm sh-nav__desktop-only">{{ __('ui.nav.start_free') }}</a>
            @endauth
            <button class="sh-nav__burger" id="sh-burger" aria-label="{{ __('ui.components_labels.menu') }}">
                <span></span><span></span><span></span>
            </button>
        </div>
    </div>
</nav>

<div class="sh-nav__drawer" id="sh-drawer">
    <div class="sh-nav__drawer-inner">
        <a @if(($homeCreateRoute ?? 'create') === 'register')rel="nofollow"@endif data-bed-menu href="{{ \App\Services\InterfaceLinks::route($homeCreateRoute ?? 'create', ['mode' => 'bed']) }}" class="sh-nav__drawer-link">{{ __('ui.product.background_music') }}</a>
        <a data-help-menu href="{{ \App\Services\InterfaceLinks::route('help.index') }}" class="sh-nav__drawer-link">{{ __('ui.help.title') }}</a>
        @auth
            <div class="sh-nav__drawer-user">
                <span class="sh-nav__drawer-avatar">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                <div class="sh-nav__drawer-user-info">
                    <strong>{{ auth()->user()->name }}</strong>
                    <span>@if(app()->isLocale('ar')){{ \App\Services\ArabicCount::phrase('points', (int) auth()->user()->credit_balance) }}@else{{ auth()->user()->credit_balance }} {{ __('ui.home.credits_word') }}@endif</span>
                </div>
            </div>
            <div class="sh-nav__drop-divider"></div>
            <a href="{{ \App\Services\InterfaceLinks::route('create') }}" class="sh-nav__drawer-link {{ request()->routeIs('create*', 'interface.*.create*') ? 'active' : '' }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
                {{ __('seo.titles.create_title') }}
            </a>
            <a href="{{ \App\Services\InterfaceLinks::route('discover') }}" class="sh-nav__drawer-link {{ request()->routeIs('discover*', 'interface.*.discover*') ? 'active' : '' }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                {{ __('ui.nav.discover') }}
            </a>
            <a href="{{ \App\Services\InterfaceLinks::route('dashboard') }}" class="sh-nav__drawer-link {{ request()->routeIs('dashboard', 'interface.*.dashboard') ? 'active' : '' }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                {{ __('ui.nav.my_clips') }}
            </a>
            <a href="{{ route('credits') }}" class="sh-nav__drawer-link {{ request()->routeIs('credits*') ? 'active' : '' }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                {{ __('ui.nav.credits_billing') }}
            </a>
            <a href="{{ \App\Services\InterfaceLinks::route('account') }}" class="sh-nav__drawer-link {{ request()->routeIs('account*', 'interface.*.account*') ? 'active' : '' }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                {{ __('ui.nav.account') }}
            </a>
            <a href="{{ \App\Services\InterfaceLinks::route('support') }}" class="sh-nav__drawer-link {{ request()->routeIs('support', 'interface.*.support') ? 'active' : '' }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                {{ __('ui.nav.support') }}
            </a>
            <div class="sh-nav__drop-divider"></div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="sh-nav__drawer-logout">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    {{ __('ui.nav.logout') }}
                </button>
            </form>
        @else
            <a href="{{ \App\Services\InterfaceLinks::route('home', absolute: false) }}#how" class="sh-nav__drawer-link">{{ __('ui.nav.how_it_works') }}</a>
            <a href="{{ \App\Services\InterfaceLinks::route('discover') }}" class="sh-nav__drawer-link">{{ __('ui.nav.discover') }}</a>
            <a href="{{ \App\Services\InterfaceLinks::route('pricing') }}" class="sh-nav__drawer-link">{{ __('ui.nav.pricing') }}</a>
            <div class="sh-nav__drop-divider"></div>
            <a rel="nofollow" href="{{ \App\Services\InterfaceLinks::route('login') }}" class="sh-nav__drawer-link">{{ __('ui.nav.login') }}</a>
            <a rel="nofollow" href="{{ \App\Services\InterfaceLinks::route('register') }}" class="sh-btn sh-btn--primary sh-btn--sm" style="margin-top:0.5rem;">{{ __('ui.nav.start_free') }}</a>
        @endauth
        <div class="sh-nav__drop-divider"></div>
        @if(count($interfaceLanguages) > 1)
        <div class="sh-nav__drawer-langs">
            @foreach($interfaceLanguages as $code => $language)
                <a @if(request()->routeIs('login', 'interface.*.login', 'register', 'interface.*.register', 'password.*', 'interface.*.password.*')) rel="nofollow" @endif href="{{ \App\Services\InterfaceLinks::switchUrl(request(), $code) }}" class="{{ ($locale ?? 'en') === $code ? 'active' : '' }}">{{ $language['name'] }}</a>
            @endforeach
        </div>
        @endif
    </div>
</div>
<div class="sh-nav__overlay" id="sh-overlay"></div>

<script>
(function(){
    var burger=document.getElementById('sh-burger');
    var drawer=document.getElementById('sh-drawer');
    var overlay=document.getElementById('sh-overlay');
    var langBtn=document.getElementById('sh-lang-btn');
    var langDrop=document.getElementById('sh-lang-drop');
    var avatarBtn=document.getElementById('sh-avatar-btn');
    var avatarDrop=document.getElementById('sh-avatar-drop');
    function closeAll(){
        if(langDrop) langDrop.classList.remove('open');
        if(langBtn) langBtn.setAttribute('aria-expanded', 'false');
        if(avatarDrop) avatarDrop.classList.remove('open');
        if(avatarBtn) avatarBtn.setAttribute('aria-expanded', 'false');
    }
    function closeDrawer(){
        if(drawer) drawer.classList.remove('open');
        if(overlay) overlay.classList.remove('open');
        if(burger) burger.classList.remove('open');
    }
    if(burger) burger.addEventListener('click',function(e){
        e.stopPropagation();
        drawer.classList.toggle('open');
        overlay.classList.toggle('open');
        burger.classList.toggle('open');
    });
    if(overlay) overlay.addEventListener('click', closeDrawer);
    if(langBtn) langBtn.addEventListener('click',function(e){
        e.stopPropagation();
        var wasOpen = langDrop.classList.contains('open');
        closeAll();
        if (!wasOpen) { langDrop.classList.add('open'); langBtn.setAttribute('aria-expanded', 'true'); }
    });
    if(avatarBtn) avatarBtn.addEventListener('click',function(e){
        e.stopPropagation();
        var wasOpen = avatarDrop.classList.contains('open');
        closeAll();
        if (!wasOpen) { avatarDrop.classList.add('open'); avatarBtn.setAttribute('aria-expanded', 'true'); }
    });
    document.addEventListener('click', function(e) {
        if (!e.target.closest('#sh-lang-wrap, #sh-avatar-wrap')) closeAll();
    });
    document.addEventListener('keydown', function(e) {
        if (e.key !== 'Escape') return;
        var button = langDrop && langDrop.classList.contains('open') ? langBtn
            : avatarDrop && avatarDrop.classList.contains('open') ? avatarBtn : null;
        if (button) { closeAll(); button.focus(); e.preventDefault(); }
    });
})();
</script>
