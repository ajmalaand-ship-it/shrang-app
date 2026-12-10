<aside id="measurement-consent" class="measurement-consent" aria-labelledby="measurement-title"
       @unless(app(\App\Services\GoogleMeasurement::class)->consent(request())['prompt']) hidden @endunless>
    <h2 id="measurement-title">{{ __('measurement.title') }}</h2>
    <p>{{ __('measurement.banner') }}</p>
    <div class="measurement-consent__actions">
        <button type="button" class="sh-btn sh-btn--primary" data-measurement-choice="granted">{{ __('measurement.accept') }}</button>
        <button type="button" class="sh-btn sh-btn--ghost" data-measurement-choice="denied">{{ __('measurement.decline') }}</button>
    </div>
</aside>
