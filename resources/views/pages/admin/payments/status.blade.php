@if($pixStatus = $payment->pixStatus())
    <span class="sh-badge">{{ __('admin_payments.'.$pixStatus) }}</span>
@elseif($payment->checkoutNotCompleted())
    <span class="sh-badge">{{ __('admin_payments.not_completed') }}</span>
@else
    <span class="sh-badge sh-badge--status-{{ $payment->status === 'paid' ? 'ready' : (!$detail && $payment->status === 'failed' ? 'failed' : 'processing') }}">
        {{ in_array($payment->status, ['paid', 'pending'], true) ? __('admin_payments.'.$payment->status) : ucfirst($payment->status) }}
    </span>
@endif
