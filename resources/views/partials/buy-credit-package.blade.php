<form method="POST" action="{{ route('credits.buy') }}" @if($autoSubmit ?? false) id="resume-credit-purchase" @endif>
    @csrf
    <input type="hidden" name="package_id" value="{{ $package->id }}">
    <button type="submit" class="sh-btn sh-btn--primary sh-btn--full">
        {{ __('ui.credits.buy_package', ['name' => $package->displayName()]) }}
    </button>
</form>
@once
    <script>
        document.addEventListener('submit', event => {
            const form = event.target;
            if (form.action !== @js(route('credits.buy'))) return;
            try {
                const reelKey = @js('shrang.reelUpgrade.'.auth()->id());
                const from = new URL(location.href).searchParams.get('from');
                if (form.closest('[data-upgrade-dialog]') || from === 'reel') {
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
                sessionStorage.removeItem(key);
                if (!form.closest('[data-credit-offer]') && new URL(location.href).searchParams.get('from') !== 'create') return;
                const url = sessionStorage.getItem(origin);
                if (url) sessionStorage.setItem(key, JSON.stringify({url, pack: form.elements.package_id.value, expires: Date.now() + 86400000}));
                sessionStorage.removeItem(origin);
            } catch { /* No storage is required for checkout. */ }
        });
    </script>
@endonce
