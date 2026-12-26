@php
    $page = $fullOffer ?? false;
    $member = auth()->user();
    $billing = app(\App\Services\CreditService::class);
    $minimum = $billing->minimumSongCost();
    $available = $songSpendable ?? $regenerationSpendable ?? $billing->spendableBalance($member);
    $bedCost = app(\App\Services\AdminSettingsService::class)->creditCost('bed');
    $action = request()->query('mode') === 'bed' ? 'bed' : 'song';
    $needed = $action === 'bed' ? $bedCost : $minimum;
    $headings = $lines = [];
    foreach (['song', 'cover', 'bed'] as $kind) {
        $headings[$kind] = __('offer.'.$kind.'_need');
        $lines[$kind] = __('offer.'.$kind.'_line');
    }
    $headings['reel'] = str_replace(':cost', ':needed', __('ui.credits_messages.insufficient_credits_you_need_cost_credits_but'));
    $lines['reel'] = __('reel_photo.make');
    $headings['narration'] = __('narration.need');
    $lines['narration'] = __('narration.line');
    $verify = !$member->hasVerifiedEmail();
    $studio = request()->routeIs('studio.show', 'interface.*.studio.show');
    $creating = request()->routeIs('create', 'interface.*.create');
@endphp
@if($page || $studio || $creating || $available < $minimum || $available < $bedCost)
    <style>
        #song-offer {box-sizing:border-box;width:min(94vw,29rem);max-width:100%;padding:1rem;text-align:center;
            color:#fff;background:#171411;border:1px solid #675d54;border-radius:1.2rem;line-height:1.45;overflow-wrap:anywhere}
        dialog#song-offer {margin:auto;max-height:96dvh;overflow:auto}
        section#song-offer {margin-inline:auto}
        #song-offer::backdrop {background:rgba(0,0,0,.74)}
        #song-offer h2 {font-size:1.25rem;line-height:1.4;margin:0 0 .35rem;letter-spacing:normal}
        #song-offer [data-action-line] {color:#e6ded6;margin:0 0 .8rem;font-size:.94rem;line-height:1.45}
        #song-offer .offer-packs {display:grid;gap:.5rem}
        #song-offer .offer-pack {display:grid;grid-template-columns:minmax(0,1fr) 42%;align-items:center;
            text-align:start;gap:.45rem;padding:.65rem;background:#26211e;border:1px solid #594c43;border-radius:.85rem}
        #song-offer .offer-pack strong {display:block;font-size:1.22rem;line-height:1.35}
        #song-offer .offer-pack p,#song-offer .offer-pack small {display:block;color:#e1d8ce;font-size:.83rem;line-height:1.4;margin:0!important}
        #song-offer form {margin:0;min-width:0}
        #song-offer .sh-btn {width:100%;min-height:48px;height:auto;white-space:normal;line-height:1.3;padding:.45rem .25rem;
            background:#ff892d;color:#211408;border:0;font-size:.94rem;font-weight:750;letter-spacing:normal;transform:none}
        #song-offer .offer-links {display:flex;gap:.65rem;justify-content:space-around;margin-top:.5rem}
        #song-offer :is(a,.offer-later) {display:inline-flex;align-items:center;justify-content:center;font:inherit;
            font-size:.94rem;min-height:44px;background:none;border:0;color:#ffb574;cursor:pointer}
        #song-offer .offer-later {color:#eee6df}
        @media(max-width:600px) {
            .sh-page-wrap:has(>section#song-offer) {padding:.65rem}
            #song-offer {padding:.75rem}
            #song-offer .offer-pack {padding:.5rem}
        }
    </style>
    @if($page)
        <section id="song-offer" data-source="create">
    @else
        <dialog id="song-offer" aria-labelledby="offer-title">
    @endif
        @php($restricted = !$verify && app(\App\Services\CheckoutLocation::class)->blocked(request()))
        @if($verify)
            <p>{{ app(\App\Services\SignupBonusService::class)->message('pending', $member) }}</p>
            <a href="{{ route('verification.notice') }}">{{ __('ui.auth_labels.verify_your_email') }}</a>
        @elseif($restricted)
            <p>{{ __('checkout.restricted') }}</p>
        @else
            <h2 id="offer-title">{{ $available > 0 ? __('offer.'.$action.'_need', ['needed'=>$needed, 'balance'=>$available]) : __('offer.title') }}</h2>
            <p data-action-line>{{ $lines[$action] }}</p>
            <div class="offer-packs" data-credit-offer>
                @php($offers = \App\Models\CreditPackage::offerPackages($member))
                @foreach($offers as $offerPack)
                    <div class="offer-pack">
                        <div>
                            <strong>{{ \App\Services\ArabicCount::points($offerPack->credits, 'ui.home.credits_word', group: true) }}</strong>
                            @include('partials.package-song-count', ['packageCredits'=>$offerPack->credits])
                            <small>{{ $offerPack->displayName() }}</small>
                        </div>
                        @include('partials.buy-credit-package', ['package'=>$offerPack, 'offerPrice'=>\App\Services\InterfaceFormat::price($offerPack->price_cents, $offerPack->currency), 'autoSubmit'=>false])
                    </div>
                @endforeach
            </div>
        @endif
        <div class="offer-links">
            @if(!$verify && !$restricted && ($offers->count() !== 3 || \App\Models\CreditPackage::where('is_active', true)->count() !== 3))
                <a data-other-packs href="{{ route('credits', ['from'=>$studio ? 'result' : 'create']) }}">{{ __('offer.packs') }}</a>
            @endif
            @if($page)
                <a class="offer-later" href="{{ \App\Services\InterfaceLinks::route('dashboard') }}">{{ __('offer.later') }}</a>
            @else
                <button type="button" class="offer-later" onclick="this.closest('dialog').close()">{{ __('offer.later') }}</button>
            @endif
        </div>
    @if($page)
        </section>
    @else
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
        const title = offer.querySelector('#offer-title');
        const headings = @js($headings);
        const lines = @js($lines);
        window.showCreditOffer = (source, url = here, duration = null, cost = @js($minimum)) => {
            if (title) {
                const balance = Number(document.querySelector('#create-v2-song-form')?.dataset.spendableBalance
                    ?? document.querySelector('[data-available]')?.dataset.available ?? @js($available));
                const action = ['cover','reel'].includes(source) ? source : ['bed','narration'].includes(duration) ? duration : 'song';
                title.textContent = balance > 0
                    ? headings[action].replace(':needed', cost).replace(':balance', balance)
                    : @js(__('offer.title'));
                offer.querySelector('[data-action-line]').textContent = lines[action];
            }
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
            else if (el.closest('[data-reel-flow]') && balance < Number(el.dataset.charge)) source = 'reel';
            else if (balance < Number(el.dataset.charge)) source = (el.dataset.changeCard || el.dataset.changeKind) === 'studio-cover' ? 'cover' : 'version';
            else if (((entering || el.form?.id === 'studio-reuse-lyrics') && balance < @js($minimum))
                || (bed && balance < @js($bedCost))) {
                source = @js($studio) ? 'studio' : 'create';
            }
            if (!source || !offer.showModal) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            const full = el.name === 'full_song';
            const amount = full ? @js(app(\App\Services\AdminSettingsService::class)->songCreditCost(180))
                : bed ? @js($bedCost) : el.dataset.charge;
            window.showCreditOffer(source, entering && !@js($studio) ? url.pathname + url.search : here,
                full ? 180 : bed ? 'bed' : null, amount);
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
        offer.querySelectorAll('form').forEach(form => form.addEventListener('submit', remember));
        offer.querySelector('[data-other-packs]')?.addEventListener('click', remember);
    })();
    </script>
@endif
