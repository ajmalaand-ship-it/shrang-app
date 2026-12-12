@if(\App\Models\CreditGift::available())
    <p style="margin-block:.5rem 0;"><a href="{{ route('gifts.create', $package) }}">{{ __('gifts.buy') }}</a></p>
    @if(app(\App\Services\GeoLiteCountry::class)->forRequest(request()) === 'AF')
        @guest
            <a class="sh-btn sh-btn--ghost" href="{{ route('credits', ['ask' => $package->id]).'#ask-'.$package->id }}">{{ __('checkout.ask') }}</a>
        @else
            @unless(\App\Services\CheckoutLocation::restrictedReceiver(auth()->user()))
                @php
                    $giftUrl = route('gifts.create', [
                        'package' => $package,
                        'to' => \Illuminate\Support\Facades\Crypt::encryptString('gift:'.$package->id.':'.auth()->user()->email),
                    ]);
                    $shareText = rawurlencode(__('checkout.request').' '.$giftUrl);
                @endphp
                <details id="ask-{{ $package->id }}" style="margin-block:.75rem;" @if(request('ask') === $package->id) open @endif>
                    <summary class="sh-btn sh-btn--ghost" style="white-space:normal;">{{ __('checkout.ask') }}</summary>
                    <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;margin-block:.5rem;">
                        <a href="https://wa.me/?text={{ $shareText }}" rel="noreferrer" target="_blank">WhatsApp</a>
                        <button type="button" class="sh-btn sh-btn--sm sh-btn--ghost" data-copy-gift="{{ $giftUrl }}" data-copied="{{ __('ui.player_javascript.copied') }}">{{ __('ui.dialog_messages.copy_link') }}</button>
                        <a href="mailto:?body={{ $shareText }}">{{ __('checkout.email') }}</a>
                    </div>
                </details>
                @once
                    <script>
                        document.addEventListener('click', async event => {
                            const button = event.target.closest('[data-copy-gift]');
                            if (!button) return;
                            try {
                                await navigator.clipboard.writeText(button.dataset.copyGift);
                                button.textContent = button.dataset.copied;
                            } catch {
                                window.prompt(button.textContent, button.dataset.copyGift);
                            }
                        });
                    </script>
                @endonce
            @endunless
        @endguest
    @endif
@endif
