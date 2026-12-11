@extends('layouts.app')
@section('title', __('ui.product.credits_title'))
@section('head_extra')
@endsection
@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow">

    <div style="margin-bottom:2rem;">
        <h1 class="sh-heading">{{ __('ui.credits.page_heading') }}</h1>
        <p class="sh-text-muted">{{ __('ui.credits.page_sub') }}</p>
    </div>

    @if($checkoutStatus)
        <div class="sh-notice sh-notice--success" role="status" data-checkout-status="{{ $checkoutStatus }}">{{ __('ui.product.payment_'.$checkoutStatus) }}</div>
        @if($checkoutStatus === 'pending' && request()->query('order'))
            <script>
                (() => {
                    let delay = 3000;
                    const check = async () => {
                        try {
                            const response = await fetch(location.href, {cache: 'no-store'});
                            if (response.redirected) return;
                            if (response.ok) {
                                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                                if (page.querySelector('[data-checkout-status="confirmed"]')) {
                                    location.reload();
                                    return;
                                }
                            }
                        } catch {}
                        delay = Math.min(delay * 2, 30000);
                        setTimeout(check, delay);
                    };
                    setTimeout(check, delay);
                })();
            </script>
        @endif
    @endif
    @if(request('cancelled'))
        <div class="sh-notice sh-notice--warning">{{ __('ui.credits.payment_cancelled') }}</div>
    @endif

    {{-- Current balance --}}
    <div class="sh-card" style="margin-bottom:2rem;">
        <div class="sh-card__body" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;">
            <div>
                <div class="sh-label">{{ __('ui.credits.current_balance') }}</div>
                <div style="font-size:2.5rem;font-weight:700;color:var(--sh-orange);">{{ \App\Services\InterfaceFormat::number($balance) }}</div>
                <div class="sh-text-muted" style="font-size:0.85rem;">{{ __('ui.credits.available') }}</div>
            </div>
            <div style="font-size:0.85rem;color:var(--sh-text-muted);line-height:2;">
                @include('partials.pricing-costs')
            </div>
        </div>
    </div>

    {{-- Packages --}}
    <h2 class="sh-heading--sm" style="margin-bottom:1rem;">{{ __('ui.credits.buy_heading') }}</h2>
    @include('partials.checkout-payment-notes')
    @include('partials.gift-price-note')
    <div class="credits-packages" style="margin-bottom:2rem;">
        @foreach($packages as $package)
        <div class="sh-card credits-package">
            <div class="sh-card__body" style="text-align:center;">
                <div class="credits-package__name">{{ $package->displayName() }}</div>
                <div class="credits-package__credits">
                    @if(app()->isLocale('ar')){{ \App\Services\ArabicCount::phrase('points', $package->credits) }}@else{{ \App\Services\InterfaceFormat::number($package->credits) }}<span class="sh-text-muted" style="font-size:1rem;font-weight:400;">{{ \App\Services\InterfaceFormat::countSeparator() }}{{ __('ui.credits.credits_unit') }}</span>@endif
                </div>
                <div class="credits-package__price">{{ \App\Services\InterfaceFormat::price($package->price_cents, $package->currency) }}</div>
                <div class="sh-text-muted" style="font-size:0.8rem;margin-bottom:1.25rem;">
                    @include('partials.package-song-count',['packageCredits'=>$package->credits])
                </div>
                <form method="POST" action="{{ route('credits.buy') }}">
                    @csrf
                    <input type="hidden" name="package_id" value="{{ $package->id }}">
                    <button type="submit" class="sh-btn sh-btn--primary sh-btn--full">
                        {{ __('ui.credits.buy_package', ['name' => $package->displayName()]) }}
                    </button>
                </form>
                @include('partials.gift-price-link')
            </div>
        </div>
        @endforeach
    </div>

    {{-- Credit history --}}
    @php
        $transactionTypes = array_replace(__('ui.credit_transaction.types', [], 'en'), __('ui.credit_transaction.types'));
        $transactions = auth()->user()->creditTransactions()->latest()->take(20)->get();
        $giftIds = $transactions->where('reason', 'credit_gift')->pluck('reference_id');
        $historyGifts = $giftIds->isEmpty() ? collect() : \App\Models\CreditGift::whereIn('id', $giftIds)->where('recipient_id', auth()->id())->get()->keyBy('id');
        $transactionReasons = array_replace(__('ui.credit_transaction.reasons', [], 'en'), __('ui.credit_transaction.reasons'));
    @endphp
    <h2 class="sh-heading--sm" style="margin-bottom:1rem;">{{ __('ui.credits.history_heading') }}</h2>
    <div class="sh-card">
        <div class="sh-card__body" style="padding:0;">
            <table class="admin-table credits-history">
                <thead>
                    <tr>
                        <th>{{ __('ui.credits.table_date') }}</th>
                        <th>{{ __('ui.credits.table_type') }}</th>
                        <th>{{ __('ui.credits.table_amount') }}</th>
                        <th>{{ __('ui.credits.table_reason') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transactions as $tx)
                    <tr>
                        <td data-label="{{ __('ui.credits.table_date') }}">{{ \App\Services\InterfaceFormat::date($tx->created_at, 'd M Y') }}</td>
                        <td data-label="{{ __('ui.credits.table_type') }}">
                            <span class="sh-badge {{ $tx->type === 'credit' ? 'sh-badge--status-ready' : 'sh-badge--status-failed' }}">
                                {{ $transactionTypes[$tx->type] ?? __('ui.credit_transaction.other_type') }}
                            </span>
                        </td>
                        <td data-label="{{ __('ui.credits.table_amount') }}" style="font-weight:600;color:{{ $tx->type === 'credit' ? 'var(--sh-success)' : 'var(--sh-danger)' }};">
                            {{ $tx->type === 'credit' ? '+' : '-' }}{{ \App\Services\InterfaceFormat::number($tx->amount) }}
                        </td>
                        <td data-label="{{ __('ui.credits.table_reason') }}" class="sh-text-muted">{{ $historyGifts->has($tx->reference_id) && $tx->reason === 'credit_gift' ? __('gifts.ledger', ['name' => $historyGifts[$tx->reference_id]->displaySender()]) : ($transactionReasons[$tx->reason] ?? ($tx->type === 'manual_adjust' ? $transactionTypes['manual_adjust'] : __('ui.credit_transaction.other_reason'))) }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="4" style="text-align:center;color:var(--sh-text-muted);padding:2rem;">
                            {{ __('ui.credits.no_transactions') }}
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
