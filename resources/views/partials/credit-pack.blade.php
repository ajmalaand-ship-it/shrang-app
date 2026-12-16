@php($popular = strcasecmp(trim($package->name), 'Creator') === 0)
<div class="sh-card credits-package" @if($popular) style="border-color:var(--sh-orange);box-shadow:0 0 0 1px var(--sh-orange);" @endif>
    <div class="sh-card__body" style="text-align:center;height:100%;display:flex;flex-direction:column;">
        <div class="credits-package__name">
            {{ $package->displayName() }}
            @if($popular)
                <span class="sh-badge" style="background:var(--sh-orange);color:#19120c;white-space:normal;">{{ __('checkout.popular') }}</span>
            @endif
        </div>
        <div class="credits-package__price">{{ \App\Services\InterfaceFormat::price($package->price_cents, $package->currency) }}</div>
        <div class="credits-package__credits" style="font-size:1.45rem;margin-block:.25rem;">
            {{ \App\Services\ArabicCount::points($package->credits, 'ui.home.credits_word', group: true) }}
        </div>
        @include('partials.package-song-count', ['packageCredits' => $package->credits])
        @unless($summaryOnly ?? false)
            <div style="margin-top:auto;">
                @if($buyOnly ?? false)
                    @include('partials.buy-credit-package')
                @else
                    @include('partials.pricing-package-actions')
                @endif
            </div>
        @endunless
    </div>
</div>
