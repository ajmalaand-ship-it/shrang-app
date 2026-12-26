@if($song->user_id === auth()->id())
    @php
        $available ??= app(\App\Services\CreditService::class)->spendableBalance(auth()->user());
        $language = $song->language === 'fa' ? 'fa_af' : $song->language;
        $url = \App\Services\InterfaceLinks::route('create', ['lang'=>$language, 'fresh'=>1]);
        $short = $available < app(\App\Services\CreditService::class)->minimumSongCost();
    @endphp
    <div data-another-song data-available="{{ $available }}" @if($waiting ?? false) hidden @endif style="padding-block:1rem;text-align:center">
        <a class="sh-btn sh-btn--primary" href="{{ $url }}">{{ __('studio_design.another_song') }}</a>
        @if(request()->routeIs('studio.show', 'interface.*.studio.show'))
            <x-pronunciation-note />
        @endif
        @if($short && request()->routeIs('studio.show', 'interface.*.studio.show') && auth()->user()->hasVerifiedEmail() && !app(\App\Services\CheckoutLocation::class)->blocked(request()))
            @if($deal = \App\Models\CreditPackage::songOffer(auth()->user()))
                <section class="sh-card sh-card__body" style="margin-top:1rem;line-height:1.55">
                    <strong>{{ __('offer.loved') }}</strong>
                    @php
                        $grants = auth()->user()->creditTransactions()
                            ->where('type', 'credit')->where('amount', '>', 0)
                            ->whereIn('reason', ['signup_bonus', 'stripe_payment'])->distinct()->pluck('reason');
                        $buyer = $grants->contains('stripe_payment') || auth()->user()->isPaidCustomer();
                        $receivedBonus = $grants->contains('signup_bonus');
                    @endphp
                    @if($buyer || $receivedBonus)
                        <p>{{ __($buyer ? 'offer.paid' : 'offer.free') }} {{ __('offer.more', $deal) }}</p>
                    @else
                        <p>{{ __('offer.needed', $deal) }}</p>
                    @endif
                    <button type="button" data-invite="studio" data-get-credits class="sh-btn sh-btn--ghost">{{ __('offer.get') }}</button>
                </section>
            @endif
        @endif
    </div>
@endif
