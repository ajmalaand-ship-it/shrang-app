<button data-charge="{{ $charge ?? 0 }}" class="sh-btn sh-btn--ghost song-studio-change-card" type="{{ isset($panel) ? 'button' : 'submit' }}"
    @if(isset($panel)) data-change-card="{{ $panel }}" aria-controls="{{ $panel }}" aria-expanded="false" @else form="studio-reuse-lyrics" @endif>
    <span class="studio-action-icon">@include('pages.studio.partials.icon', ['icon' => $icon])</span>
    <span class="song-studio-change-card__copy">
        <strong>{{ $title }}</strong>
        <span>{{ $description }}</span>
    </span>
    <span class="song-studio-change-card__price" @if(($panel ?? null) === 'studio-cover') data-cover-card-price @endif>{{ $price }}</span>
</button>
