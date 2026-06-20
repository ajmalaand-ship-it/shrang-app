@extends('layouts.public')
@section('title', 'Pricing — Shrang')
@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow">
    <div style="margin-bottom:2rem;">
        <h1 class="sh-heading">{{ __('ui.pricing.heading') }}</h1>
    </div>

<p class="sh-text-muted" style="font-size:1.1rem;max-width:640px;margin-bottom:2rem;">{{ __('ui.pricing.sub') }}</p>

<div class="sh-card" style="margin-bottom:2rem;border-color:rgba(232,115,42,0.3);">
<div class="sh-card__header" style="color:var(--sh-orange);">{{ __('ui.pricing.free_to_start') }}</div>
<div class="sh-card__body">
<p class="sh-text-muted" style="margin-bottom:1rem;">{{ __('ui.pricing.free_intro') }}</p>
<ul style="list-style:none;display:flex;flex-direction:column;gap:0.5rem;">
<li style="display:flex;gap:0.75rem;"><span style="color:var(--sh-orange);">✓</span><span class="sh-text-muted">{{ __('ui.pricing.free_2_songs') }}</span></li>
<li style="display:flex;gap:0.75rem;"><span style="color:var(--sh-orange);">✓</span><span class="sh-text-muted">{{ __('ui.pricing.free_4_beds') }}</span></li>
<li style="display:flex;gap:0.75rem;"><span style="color:var(--sh-orange);">✓</span><span class="sh-text-muted">{{ __('ui.pricing.free_covers') }}</span></li>
<li style="display:flex;gap:0.75rem;"><span style="color:var(--sh-orange);">✓</span><span class="sh-text-muted">{{ __('ui.pricing.free_studio') }}</span></li>
</ul>
</div></div>

<h2 class="sh-heading--sm" style="margin-bottom:1rem;">{{ __('ui.pricing.packages') }}</h2>
<div class="credits-packages" style="margin-bottom:2rem;">
@foreach(App\Models\CreditPackage::where('is_active',true)->orderBy('sort_order')->get() as $package)
<div class="sh-card credits-package">
<div class="sh-card__body" style="text-align:center;">
<div class="credits-package__name">{{ $package->name }}</div>
<div class="credits-package__credits">{{ number_format($package->credits) }}<span class="sh-text-muted" style="font-size:1rem;font-weight:400;"> credits</span></div>
<div class="credits-package__price">\${{ number_format($package->price_cents/100,2) }}</div>
<div class="sh-text-muted" style="font-size:0.8rem;margin-bottom:1rem;">~{{ floor($package->credits/10) }} songs</div>
<a href="{{ route('register') }}" class="sh-btn sh-btn--primary sh-btn--full">{{ __('ui.pricing.get_started') }}</a>
</div></div>
@endforeach
</div>

<div class="sh-card"><div class="sh-card__body">
<h2 class="sh-heading--sm" style="margin-bottom:1rem;">{{ __('ui.pricing.costs_heading') }}</h2>
<div style="display:flex;flex-direction:column;gap:0;">
<div class="studio-details__row"><span class="sh-label">{{ __('ui.pricing.cost_song') }}</span><span>10 credits</span></div>
<div class="studio-details__row"><span class="sh-label">{{ __('ui.pricing.cost_bed') }}</span><span>5 credits</span></div>
<div class="studio-details__row"><span class="sh-label">{{ __('ui.pricing.cost_cover') }}</span><span>3 credits</span></div>
<div class="studio-details__row"><span class="sh-label">{{ __('ui.pricing.cost_reel') }}</span><span>5 credits</span></div>
</div></div></div>

</div>
@endsection
