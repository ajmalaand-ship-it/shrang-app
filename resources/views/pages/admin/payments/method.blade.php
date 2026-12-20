@php($selectedMethod = $payment->stripe_response['payment_method'] ?? null)
{{ in_array($selectedMethod, \App\Services\StripePaymentMethods::METHODS, true) ? __('admin_payments.'.$selectedMethod) : '—' }}
