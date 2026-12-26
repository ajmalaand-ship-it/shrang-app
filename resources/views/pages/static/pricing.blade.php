@extends('layouts.public')
@php $regionalHeading = \Illuminate\Support\Facades\Lang::get('seo.headings', fallback: false)['pricing'] ?? null; @endphp
@section('title', __('seo.pricing_labels.title'))
@section('head_extra')
    @include('partials.pack-layout')
    @include('components.search-data')
@endsection
@section('content')
@php($packages = \App\Models\CreditPackage::activePacks())
<div class="sh-page-wrap sh-page-wrap--narrow" @if($packages->count() === 3) data-three-packs @endif>
    @if(session('choose_another_pack'))
        <p class="sh-notice" role="status">{{ __('checkout.choose_another') }}</p>
    @endif
    <div style="margin-bottom:2rem;">
        <h1 class="sh-heading">{{ $regionalHeading ?? __('pages.pricing.heading') }}</h1>
    </div>

<p class="sh-text-muted" style="font-size:1.1rem;max-width:640px;margin-bottom:2rem;">{{ __('pages.pricing.sub') }}</p>

@guest
    @include('partials.free-to-start')
@endguest

<h2 class="sh-heading--sm" style="margin-bottom:1rem;">{{ __('pages.pricing.packages') }}</h2>
    @include('partials.checkout-payment-notes')
    @include('partials.gift-price-note')
<div class="credits-packages" style="margin-bottom:2rem;">
@foreach($packages as $package)
    @include('partials.credit-pack')
@endforeach
</div>
@auth
    @include('partials.free-to-start')
@endauth

<div class="sh-card"><div class="sh-card__body">
<h2 class="sh-heading--sm" style="margin-bottom:1rem;">{{ __('pages.pricing.costs_heading') }}</h2>
<div style="display:flex;flex-direction:column;gap:0;">
@include('partials.pricing-costs')
</div></div></div>

</div>
@endsection
