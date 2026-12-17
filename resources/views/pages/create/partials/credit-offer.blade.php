@if(app(\App\Services\CheckoutLocation::class)->blocked(request()))
    <p class="sh-text-muted">{{ __('checkout.restricted') }}</p>
@else
    @php
        $preferred = \App\Models\CreditPackage::recommendedFor(auth()->user());
        $offers = [];
        $covered = 0;
        if ($preferred) {
            $packs = \App\Models\CreditPackage::where('is_active', true)->where('currency', $preferred->currency)
                ->orderBy('price_cents')->orderBy('sort_order')->get()
                ->sortBy(fn ($pack) => [$pack->price_cents, $pack->is($preferred) ? 0 : 1]);
            foreach ($packs as $pack) {
                if ($pack->credits > $covered && $pack->price_cents > 0) {
                    $offers[] = $pack;
                    $covered = $pack->credits;
                }
            }
        }
    @endphp
    <div data-credit-offer style="text-align:center;margin-block:1rem;">
        @foreach($offers as $offer)
            <div data-pack-credits="{{ $offer->credits }}" @if(!$loop->first) hidden @endif>
                @include('partials.credit-pack', ['package' => $offer, 'buyOnly' => true])
            </div>
        @endforeach
        <a href="{{ route('credits', ['from' => 'create']) }}" style="display:block;padding:.75rem;">{{ __('checkout.all_packs') }}</a>
    </div>
    <script>
        (() => {
            const offer = document.currentScript.previousElementSibling;
            function rememberCreate(event) {
                try {
                    const key = @js('shrang.createOrigin.'.auth()->id());
                    if (!document.dispatchEvent(new Event('shrang:save-create', {cancelable:true}))) throw new Error();
                    sessionStorage.setItem(key, location.pathname);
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
                    // Without tab storage keep the original editor open.
                    const target = event.target.closest('a, form');
                    if (target) {
                        target.target = '_blank';
                        target.rel = 'noopener';
                    }
                }
            }
            document.addEventListener('click', event => {
                if (event.target.closest('[data-credit-route], [data-credit-offer] a, .sh-nav__credits-pill')) rememberCreate(event);
            });
            offer.addEventListener('submit', rememberCreate);
            const cards = [...offer.querySelectorAll('[data-pack-credits]')];
            // Keep only the selected Checkout form in the active dialog.
            cards.slice(1).forEach(card => card.remove());
            offer.addEventListener('shortage', event => {
                const sufficient = cards.find(card => Number(card.dataset.packCredits) >= event.detail);
                const current = offer.querySelector('[data-pack-credits]');
                if (current === sufficient) return;
                current?.remove();
                if (sufficient) {
                    sufficient.hidden = false;
                    offer.prepend(sufficient);
                }
            });
        })();
    </script>
@endif
