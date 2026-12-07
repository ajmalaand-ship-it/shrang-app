<div class="sh-card showcase-player" data-preview-panel hidden>
    <div class="sh-card__body showcase-actions">
        <strong data-playing-title dir="auto"></strong>
        <audio controls preload="none" data-showcase-audio aria-label="{{ __('showcase.preview') }}"></audio>
        @if($withVideo ?? false)
            <video controls playsinline preload="none" data-admin-preview-video aria-label="{{ __('user_songs.play') }}" hidden></video>
        @endif
        <button class="sh-btn sh-btn--sm sh-btn--ghost" type="button" data-preview-close>{{ __('showcase.close') }}</button>
    </div>
</div>
@once
    <script src="{{ asset('js/admin-media-preview.js') }}?v={{ filemtime(public_path('js/admin-media-preview.js')) }}" defer></script>
@endonce
