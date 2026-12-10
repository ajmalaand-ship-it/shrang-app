@php($measurementConsent = app(\App\Services\GoogleMeasurement::class)->consent(request()))
<noscript>
    @if(($measurementConsent['choice'] ?? $measurementConsent['default']) === 'granted')
        <iframe src="https://www.googletagmanager.com/ns.html?id={{ rawurlencode((string) config('analytics.gtm_id')) }}" width="0" height="0" class="measurement-frame" title="{{ __('measurement.title') }}" referrerpolicy="no-referrer"></iframe>
    @endif
</noscript>
