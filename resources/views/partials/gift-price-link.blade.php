@if(\App\Models\CreditGift::available())
    <p style="margin-block:.5rem 0;"><a href="{{ route('gifts.create', $package) }}">{{ __('gifts.buy') }}</a></p>
@endif
