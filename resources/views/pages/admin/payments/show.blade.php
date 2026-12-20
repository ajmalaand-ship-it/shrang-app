@extends('layouts.admin')
@section('title', 'Payment Detail')
@section('content')
<div class="sh-page-wrap" style="max-width:800px;">

    @if(session('success'))
        <div class="sh-notice sh-notice--success" style="margin-bottom:1.5rem;">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="sh-notice sh-notice--danger" style="margin-bottom:1.5rem;">
            @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <div class="sh-card" style="margin-bottom:1.5rem;">
        <div class="sh-card__header">Payment Detail</div>
        <div class="sh-card__body">
            <table class="admin-table">
                <tr><td style="color:var(--sh-text-muted);width:180px;">Order ID</td><td>{{ $payment->id }}</td></tr>
                <tr><td style="color:var(--sh-text-muted);">User</td><td>{{ $payment->user?->name }} — {{ $payment->user?->email }}</td></tr>
                <tr><td style="color:var(--sh-text-muted);">Package</td><td>{{ $payment->package_name_snapshot ?? $payment->creditPackage->name ?? '—' }}</td></tr>
                <tr><td style="color:var(--sh-text-muted);">Amount</td><td>${{ number_format($payment->amount_cents / 100, 2) }} {{ $payment->currency }}</td></tr>
                <tr><td style="color:var(--sh-text-muted);">Status</td><td>@include('pages.admin.payments.status', ['detail' => true])</td></tr>
                <tr><td style="color:var(--sh-text-muted);">Paid At</td><td>{{ $payment->paid_at ? $payment->paid_at->format('d M Y H:i') : '—' }}</td></tr>
                @php($checkoutContext = $payment->stripe_response[\App\Models\PaymentOrder::CHECKOUT_CONTEXT_KEY] ?? [])
                <tr><td style="color:var(--sh-text-muted);">{{ __('admin_payments.checkout_country') }}</td><td>@include('pages.admin.payments.country')</td></tr>
                <tr><td style="color:var(--sh-text-muted);">{{ __('admin_payments.checkout_device') }}</td><td>{{ isset($checkoutContext['device']) ? __('admin_payments.'.$checkoutContext['device']) : '—' }}</td></tr>
                <tr><td style="color:var(--sh-text-muted);">{{ __('admin_payments.method') }}</td><td>@include('pages.admin.payments.method')</td></tr>
                <tr><td style="color:var(--sh-text-muted);">Stripe ID</td><td style="font-size:0.8rem;">{{ $payment->stripe_payment_intent_id }}</td></tr>
                @if($payment->refund_status)
                <tr><td style="color:var(--sh-text-muted);">Refund Status</td><td><span class="sh-badge sh-badge--status-failed">{{ ucfirst(str_replace('_', ' ', $payment->refund_status)) }}</span></td></tr>
                <tr><td style="color:var(--sh-text-muted);">Refund Amount</td><td>{{ $payment->refund_amount_cents ? '$' . number_format($payment->refund_amount_cents / 100, 2) : '—' }}</td></tr>
                <tr><td style="color:var(--sh-text-muted);">Stripe Refund ID</td><td>{{ $payment->stripe_refund_id ?? '—' }}</td></tr>
                <tr><td style="color:var(--sh-text-muted);">Reason</td><td>{{ $payment->refund_reason }}</td></tr>
                <tr><td style="color:var(--sh-text-muted);">Refunded At</td><td>{{ $payment->refunded_at ? $payment->refunded_at->format('d M Y H:i') : '—' }}</td></tr>
                @endif
            </table>
        </div>
    </div>

    @if($canRequestFullRefund)
    <div class="sh-card" style="margin-bottom:1.5rem;">
        <div class="sh-card__header">Full Refund</div>
        <div class="sh-card__body">
            <p style="margin-top:0;">This sends a full refund request to Stripe. Shrang will update final refund and purchased-credit status only after the verified Stripe webhook confirms the refund.</p>
            <form method="POST" action="{{ route('admin.payments.refund', $payment) }}" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, 'Refund the full payment of ${{ number_format($payment->amount_cents / 100, 2) }}?\n\nThis sends a full refund request to Stripe.\nShrang will update final refund and purchased-credit status only after the verified Stripe webhook confirms the refund.\n\nReason: ' + this.elements.reason.value);">
                @csrf
                <div class="sh-field">
                    <label class="sh-label" for="full-refund-reason">Reason <span style="color:var(--sh-orange);">*required</span></label>
                    <textarea id="full-refund-reason" name="reason" class="sh-input" rows="3" required minlength="5" maxlength="1000">{{ old('reason') }}</textarea>
                </div>
                <button type="submit" class="sh-btn sh-btn--primary">Full Refund</button>
            </form>
        </div>
    </div>
    @else
    <div class="sh-notice" role="status">
        This payment is not currently eligible for a full refund. Review its payment, refund, and dispute history. Partial refunds and ambiguous cases require review and cannot be initiated here.
    </div>
    @endif

    <div class="sh-notice" role="status" style="margin-top:1rem;">
        Payment review remains available. Admin can initiate eligible full refunds only; verified provider/webhook accounting remains the authority for final refund, dispute, and purchased-credit status.
    </div>
</div>
@endsection
