@extends('layouts.public')
@section('title', __('ui.credits.buy_package', ['name' => $package->displayName()]))
@section('content')
@php($reviewLocation = app(\App\Services\CheckoutLocation::class)->blocked(request()) || app(\App\Services\GeoLiteCountry::class)->forRequest(request()) === 'AF')
<div class="sh-page-wrap sh-page-wrap--narrow">
    @if($reviewLocation)
        @include('partials.checkout-payment-notes')
        @include('partials.credit-pack')
    @else
        @include('partials.credit-pack', ['buyOnly' => true, 'autoSubmit' => true])
    @endif
</div>
@unless($reviewLocation)
<script>
    document.getElementById('resume-credit-purchase').requestSubmit();
</script>
@endunless
@endsection
