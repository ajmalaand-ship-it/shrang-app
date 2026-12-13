@if(app(\App\Services\LegalSettings::class)->enabled())
    <p class="sh-text-muted" style="font-size:0.875rem;">{{ __('ui.legal.note') }}</p>
@endif
