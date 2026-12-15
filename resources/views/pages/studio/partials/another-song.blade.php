@if($song->user_id === auth()->id() && !auth()->user()->isAdmin())
    @php
        $available ??= app(\App\Services\CreditService::class)->spendableBalance(auth()->user());
        $cost = app(\App\Services\AdminSettingsService::class)->songCreditCost(30);
        $language = $song->language === 'fa' ? 'fa_af' : $song->language;
        $canCreate = $available >= $cost;
        $destination = $canCreate
            ? \App\Services\InterfaceLinks::route('create', ['lang' => $language, 'fresh' => 1])
            : \App\Services\InterfaceLinks::route('pricing');
    @endphp
    <div class="sh-card sh-card--sm" data-another-song @if($waiting ?? false) hidden @endif>
        <div class="sh-card__body sh-stack sh-stack--sm">
            <a class="sh-btn sh-btn--full {{ $canCreate ? 'sh-btn--primary' : 'sh-btn--ghost' }}" href="{{ $destination }}">
                {{ __($canCreate ? 'studio_design.another_song' : 'studio_design.more_credits') }}
            </a>
            @if($canCreate && $cost > 0)
                <p class="sh-text-muted">{{ \App\Services\ArabicCount::choice('studio_design.songs_left', intdiv($available, $cost), [
                    'credits' => \App\Services\ArabicCount::points($available, 'ui.home.credits_word', true),
                ]) }}</p>
            @endif
        </div>
    </div>
@endif
