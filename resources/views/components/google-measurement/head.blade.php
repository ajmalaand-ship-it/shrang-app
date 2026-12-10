@php
    $measurement = app(\App\Services\GoogleMeasurement::class);
    $measurementConsent = $measurement->consent(request());
@endphp
<link rel="stylesheet" href="{{ asset('css/google-measurement.css') }}?v={{ filemtime(public_path('css/google-measurement.css')) }}">
<script>
(function (w, d, consent, events, config) {
    const dataLayer = w.dataLayer = w.dataLayer || [];
    w.gtag = w.gtag || function gtag() { dataLayer.push(arguments); };
    const gtag = w.gtag;
    function signals(state) {
        return {
            ad_storage: state,
            analytics_storage: state,
            ad_user_data: state,
            ad_personalization: 'denied'
        };
    }

    gtag('consent', 'default', signals(consent.default));
    gtag('set', 'ads_data_redaction', true);
    if (consent.choice) gtag('consent', 'update', signals(consent.choice));
    if ((consent.choice || consent.default) === 'granted') {
        for (const {event, ...parameters} of events) {
            const destination = event === 'sign_up' ? config.signup : config.purchase;
            if (event === 'sign_up') gtag('event', event);
            else gtag('event', event, parameters);

            if (destination) gtag('event', 'conversion', {...parameters, send_to: destination});
        }
    }

    let loaded = false;
    function loadTag() {
        if (loaded) return;
        loaded = true;
        dataLayer.push({'gtm.start': Date.now(), event: 'gtm.js'});
        const tag = d.createElement('script');
        tag.async = true;
        tag.referrerPolicy = 'no-referrer';
        tag.src = 'https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(config.container);
        d.head.appendChild(tag);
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
        'container' => config('analytics.gtm_id'),
        'signup' => config('analytics.signup_conversion'),
        'purchase' => config('analytics.purchase_conversion'),
        'authenticated' => auth()->check(),
    ]) }});
</script>
