<p class="sh-text-muted checkout-payment-note">{{ __('checkout.payment_methods') }}</p>
@if(app(\App\Services\GeoLiteCountry::class)->forRequest(request()) === 'AF')
    <p class="sh-text-muted checkout-afghanistan-note">{{ __('checkout.afghanistan') }}</p>
@endif
