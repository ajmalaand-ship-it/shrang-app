<form method="POST" action="{{ route('credits.buy') }}" @if($autoSubmit ?? false) id="resume-credit-purchase" @endif>
    @csrf
    <input type="hidden" name="checkout_attempt" value="{{ \Illuminate\Support\Str::uuid() }}">
    <input type="hidden" name="package_id" value="{{ $package->id }}">
    <button type="submit" class="sh-btn sh-btn--primary sh-btn--full">
        @isset($offerPrice)
            <span dir="ltr"><bdi>{{ $offerPrice }}</bdi> · <bdi>{{ __('offer.buy') }}</bdi></span>
        @else
            {{ __('ui.credits.buy_package', ['name' => $package->displayName()]) }}
        @endisset
    </button>
</form>
@once
    <script>
        let startingCheckout = false;
        window.addEventListener('pageshow', () => { startingCheckout = false; });
        document.addEventListener('submit', event => {
            const form = event.target;
            if (form.action !== @js(route('credits.buy'))) return;
            if (event.defaultPrevented) return;
            if (startingCheckout) return event.preventDefault();
            startingCheckout = true;
            try {
                const reelKey = @js('shrang.reelUpgrade.'.auth()->id());
                const from = new URL(location.href).searchParams.get('from');
                if (form.closest('.studio-badge-dialog') || from === 'reel') {
                    const draft = JSON.parse(sessionStorage.getItem(reelKey));
                    if (draft && !draft.pack && draft.expires > Date.now()) {
                        draft.pack = form.elements.package_id.value;
                        sessionStorage.setItem(reelKey, JSON.stringify(draft));
                    }
                } else {
                    sessionStorage.removeItem(reelKey);
                }
                const key = @js('shrang.returnToCreate.'.auth()->id());
                const origin = @js('shrang.createOrigin.'.auth()->id());
                const previous = JSON.parse(sessionStorage.getItem(key));
                const retry = @js(request()->boolean('cancelled')) && previous?.expires > Date.now();
                sessionStorage.removeItem(key);
                const referringPage = document.referrer ? new URL(document.referrer) : null;
                const path = referringPage?.origin === location.origin ? referringPage.pathname : '';
                const saved = sessionStorage.getItem(origin);
                const viaEditor = saved && path === new URL(saved, location.origin).pathname;
                const offer = form.closest('#song-offer');
                const returning = offer || ['create','result'].includes(from) || retry || viaEditor;
                const source = offer?.dataset.source || (viaEditor && path.includes('/studio/') ? 'studio'
                    : from === 'create' || retry || viaEditor ? 'create'
                    : from === 'result' || /\/(studio|progress)\//.test(path) ? 'result'
                    : form.closest('#home-pricing') ? 'home' : 'pricing');
                window.shrangConversion?.('checkout_started', source);
                if (!returning) return;
                const url = retry && !offer ? previous.url : saved;
                if (url) sessionStorage.setItem(key, JSON.stringify({url, pack: form.elements.package_id.value, expires: Date.now() + 86400000}));
                sessionStorage.removeItem(origin);
            } catch { /* No storage is required for checkout. */ }
        });
    </script>
@endonce
