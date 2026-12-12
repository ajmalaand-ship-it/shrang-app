@if(app(\App\Services\CheckoutLocation::class)->blocked(request()))
    <p class="sh-text-muted">{{ __('checkout.restricted') }}</p>
@else
    @php($offer = \App\Models\CreditPackage::recommendedFor(auth()->user()))
    <div data-credit-offer style="text-align:center;margin-block:1rem;">
        @if($offer)
            <strong>{{ $offer->displayName() }} · {{ \App\Services\InterfaceFormat::price($offer->price_cents, $offer->currency) }}</strong>
            <p class="sh-text-muted" style="margin-block:.35rem .85rem;">{{ \App\Services\ArabicCount::points($offer->credits, 'ui.home.credits_word', true) }}</p>
            @include('partials.buy-credit-package', ['package' => $offer])
        @endif
        <a href="{{ route('credits', ['from' => 'create']) }}" style="display:block;padding:.75rem;">{{ __('checkout.all_packs') }}</a>
    </div>
    <script>
        (() => {
            const offer = document.currentScript.previousElementSibling;
            function rememberCreate() {
                try {
                    const key = @js('shrang.createOrigin.'.auth()->id());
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
                } catch { /* The purchase can still continue. */ }
            }
            offer.querySelector('a').addEventListener('click', rememberCreate);
            offer.querySelector('form')?.addEventListener('submit', rememberCreate);
        })();
    </script>
@endif
