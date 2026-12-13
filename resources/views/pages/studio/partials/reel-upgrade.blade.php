@php
    $paid = $reelWatermarkPaid ?? false;
@endphp
<div data-reel-upgrade data-key="{{ 'shrang.reelUpgrade.'.auth()->id() }}" data-paid="{{ (int) $paid }}"
     data-audio="{{ $audioAsset->id }}" data-video="{{ $uploadedVideo?->id }}" data-cover="{{ $coverAsset?->id }}">
    @unless($paid)
        <dialog class="studio-badge-dialog" data-upgrade-dialog aria-labelledby="reel-upgrade-heading">
            <h2 id="reel-upgrade-heading">{{ __('reel_photo.branding') }}</h2>
            @if($brandingOffer)<p>{{ $brandingOffer }}</p>@endif
            @if(app(\App\Services\CheckoutLocation::class)->blocked(request()))
                <p>{{ __('checkout.restricted') }}</p>
            @else
                @php($offer = \App\Models\CreditPackage::recommendedFor(auth()->user()))
                @if($offer)
                    <p>{{ $offer->displayName() }} · {{ \App\Services\InterfaceFormat::price($offer->price_cents, $offer->currency) }}</p>
                    <p>{{ \App\Services\ArabicCount::points($offer->credits, 'ui.home.credits_word', true) }}</p>
                    @include('partials.buy-credit-package', ['package' => $offer])
                @endif
                <a class="sh-btn sh-btn--ghost" href="{{ route('credits', ['from' => 'reel']) }}">{{ __('checkout.all_packs') }}</a>
            @endif
            <button type="button" class="sh-btn sh-btn--ghost" data-dismiss>{{ __('ui.common.cancel') }}</button>
        </dialog>
    @endunless
</div>
