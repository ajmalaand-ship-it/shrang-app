@extends('layouts.app')
@section('title', __('ui.product.credits_title'))
@section('head_extra')
    @include('partials.pack-layout')
@endsection
@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow" @if($packages->count() === 3) data-three-packs @endif>
    @if(session('choose_another_pack'))
        <p class="sh-notice" role="status">{{ __('checkout.choose_another') }}</p>
    @endif

    <div style="margin-bottom:2rem;">
        <h1 class="sh-heading">{{ __('ui.credits.page_heading') }}</h1>
        <p class="sh-text-muted">{{ __('ui.credits.page_sub') }}</p>
    </div>

    @error('checkout_attempt')<p role="alert">{{ $message }}</p>@enderror
    <a hidden data-return-draft style="color:var(--sh-orange);line-height:3">{{ __('conversion.resume') }}</a>
    <script>
        (() => {
            try {
                const link = document.querySelector('[data-return-draft]');
                const saved = JSON.parse(sessionStorage.getItem(@js('shrang.returnToCreate.'.auth()->id())));
                const path = @js(request()->query('from') === 'create')
                    ? sessionStorage.getItem(@js('shrang.createOrigin.'.auth()->id()))
                    : saved?.expires > Date.now() ? saved.url : null;
                const target = path && new URL(path, location.origin);
                if (target && target.origin === location.origin && ['/create', '/fa-ir/create'].includes(target.pathname)) {
                    link.href = target.href + '#resume-create';
                    link.hidden = false;
                }
                @if($checkoutStatus === 'confirmed' || request()->boolean('cancelled'))
                    window.shrangConversion?.(@js($checkoutStatus === 'confirmed' ? 'purchase_return' : 'checkout_cancelled'), 'pricing');
                @endif
            } catch {}
        })();
    </script>
    @if($checkoutStatus)
        <div class="sh-notice sh-notice--success" role="status" data-checkout-status="{{ $checkoutStatus }}">{{ __('ui.product.payment_'.$checkoutStatus) }}</div>
        @if($checkoutStatus === 'confirmed')
            <script>
                try { localStorage.setItem("shrang.payment.confirmed", String(Date.now())); } catch {}
                (() => {
                    try {
                        const reelKey = @js('shrang.reelUpgrade.'.auth()->id());
                        const draft = JSON.parse(sessionStorage.getItem(reelKey));
                        if (draft?.pack && draft.pack === @js($confirmedPackage) && draft.expires > Date.now()
                            && /^\/(?:fa-ir\/)?studio\/[a-f0-9-]{36}$/i.test(draft.path)) {
                            draft.confirmed = true;
                            sessionStorage.setItem(reelKey, JSON.stringify(draft));
                            location.replace(draft.path + '#clean-reel');
                            return;
                        }
                        const key = @js('shrang.returnToCreate.'.auth()->id());
                        const entry = JSON.parse(sessionStorage.getItem(key));
                        if (!entry || entry.pack !== @js($confirmedPackage) || entry.expires < Date.now()) return;
                        sessionStorage.removeItem(key);
                        const target = new URL(entry.url, location.origin);
                        if (target.origin !== location.origin) return;
                        if (/^\/(?:fa-ir\/)?studio\/[a-f0-9-]{36}$/i.test(target.pathname)) {
                            sessionStorage.setItem(key+'.ready', target.pathname);
                            location.replace(target.href);
                        } else if (['/create', '/fa-ir/create'].includes(target.pathname)) {
                            sessionStorage.setItem(key+'.ready', target.pathname);
                            target.searchParams.delete('fresh');
                            target.hash = 'resume-create';
                            location.replace(target.href);
                        }
                    } catch { /* Stay on the confirmation page when storage is unavailable. */ }
                })();
            </script>
        @endif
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
        <script>
            try {
                sessionStorage.removeItem(@js('shrang.reelUpgrade.'.auth()->id()));
            } catch {}
        </script>
        <div class="sh-notice sh-notice--warning">{{ __('ui.credits.payment_cancelled') }}</div>
    @endif

    {{-- Packages --}}
    <h2 class="sh-heading--sm" style="margin-bottom:1rem;">{{ __('ui.credits.buy_heading') }}</h2>
    @include('partials.checkout-payment-notes')
    @include('partials.gift-price-note')
    <div class="credits-packages" style="margin-bottom:2rem;">
        @foreach($packages as $package)
            @include('partials.credit-pack')
        @endforeach
    </div>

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

    {{-- Credit history --}}
    @php
        $transactionTypes = array_replace(__('ui.credit_transaction.types', [], 'en'), __('ui.credit_transaction.types'));
        $transactions = auth()->user()->creditTransactions()->where('amount', '!=', 0)->latest()->take(20)->get();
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
                    @php($positive=$tx->type==='manual_adjust'?$tx->amount>0:$tx->type==='credit')
                    <tr>
                        <td data-label="{{ __('ui.credits.table_date') }}">{{ \App\Services\InterfaceFormat::date($tx->created_at, 'd M Y') }}</td>
                        <td data-label="{{ __('ui.credits.table_type') }}">
                            <span class="sh-badge {{ $positive ? 'sh-badge--status-ready' : 'sh-badge--status-failed' }}">
                                {{ $transactionTypes[$tx->type] ?? __('ui.credit_transaction.other_type') }}
                            </span>
                        </td>
                        <td data-label="{{ __('ui.credits.table_amount') }}" style="font-weight:600;color:{{ $positive ? 'var(--sh-success)' : 'var(--sh-danger)' }};">
                            {{ $positive ? '+' : '-' }}{{ \App\Services\InterfaceFormat::number(abs($tx->amount)) }}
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
