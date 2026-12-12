@if(app(\App\Services\CheckoutLocation::class)->blocked(request()))
    <p class="sh-text-muted checkout-restricted-note">{{ __('checkout.restricted') }}</p>
@else
    <p class="sh-text-muted checkout-payment-note">{{ __('checkout.payment_methods') }}</p>
    @if(app(\App\Services\GeoLiteCountry::class)->forRequest(request()) === 'AF')
        <p class="sh-text-muted checkout-afghanistan-note" style="font-size:.875rem;margin-block:.4rem 1rem;">{{ __('checkout.afghanistan') }}</p>
    @endif
@endif
