@unless(app(\App\Services\CheckoutLocation::class)->blocked(request()))
@auth
    @include('partials.buy-credit-package')
@else
    <form method="POST" action="{{ \App\Services\InterfaceLinks::route('pricing.start', $package) }}">
        @csrf
        <button type="submit" class="sh-btn sh-btn--primary sh-btn--full">{{ __('pages.pricing.get_started') }}</button>
    </form>
@endauth
@include('partials.gift-price-link')
@endunless
