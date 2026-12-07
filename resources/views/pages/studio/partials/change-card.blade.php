<button class="sh-btn sh-btn--ghost song-studio-change-card" type="button"
    data-change-card="{{ $panel }}" aria-controls="{{ $panel }}" aria-expanded="false">
    <span class="song-studio-change-card__copy">
        <strong>{{ $title }}</strong>
        <span>{{ $description }}</span>
    </span>
    <span class="song-studio-change-card__price" @if($panel === 'studio-cover') data-cover-card-price @endif>{{ $price }}</span>
</button>
