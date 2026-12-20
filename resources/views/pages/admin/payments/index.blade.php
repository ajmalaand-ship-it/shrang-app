@extends('layouts.admin')
@section('title', 'Payments')
@section('admin-content-class', 'admin-content--table-list')
@section('content')
@php
    $menuLinks = ['payments' => route('admin.payments.index')];
    if (\App\Models\CreditGift::available()) {
        $menuLinks['gifts'] = route('admin.gifts.index');
    }
    $currentSection = 'payments';
@endphp
<x-admin.side-menu :links="$menuLinks" :section="$currentSection">
@foreach(['paid_missing' => $paidMissing, 'pending_over' => $pendingOver] as $warning => $count)
    @if($count)
        <p role="alert" class="sh-card" style="padding:1rem;color:var(--sh-orange);">{{ __('admin_payments.'.$warning, ['count' => $count]) }}</p>
    @endif
@endforeach
<div class="sh-card">
    <div class="sh-card__header">
        All Payments
        <span class="sh-badge">{{ $payments->total() }}</span>
    </div>
    <div class="sh-card__body" style="padding:0;overflow-x:auto;">
        <nav aria-label="{{ __('admin_payments.filter') }}" style="padding: 0.75rem 1rem;">
            @foreach(['all', 'paid', 'pending', 'not_completed'] as $option)
                <a href="{{ route('admin.payments.index', array_filter(['status' => $option === 'all' ? null : $option, 'method' => $method])) }}"
                   class="sh-btn sh-btn--sm {{ $status === $option ? 'sh-btn--primary' : 'sh-btn--ghost' }}"
                   @if($status === $option) aria-current="page" @endif>{{ __('admin_payments.'.$option) }}</a>
            @endforeach
        </nav>
        <form method="GET" action="{{ route('admin.payments.index') }}" style="padding:0 1rem 1rem;">
            @if($status !== 'all')
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
            <label for="payment-method">{{ __('admin_payments.method') }}</label>
            <select class="sh-input" style="display:inline-block;width:auto;" id="payment-method" name="method">
                <option value="">{{ __('admin_payments.all_methods') }}</option>
                @foreach($methods as $choice)
                    <option value="{{ $choice }}" @selected($choice === $method)>{{ __('admin_payments.'.$choice) }}</option>
                @endforeach
            </select>
            <button class="sh-btn sh-btn--sm sh-btn--primary">{{ __('admin_payments.apply') }}</button>
        </form>
        <style>
            .payments-grid tr > :last-child:not([colspan]){position:sticky;right:0;background:var(--sh-surface,#211f1e)}
        </style>
        <table class="admin-table payments-grid">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>{{ __('admin_payments.method') }}</th>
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
                    <td>{{ $payment->created_at?->format('d M Y H:i') ?? '—' }}</td>
                    <td>@include('pages.admin.payments.method')</td>
                    <td>
                        @if($payment->user)
                            <a href="{{ route('admin.users.show', $payment->user) }}" style="color:var(--sh-orange);">
                                {{ $payment->user->name }}
                            </a>
                            <div style="font-size:0.75rem;color:var(--sh-text-muted);">{{ $payment->user->email }}</div>
                        @else
                            —
                        @endif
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
                    <td style="font-size:0.75rem;color:var(--sh-text-muted);">{{ Str::limit($payment->stripe_payment_intent_id ?? '—', 20) }}</td>
                    <td><a href="{{ route('admin.payments.show', $payment) }}" class="sh-btn sh-btn--sm sh-btn--ghost">View</a></td>
                </tr>
                @empty
                <tr><td colspan="9" style="text-align:center;color:var(--sh-text-muted);padding:2rem;">No payments yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding:1rem;">{{ $payments->links() }}</div>
    </div>
</div>
</x-admin.side-menu>
@endsection
