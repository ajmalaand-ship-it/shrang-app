@php
    $page = $fullOffer ?? false;
    $member = auth()->user();
    $billing = app(\App\Services\CreditService::class);
    $minimum = $billing->minimumSongCost();
    $available = $songSpendable ?? $regenerationSpendable ?? $billing->spendableBalance($member);
    $verify = !$member->hasVerifiedEmail();
    $studio = request()->routeIs('studio.show', 'interface.*.studio.show');
    $creating = request()->routeIs('create', 'interface.*.create');
@endphp
@if($page || $studio || $creating || $available < $minimum || $available < app(\App\Services\AdminSettingsService::class)->creditCost('bed'))
    @php($deal = $verify ? null : \App\Models\CreditPackage::songOffer($member))
    <style>
        #song-offer {box-sizing:border-box;width:min(92vw,28rem);padding:clamp(1.15rem,5vw,2rem);text-align:center;border:1px solid var(--sh-border);border-radius:1.2rem;background:var(--sh-card,#19191e);color:var(--sh-text,#fff);margin:auto;line-height:1.6}
        #song-offer::backdrop {background:rgba(0,0,0,.7)}
        #song-offer h2 {font-size:1.45rem;line-height:1.35;margin:0 0 1rem}
        #song-offer small {display:block;margin:.65rem auto 1.4rem}
        #song-offer .sh-btn {white-space:normal;height:auto;min-height:46px}
        #song-offer a {display:block;margin-top:.7rem;padding:.45rem;color:var(--sh-orange)}
    </style>
    @if($page)
        <section id="song-offer" data-source="create">
    @else
        <dialog id="song-offer" aria-labelledby="offer-title">
    @endif
        @if($verify)
            <p>{{ app(\App\Services\SignupBonusService::class)->message('pending', $member) }}</p>
            <a href="{{ route('verification.notice') }}">{{ __('ui.auth_labels.verify_your_email') }}</a>
        @elseif(app(\App\Services\CheckoutLocation::class)->blocked(request()))
            <p>{{ __('checkout.restricted') }}</p>
        @else
            <h2 id="offer-title">{{ __('offer.title') }}</h2>
            @if($deal)
                <div data-credit-offer>
                    <strong>{{ $deal['credits'] }} · <bdi>{{ $deal['price'] }}</bdi> · {{ __('offer.count', $deal) }}</strong>
                    <small class="sh-text-muted">{{ __('offer.note') }}</small>
                    @include('partials.buy-credit-package', ['package'=>$deal['package'], 'offerButton'=>__('offer.buy', $deal)])
                </div>
            @endif
            <a data-other-packs href="{{ route('credits', ['from'=>$studio ? 'result' : 'create']) }}">{{ __('offer.packs') }}</a>
        @endif
        @if($page)
            <a href="{{ \App\Services\InterfaceLinks::route('dashboard') }}">{{ __('offer.later') }}</a>
        </section>
        @else
            <button type="button" class="sh-btn sh-btn--ghost" onclick="this.closest('dialog').close()">{{ __('offer.later') }}</button>
        </dialog>
        @endif
    <script>
    (() => {
        const offer = document.getElementById('song-offer');
        if (offer.tagName === 'SECTION' && offer.querySelector('form')) {
            window.shrangConversion?.('credit_shortfall','create');
            window.shrangConversion?.('invite_visible','create');
        }
        const here = location.pathname + location.search;
        let destination = here;
        window.showCreditOffer = (source, url = here) => {
            destination = url;
            offer.dataset.source = source;
            offer.showModal();
            if (!offer.querySelector('form')) return;
            window.shrangConversion?.('credit_shortfall', source);
            window.shrangConversion?.('invite_visible', source);
        };
        document.addEventListener('click', event => {
            const el = event.target.closest('a,button');
            if (!el || offer.contains(el)) return;
            const url = el.href && new URL(el.href, location.href);
            const balance = Number(document.querySelector('[data-available]')?.dataset.available
                ?? document.querySelector('#create-v2-wizard')?.dataset.spendableBalance ?? @js($available));
            const entering = url && url.origin === location.origin && /^\/(?:fa-ir\/)?create$/.test(url.pathname);
            const bed = el.matches('[data-choice="bed"],[data-start-bed]') || (entering && url.searchParams.get('mode') === 'bed');
            let source;
            if (el.matches('[data-get-credits]')) {
                window.shrangConversion?.('invite_selected', 'studio');
                source = 'studio';
            } else if (el.name === 'full_song' && balance < @js(app(\App\Services\AdminSettingsService::class)->songCreditCost(180))) source = 'version';
            else if (balance < Number(el.dataset.charge)) source = (el.dataset.changeCard || el.dataset.changeKind) === 'studio-cover' ? 'cover' : 'version';
            else if (((entering || el.form?.id === 'studio-reuse-lyrics') && balance < @js($minimum))
                || (bed && balance < @js(app(\App\Services\AdminSettingsService::class)->creditCost('bed')))) {
                source = @js($studio) ? 'studio' : 'create';
            }
            if (!source || !offer.showModal) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            window.showCreditOffer(source, entering && !@js($studio) ? url.pathname + url.search : here);
        }, true);
        function remember(event) {
            const source = offer.dataset.source || 'create';
            if (!event.currentTarget.matches('.sh-nav__credits-pill')) {
                window.shrangConversion?.('invite_selected', source);
            }
            try {
                const key = @js('shrang.createOrigin.'.auth()->id());
                if (!document.dispatchEvent(new Event('shrang:save-create', {cancelable:true}))) throw new Error();
                sessionStorage.setItem(key, destination);
                const legacyKey = @js('shrang.returnToCreate.'.auth()->id().'.legacy');
                sessionStorage.removeItem(legacyKey);
                const active = document.querySelector('.create-form-card--active form[data-action-type]');
                if (active && document.querySelector('#create-step-2')?.offsetHeight) {
                    const fields = {};
                    for (const name of ['language', 'style', 'lyrics', 'voice', 'creative_direction', 'purpose', 'mood', 'description', 'title']) {
                        if (active.elements[name]) fields[name] = active.elements[name].value;
                    }
                    sessionStorage.setItem(legacyKey, JSON.stringify({mode: active.dataset.actionType, fields}));
                }
            } catch {
                event.currentTarget.target = '_blank';
                event.currentTarget.rel = 'noopener';
            }
        }
        if (@js($creating || $studio)) {
            document.querySelector('.sh-nav__credits-pill')?.addEventListener('click', remember);
        }
        offer.querySelector('form')?.addEventListener('submit', remember);
        offer.querySelector('[data-other-packs]')?.addEventListener('click', remember);
    })();
    </script>
@endif
