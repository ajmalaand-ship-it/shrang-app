@extends('layouts.public')
@section('title', __('seo.pricing_labels.title'))
@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow">
    <div style="margin-bottom:2rem;">
        <h1 class="sh-heading">{{ __('pages.pricing.heading') }}</h1>
    </div>

<p class="sh-text-muted" style="font-size:1.1rem;max-width:640px;margin-bottom:2rem;">{{ __('pages.pricing.sub') }}</p>

<div class="sh-card" style="margin-bottom:2rem;border-color:rgba(232,115,42,0.3);">
<div class="sh-card__header" style="color:var(--sh-orange);">{{ __('pages.pricing.free_to_start') }}</div>
<div class="sh-card__body">
<p class="sh-text-muted" style="margin-bottom:1rem;">{{ \App\Services\ArabicCount::label('pages.pricing.free_intro', ['bonus'=>$pricing['free_tier_bonus']]) }} @if(app(\App\Services\EmailVerificationPolicy::class)->enabled()){{ __('ui.product.confirm_for_credits') }}@endif</p>
<ul style="list-style:none;display:flex;flex-direction:column;gap:0.5rem;">
<li style="display:flex;gap:0.75rem;"><span style="color:var(--sh-orange);">✓</span><span class="sh-text-muted">{{ \App\Services\ArabicCount::label('pages.pricing.free_songs', ['songs'=>$pricing['credit_cost_song_60']>0?intdiv($pricing['free_tier_bonus'],$pricing['credit_cost_song_60']):__('ui.pricing_live.free'),'credits'=>$pricing['credit_cost_song_60']]) }}</span></li>
<li style="display:flex;gap:0.75rem;"><span style="color:var(--sh-orange);">✓</span><span class="sh-text-muted">{{ \App\Services\ArabicCount::label('pages.pricing.free_beds', ['beds'=>$pricing['credit_cost_bed']>0?intdiv($pricing['free_tier_bonus'],$pricing['credit_cost_bed']):__('ui.pricing_live.free'),'credits'=>$pricing['credit_cost_bed']]) }}</span></li>
<li style="display:flex;gap:0.75rem;"><span style="color:var(--sh-orange);">✓</span><span class="sh-text-muted">{{ __('ui.pricing_live.included') }}</span></li>
<li style="display:flex;gap:0.75rem;"><span style="color:var(--sh-orange);">✓</span><span class="sh-text-muted">{{ __('pages.pricing.free_studio') }}</span></li>
</ul>
</div></div>

<h2 class="sh-heading--sm" style="margin-bottom:1rem;">{{ __('pages.pricing.packages') }}</h2>
    @include('partials.checkout-payment-notes')
    @include('partials.gift-price-note')
<div class="credits-packages" style="margin-bottom:2rem;">
@foreach(App\Models\CreditPackage::where('is_active',true)->orderBy('sort_order')->get() as $package)
<div class="sh-card credits-package">
<div class="sh-card__body" style="text-align:center;">
<div class="credits-package__name">{{ $package->displayName() }}</div>
<div class="credits-package__credits">@if(app()->isLocale('ar')){{ \App\Services\ArabicCount::phrase('points', $package->credits) }}@else{{ \App\Services\InterfaceFormat::number($package->credits) }}<span class="sh-text-muted" style="font-size:1rem;font-weight:400;">{{ \App\Services\InterfaceFormat::countSeparator() }}{{ __('ui.home.credits_word') }}</span>@endif</div>
<div class="credits-package__price">{{ \App\Services\InterfaceFormat::price($package->price_cents, $package->currency) }}</div>
@include('partials.package-song-count',['packageCredits'=>$package->credits])
@auth
    @include('partials.buy-credit-package')
@else
    <form method="POST" action="{{ \App\Services\InterfaceLinks::route('pricing.start', $package) }}">
        @csrf
        <button type="submit" class="sh-btn sh-btn--primary sh-btn--full">{{ __('pages.pricing.get_started') }}</button>
    </form>
@endauth
@include('partials.gift-price-link')
</div></div>
@endforeach
</div>

<div class="sh-card"><div class="sh-card__body">
<h2 class="sh-heading--sm" style="margin-bottom:1rem;">{{ __('pages.pricing.costs_heading') }}</h2>
<div style="display:flex;flex-direction:column;gap:0;">
@include('partials.pricing-costs')
</div></div></div>

</div>
@endsection
