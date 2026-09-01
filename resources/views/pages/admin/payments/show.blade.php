@extends('layouts.admin')
@section('title', 'Payment Detail')
@section('content')
<div class="sh-page-wrap" style="max-width:800px;">

    @if(session('success'))
        <div class="sh-notice sh-notice--success" style="margin-bottom:1.5rem;">{{ session('success') }}</div>
    @endif

    <div class="sh-card" style="margin-bottom:1.5rem;">
        <div class="sh-card__header">Payment Detail</div>
        <div class="sh-card__body">
            <table class="admin-table">
                <tr><td style="color:var(--sh-text-muted);width:180px;">Order ID</td><td>{{ $payment->id }}</td></tr>
                <tr><td style="color:var(--sh-text-muted);">User</td><td>{{ $payment->user->name }} — {{ $payment->user->email }}</td></tr>
                <tr><td style="color:var(--sh-text-muted);">Package</td><td>{{ $payment->creditPackage->name ?? '—' }}</td></tr>
                <tr><td style="color:var(--sh-text-muted);">Amount</td><td>${{ number_format($payment->amount_cents / 100, 2) }} {{ $payment->currency }}</td></tr>
                <tr><td style="color:var(--sh-text-muted);">Status</td><td><span class="sh-badge sh-badge--status-{{ $payment->status === 'paid' ? 'ready' : 'processing' }}">{{ ucfirst($payment->status) }}</span></td></tr>
                <tr><td style="color:var(--sh-text-muted);">Paid At</td><td>{{ $payment->paid_at ? $payment->paid_at->format('d M Y H:i') : '—' }}</td></tr>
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

    <div class="sh-notice" role="status">
        Payment review remains available. Manual payment mutation is currently disabled; refund and dispute financial truth is handled through verified provider/webhook accounting.
    </div>
</div>
@endsection
