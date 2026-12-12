@extends('layouts.admin')
@section('title', 'Payments')
@section('admin-content-class', 'admin-content--table-list')
@section('content')

<div class="sh-card">
    <div class="sh-card__header">
        All Payments
        <span class="sh-badge">{{ $payments->total() }}</span>
    </div>
    <div class="sh-card__body" style="padding:0;">
        <nav aria-label="{{ __('admin_payments.filter') }}" style="padding: 0.75rem 1rem;">
            @foreach(['all', 'paid', 'pending', 'not_completed'] as $option)
                <a href="{{ route('admin.payments.index', $option === 'all' ? [] : ['status' => $option]) }}"
                   class="sh-btn sh-btn--sm {{ $status === $option ? 'sh-btn--primary' : 'sh-btn--ghost' }}"
                   @if($status === $option) aria-current="page" @endif>{{ __('admin_payments.'.$option) }}</a>
            @endforeach
            @if(\App\Models\CreditGift::available())
                <a href="{{ route('admin.gifts.index') }}" class="sh-btn sh-btn--sm sh-btn--ghost">{{ __('gifts.admin_title') }}</a>
            @endif
        </nav>
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>User</th>
                    <th>{{ __('admin_payments.checkout_country') }}</th>
                    <th>Package</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Stripe ID</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($payments as $payment)
                <tr>
                    <td>{{ $payment->created_at->format('d M Y H:i') }}</td>
                    <td>
                        <a href="{{ route('admin.users.show', $payment->user) }}" style="color:var(--sh-orange);">
                            {{ $payment->user->name }}
                        </a>
                        <div style="font-size:0.75rem;color:var(--sh-text-muted);">{{ $payment->user->email }}</div>
                    </td>
                    <td>@include('pages.admin.payments.country')</td>
                    <td>{{ $payment->package_name_snapshot ?? $payment->creditPackage->name ?? '—' }}</td>
                    <td>${{ number_format($payment->amount_cents / 100, 2) }} {{ $payment->currency }}</td>
                    <td>
                        @include('pages.admin.payments.status', ['detail' => false])
                        @if($payment->refund_status)
                        <span class="sh-badge sh-badge--status-failed" style="margin-left:0.25rem;">{{ ucfirst(str_replace('_', ' ', $payment->refund_status)) }}</span>
                        @endif
                    </td>
                    <td style="font-size:0.75rem;color:var(--sh-text-muted);">{{ Str::limit($payment->stripe_payment_intent_id, 20) }}</td>
                    <td><a href="{{ route('admin.payments.show', $payment) }}" class="sh-btn sh-btn--sm sh-btn--ghost">View</a></td>
                </tr>
                @empty
                <tr><td colspan="8" style="text-align:center;color:var(--sh-text-muted);padding:2rem;">No payments yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding:1rem;">{{ $payments->links() }}</div>
    </div>
</div>

@endsection
