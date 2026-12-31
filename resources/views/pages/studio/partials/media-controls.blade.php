<div class="song-studio-controls" dir="ltr" data-media-controls="{{ $mediaId }}">
    @if($selection??false)
    <div class="part-track">
        <div class="part-line">
        @foreach(['start','end'] as $edge)
            <button type="button" class="part-handle" data-handle="{{ $edge }}" role="slider"
                    aria-label="{{ __('preview.'.$edge.'_here') }}" aria-valuemin="0" aria-valuemax="{{ $audioAsset->duration_seconds }}"></button>
        @endforeach
        </div>
    @endif
    <input type="range" min="0" max="0" step="0.01" value="0" data-seek aria-label="{{ __('ui.player_text_labels.seek') }}" disabled>
    @if($selection??false)</div>@endif
    <div class="song-studio-times"><span data-current-time>0:00</span><span data-total-time>0:00</span></div>
    <div class="song-studio-transport">
        <button type="button" class="sh-btn sh-btn--ghost" data-skip="-10" aria-label="{{ __('ui.song_studio.back_ten') }}">
            @if($studioIcons ?? false)
                @include('pages.studio.partials.icon', ['icon' => 'rewind']) 10
            @else
                ↶ 10
            @endif
        </button>
        <button type="button" class="sh-audio-player__playbtn" data-play aria-label="{{ __('ui.common.play') }}" data-play-label="{{ __('ui.common.play') }}" data-pause-label="{{ __('ui.common.pause') }}">
            <svg viewBox="0 0 24 24" aria-hidden="true" data-play-icon><path fill="currentColor" d="M8 5v14l11-7z"/></svg>
            <svg viewBox="0 0 24 24" aria-hidden="true" data-pause-icon hidden><path fill="currentColor" d="M6 19h4V5H6zm8-14v14h4V5z"/></svg>
        </button>
        <button type="button" class="sh-btn sh-btn--ghost" data-skip="10" aria-label="{{ __('ui.song_studio.forward_ten') }}">
            @if($studioIcons ?? false)
                10 @include('pages.studio.partials.icon', ['icon' => 'forward'])
            @else
                10 ↷
            @endif
        </button>
        @if($isReel ?? false)
            <button type="button" class="sh-btn sh-btn--ghost song-studio-fullscreen" data-fullscreen hidden
                aria-label="{{ __('ui.studio.reel_fullscreen') }}" data-exit-label="{{ __('ui.studio.reel_exit_fullscreen') }}">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M9 4H4v5m11-5h5v5M4 15v5h5m11-5v5h-5"/>
                </svg>
            </button>
        @endif
    </div>
</div>
