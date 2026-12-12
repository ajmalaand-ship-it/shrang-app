@php
    $paid = $reelWatermarkPaid ?? false;
    $original = !$paid && $reel?->generation_job_id
        ? $clip->generationJobs()->find($reel->generation_job_id)?->retry_request['input'] ?? []
        : [];
    $originalTemplate = $reel?->metadata['template'] ?? $original['template'] ?? null;
@endphp
<div data-reel-upgrade data-key="{{ 'shrang.reelUpgrade.'.auth()->id() }}" data-paid="{{ (int) $paid }}"
     data-audio="{{ $audioAsset->id }}" data-video="{{ $uploadedVideo?->id }}" data-cover="{{ $coverAsset?->id }}">
    @unless($paid)
        @if($reelDownload)
            <dialog class="studio-badge-dialog" data-download-choice aria-labelledby="reel-download-heading">
                <h2 id="reel-download-heading">{{ __('studio_design.download_video') }}</h2>
                <a class="sh-btn sh-btn--primary" href="{{ $reelDownload }}" download>{{ __('reel_photo.with_badge') }}</a>
                <button type="button" class="sh-btn sh-btn--ghost" data-clean-download
                        data-template="{{ $originalTemplate }}"
                        data-first="{{ $original['opening_line_1'] ?? '' }}" data-second="{{ $original['opening_line_2'] ?? '' }}">
                    {{ __('reel_photo.without_badge') }}
                </button>
                <button type="button" class="sh-btn sh-btn--ghost" data-dismiss>{{ __('ui.common.cancel') }}</button>
            </dialog>
        @endif
        <dialog class="studio-badge-dialog" data-upgrade-dialog aria-labelledby="reel-upgrade-heading">
            <h2 id="reel-upgrade-heading">{{ __('reel_photo.without_badge') }}</h2>
            <p data-upgrade-style></p>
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
