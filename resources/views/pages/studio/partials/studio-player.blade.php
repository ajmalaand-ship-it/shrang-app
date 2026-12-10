<div class="song-studio-player" data-song-player>
    @if($reelUrl)
        <div class="song-studio-reel" data-reel-frame id="studio-reel-player">
            <video id="studioReelVideo" src="{{ $reelUrl }}" preload="metadata" playsinline loop></video>
            <span class="studio-reel-label">{{ __('studio_design.reel_format') }}</span>
            @include('pages.studio.partials.media-controls', ['mediaId' => 'studioReelVideo', 'isReel' => true, 'studioIcons' => true])
        </div>
    @else
        @if($publicPlayer ?? false)
            <img class="song-studio-public-cover" src="{{ $coverUrl ?: asset('images/default-reel-bg.png') }}" alt="">
        @else
            @include('pages.studio.partials.cover-art')
        @endif
        @if($audioUrl)
            <audio id="studioAudio" src="{{ $audioUrl }}" preload="metadata"></audio>
            @include('pages.studio.partials.media-controls', ['mediaId' => 'studioAudio', 'studioIcons' => true])
        @else
            <p class="sh-text-muted">{{ __('ui.studio.no_audio_yet') }}</p>
        @endif
    @endif
</div>
