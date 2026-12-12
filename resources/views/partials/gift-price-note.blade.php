@unless(app(\App\Services\CheckoutLocation::class)->blocked(request()))
@if(\App\Models\CreditGift::available())
    <aside class="sh-card" style="margin-block:0 1rem;">
        <div class="sh-card__body">{{ __('gifts.intro') }}</div>
    </aside>
@endif
@endunless
