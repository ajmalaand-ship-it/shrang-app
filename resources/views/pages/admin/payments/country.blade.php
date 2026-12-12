@php($country = $payment->stripe_response[\App\Models\PaymentOrder::CHECKOUT_CONTEXT_KEY]['country'] ?? null)
{{ $country ?? '—' }}
@if($country && $payment->user?->signup_country && $country !== $payment->user->signup_country)
    <span class="sh-badge">{{ __('admin_payments.vpn') }}</span>
@endif
