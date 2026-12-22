@if(isset($tracks))
    @if($tracks->isNotEmpty())
        <div class="sh-card showcase-player" data-preview-panel>
            <div class="sh-card__body song-transport">
                <select class="sh-input" data-track aria-label="{{ __('user_songs.select_track') }}">
                    @foreach($tracks as $track)
                        <option data-job="{{ $track['id'] }}" value="{{ $track['play'] }}" data-video="{{ (int) $track['video'] }}" dir="auto">{{ $track['title'] }} · {{ $track['owner'] }} · {{ $track['duration'] }}</option>
                    @endforeach
                </select>
                <audio hidden preload="metadata" data-showcase-audio></audio>
                <video hidden playsinline preload="metadata" data-admin-preview-video></video>
                <button type="button" class="sh-btn sh-btn--ghost" data-jump="-10" aria-label="{{ __('user_songs.back') }}">−10</button>
                <button type="button" class="sh-btn sh-btn--primary" data-toggle data-play="{{ __('user_songs.play') }}" data-pause="{{ __('user_songs.pause') }}" aria-label="{{ __('user_songs.play') }}">▶</button>
                <button type="button" class="sh-btn sh-btn--ghost" data-jump="10" aria-label="{{ __('user_songs.forward') }}">+10</button>
                <input type="range" min="0" max="0" step="0.1" value="0" data-position aria-label="{{ __('user_songs.position') }}">
                <output>0:00 / 0:00</output>
                <span hidden role="status">{{ __('user_songs.media_error') }}</span>
            </div>
        </div>
    @endif
@else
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
@endif
@once
    <script src="{{ asset('js/admin-media-preview.js') }}?v={{ filemtime(public_path('js/admin-media-preview.js')) }}" defer></script>
@endonce
