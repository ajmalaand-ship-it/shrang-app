@php
    $measurement = app(\App\Services\GoogleMeasurement::class);
    $pixelId = trim((string) config('analytics.meta_pixel_id'));
    $measurementConsent = $measurement->consent(request());
@endphp
<link rel="stylesheet" href="{{ asset('css/google-measurement.css') }}?v={{ filemtime(public_path('css/google-measurement.css')) }}">
<script>
(function (w, d, consent, events, config) {
    const dataLayer = w.dataLayer = w.dataLayer || [];
    w.gtag = w.gtag || function gtag() { dataLayer.push(arguments); };
    const gtag = w.gtag;
    let allowed = (consent.choice || consent.default) === 'granted';
    const checkoutKey = @js('shrang.conversion.checkout.'.auth()->id());
    function syncConsent() {
        const choice = d.cookie.match(/(?:^|;\s*)shrang_measurement_consent=(granted|denied)(?:;|$)/)?.[1] || consent.default;
        if ((choice === 'granted') === allowed) return;
        allowed = choice === 'granted';
        gtag('consent', 'update', signals(choice));
        @if($pixelId !== '')
        if (w.fbq && !config.internal) w.fbq('consent', allowed ? 'grant' : 'revoke');
        @endif
        if (config.openai && w.oaiq && !config.internal) w.oaiq('consent', allowed);
        if (!allowed) clearSignals();
        else observeInvites();
    }
    w.addEventListener('focus', syncConsent);
    d.addEventListener('visibilitychange', syncConsent);
    w.addEventListener('storage', e => { if (e.key === 'shrang.measurement.changed') syncConsent(); });
    d.addEventListener('shrang:offers-updated', observeInvites);
    const sources = ['create', 'home', 'result', 'pricing', 'studio', 'cover', 'version', 'length'];
    // Short-lived first-party suppression only. Neither the scope nor the timestamp goes to GA.
    const onceKey = 'shrang.journey.v1';
    const scope = @js(auth()->check() ? substr(hash_hmac('sha256', 'journey:'.auth()->id(), config('app.key')), 0, 20) : 'guest');
    function clearSignals() {
        try { localStorage.removeItem(onceKey); } catch {}
        try { sessionStorage.removeItem(checkoutKey); } catch {}
    }
    function claim(name, source, ttl) {
        try {
            const now = Date.now();
            const saved = JSON.parse(localStorage.getItem(onceKey) || '{}');
            const stamps = saved?.scope === scope ? saved.stamps || {} : {};
            const key = name + '.' + source;
            if (stamps[key] > now && stamps[key] <= now + ttl) return false;
            for (const k of Object.keys(stamps)) if (stamps[k] <= now) delete stamps[k];
            stamps[key] = now + ttl;
            localStorage.setItem(onceKey, JSON.stringify({scope, stamps}));
            return true;
        } catch { return false; }
    }
    const names = ['invite_visible', 'invite_selected', 'checkout_started', 'credit_shortfall', 'checkout_cancelled', 'purchase_return'];
    w.shrangConversion = (name, source) => {
        syncConsent();
        if (!allowed || config.internal || !sources.includes(source) || !names.includes(name)) return;
        let returned = '';
        try {
            if (name === 'checkout_started') sessionStorage.setItem(checkoutKey, JSON.stringify({source, scope, time:Date.now()}));
            if (['checkout_cancelled','purchase_return'].includes(name)) {
                const start = JSON.parse(sessionStorage.getItem(checkoutKey));
                sessionStorage.removeItem(checkoutKey);
                if (start?.scope !== scope || !sources.includes(start?.source) || !(start.time > Date.now() - 86400000)) return;
                source = start.source;
                returned = '.' + start.time;
            }
        } catch { return; }
        const passive = name === 'invite_visible' || name === 'credit_shortfall';
        const send = () => {
            syncConsent();
            if (!allowed || config.internal) return;
            // Taps remain separate interactions. A Checkout request is not a confirmed hosted session.
            const ttl = returned ? 86400000 : passive ? 1800000 : name === 'invite_selected' ? 0 : 2000;
            if (ttl && !claim(name + returned, source, ttl)) return;
            gtag('event', name, {surface:source});
            if (['invite_visible','invite_selected'].includes(name) && ['create','studio','length','cover','version'].includes(source)) {
                gtag('event', name + '_' + source, {surface:source});
            }
        };
        if ((passive || returned) && w.navigator.locks) w.navigator.locks.request(onceKey, send).catch(() => {});
        else send();
    };
    const seen = new WeakSet();
    function observeInvites() {
        if (!allowed || !w.IntersectionObserver) return;
        const observer = new IntersectionObserver(entries => entries.forEach(entry => {
            if (!allowed || !entry.isIntersecting || seen.has(entry.target)) return;
            seen.add(entry.target);
            observer.unobserve(entry.target);
            w.shrangConversion('invite_visible', entry.target.dataset.invite);
        }));
        d.querySelectorAll('[data-invite]').forEach(link => observer.observe(link));
    }
    d.addEventListener('DOMContentLoaded', observeInvites);
    d.addEventListener('click', event => {
        const link = event.target.closest('[data-invite], [data-balance-link], [data-credit-offer] a');
        if (link && !link.closest('#song-offer')) w.shrangConversion('invite_selected', link.dataset.invite || 'create');
    });
    function signals(state) {
        return {
            ad_storage: state,
            analytics_storage: state,
            ad_user_data: state,
            ad_personalization: 'denied'
        };
    }

    // HTML polling and automatic Studio/Create returns must not consume orders.
    const pendingPurchase = events.some(item => item.event === 'purchase_pending');
    events = events.filter(item => item.event !== 'purchase_pending');
    const ready = new Set();
    const busy = new Set();
    const dispatched = new Set();
    let visiblePage = false;
    async function orderRequest(channel, ack) {
        const response = await fetch('/account/order-events', {
            method: 'POST', credentials: 'same-origin', redirect: 'error', cache: 'no-store',
            keepalive: !!ack,
            headers: {'Content-Type': 'application/json', Accept: 'application/json',
                'X-CSRF-TOKEN': d.querySelector('meta[name="csrf-token"]').content},
            body: JSON.stringify({channel, ack})
        });
        if (!response.ok) throw new Error('Order event unavailable');
        return response.json();
    }
    async function deliver(channel) {
        if (!pendingPurchase || !visiblePage || !ready.has(channel) || busy.has(channel)
            || d.visibilityState === 'hidden' || d.prerendering) return;
        syncConsent();
        if (!allowed || config.internal) return;
        busy.add(channel);
        let retry;
        try {
            const result = await orderRequest(channel);
            retry = result.retry;
            syncConsent();
            if (!allowed || !visiblePage || d.visibilityState === 'hidden') return;
            for (const {value, amount, currency, transaction_id} of result.events) {
                const key = 'purchase.' + channel + '.' + transaction_id;
                let queued = dispatched.has(key);
                try { queued ||= sessionStorage.getItem(key) === '1'; } catch {}
                if (queued) continue;
                if (channel === 'google') {
                    const purchase = {value, currency, transaction_id};
                    gtag('event', 'purchase', purchase);
                    if (config.purchase) gtag('event', 'conversion', {...purchase, send_to: config.purchase});
                }
                @if($pixelId !== '')
                if (channel === 'meta') w.fbq('track', 'Purchase', {value, currency}, {eventID: transaction_id});
                @endif
                if (channel === 'openai') {
                    w.oaiq('measure', 'order_created', {type: 'contents', amount, currency}, {event_id: transaction_id});
                }
                dispatched.add(key);
                try { sessionStorage.setItem(key, '1'); } catch {}
            }
            if (result.batch) await orderRequest(channel, result.batch);
        } catch {
            retry = 31;
        } finally {
            busy.delete(channel);
            if (retry && allowed && visiblePage) w.setTimeout(() => deliver(channel), retry * 1000);
        }
    }
    function tagReady(channel) {
        ready.add(channel);
        deliver(channel);
    }
    if (pendingPurchase) {
        w.addEventListener('pageshow', () => { visiblePage = true; ready.forEach(deliver); });
        w.addEventListener('pagehide', () => { visiblePage = false; });
        d.addEventListener('visibilitychange', () => ready.forEach(deliver));
    }

    gtag('consent', 'default', signals(consent.default));
    gtag('set', 'ads_data_redaction', true);
    if (consent.choice) gtag('consent', 'update', signals(consent.choice));
    if (!config.internal && (consent.choice || consent.default) === 'granted') {
        for (const {event, ...parameters} of events) {
            const destination = event === 'sign_up' ? config.signup : config.purchase;
            if (event === 'sign_up') gtag('event', event);
            else gtag('event', event, parameters);

            if (destination) gtag('event', 'conversion', {...parameters, send_to: destination});
        }
    }

    let loaded = false;
    function loadTag() {
        if (loaded || config.internal) return;
        loaded = true;
        if (config.openai && !w.oaiq) {
            const queue = w.oaiq = function () { queue.q.push(arguments); };
            queue.q = [];
            queue('consent', true);
            queue('init', {pixelId: config.openai, debug: config.openaiDebug});
            const sdk = d.createElement('script');
            sdk.async = true;
            sdk.referrerPolicy = 'no-referrer';
            sdk.onload = () => tagReady('openai');
            sdk.src = 'https://bzrcdn.openai.com/sdk/oaiq.min.js';
            d.head.appendChild(sdk);
        }
        dataLayer.push({'gtm.start': Date.now(), event: 'gtm.js'});
        const tag = d.createElement('script');
        tag.onload = () => tagReady('google');
        tag.async = true;
        tag.referrerPolicy = 'no-referrer';
        tag.src = 'https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(config.container);
        d.head.appendChild(tag);
        @if($pixelId !== '')
        // Share the server-claimed conversion batch and the tag's once-per-page guard.
        const pixelId = @js($pixelId);
        if (!w.fbq) {
            const queue = w.fbq = function () {
                if (queue.callMethod) queue.callMethod.apply(queue, arguments);
                else queue.queue.push(arguments);
            };
            w._fbq = w._fbq || queue;
            queue.push = queue;
            queue.loaded = true;
            queue.version = '2.0';
            queue.queue = [];
            const pixel = d.createElement('script');
            pixel.onload = () => tagReady('meta');
            pixel.async = true;
            pixel.referrerPolicy = 'no-referrer';
            pixel.src = 'https://connect.facebook.net/en_US/fbevents.js';
            d.head.appendChild(pixel);
        }
        const fbq = w.fbq;
        if (fbq.callMethod) tagReady('meta');
        fbq('set', 'autoConfig', false, pixelId);
        fbq('init', pixelId);
        fbq('track', 'PageView');
        for (const {event, value, currency, transaction_id} of events) {
            if (event === 'sign_up') fbq('track', 'CompleteRegistration');
            if (event === 'purchase') fbq('track', 'Purchase', {value, currency}, {eventID: transaction_id});
        }
        @endif
    }
    if ((consent.choice || consent.default) === 'granted') loadTag();

    d.addEventListener('click', function (event) {
        const target = event.target.closest('[data-measurement-choice], [data-measurement-settings]');
        if (!target) return;
        const banner = d.getElementById('measurement-consent');
        const choice = target.dataset.measurementChoice;
        if (!choice) {
            banner.hidden = false;
            banner.querySelector('button').focus();
            return;
        }
        d.cookie = 'shrang_measurement_consent=' + choice + '; Max-Age=15552000; Path=/; SameSite=Lax'
            + (location.protocol === 'https:' ? '; Secure' : '');
        gtag('consent', 'update', signals(choice));
        allowed = choice === 'granted';
        @if($pixelId !== '')
        if (!allowed && w.fbq && !config.internal) w.fbq('consent', 'revoke');
        @endif
        if (!allowed && config.openai && w.oaiq && !config.internal) w.oaiq('consent', false);
        try { localStorage.setItem('shrang.measurement.changed', String(Date.now())); } catch {}
        if (allowed) observeInvites();
        else clearSignals();
        banner.hidden = true;
        if (choice === 'granted' && !config.authenticated && !Array.from(new URLSearchParams(location.search).keys()).some(key => key.startsWith('utm_'))) {
            loadTag();
        } else {
            // Apply the consent choice server-side and unload any tag that was running before decline.
            location.reload();
        }
    });
})(window, document, {{ \Illuminate\Support\Js::from($measurementConsent) }}, {!! \App\Services\GoogleMeasurement::EVENTS_PLACEHOLDER !!},
    {{ \Illuminate\Support\Js::from([
        'openai' => trim((string) config('analytics.openai_pixel_id')),
        'openaiDebug' => (bool) config('analytics.openai_debug'),
        'container' => config('analytics.gtm_id'),
        'signup' => config('analytics.signup_conversion'),
        'purchase' => config('analytics.purchase_conversion'),
        'authenticated' => auth()->check(),
        'internal' => \App\Services\ReportAccounts::internal(auth()->user()),
    ]) }});
</script>
