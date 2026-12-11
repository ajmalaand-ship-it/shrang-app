@foreach($unseenCreditGifts ?? [] as $creditGift)
    <aside class="sh-card gift-received-card" aria-label="{{ __('gifts.title') }}" style="margin-block:1rem;">
        <div class="sh-card__body">
            <p>🎁 {{ __('gifts.received', ['name' => $creditGift->displaySender(), 'count' => \App\Services\InterfaceFormat::number($creditGift->order->purchased_credits)]) }}</p>
            @if(filled($creditGift->message))
                <p class="sh-text-muted" dir="auto" style="overflow-wrap:anywhere;white-space:pre-line;">{{ $creditGift->message }}</p>
            @endif
        </div>
    </aside>
@endforeach
