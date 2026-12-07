<div class="song-studio-player" data-song-player>
    <div class="song-studio-switch" role="group" aria-label="{{ __('ui.song_studio.player') }}">
        <button type="button" class="sh-btn sh-btn--ghost" data-media-tab="song" aria-pressed="true" aria-controls="song-panel">{{ __('ui.media_display.song') }}</button>
        <button type="button" class="sh-btn sh-btn--ghost" data-media-tab="reel" aria-pressed="false" aria-controls="reel-panel">{{ __('ui.song_studio.reel_tab') }}</button>
    </div>
    <div id="song-panel" data-media-panel="song">
        @if($ownerStudio ?? false)
            @include('pages.studio.partials.cover-art')
        @elseif($coverUrl)
            <img class="song-studio-public-cover" src="{{ $coverUrl }}" alt="">
        @else
            <img class="song-studio-public-cover" src="{{ asset('images/default-reel-bg.png') }}" alt="">
        @endif
        @if($audioUrl)
            <audio id="studioAudio" src="{{ $audioUrl }}" preload="metadata"></audio>
            @include('pages.studio.partials.media-controls', ['mediaId' => 'studioAudio'])
        @else
            <p class="sh-text-muted">{{ __('ui.studio.no_audio_yet') }}</p>
        @endif
    </div>
    <div id="reel-panel" data-media-panel="reel" hidden>
        @if($reelUrl)
            <div class="song-studio-reel" data-reel-frame id="studio-reel-player">
                <video id="studioReelVideo" src="{{ $reelUrl }}" preload="metadata" playsinline loop></video>
                @include('pages.studio.partials.media-controls', ['mediaId' => 'studioReelVideo', 'isReel' => true])
            </div>
        @else
            <div class="song-studio-reel song-studio-reel--empty">
                <img data-reel-cover src="{{ $coverUrl ?: asset('images/default-reel-bg.png') }}" alt="">
            </div>
            <h2>{{ __('ui.song_studio.no_reel') }}</h2>
            @if(!empty($reelPending))
                <p role="status">{{ __('ui.studio.creating_reel') }} <a href="{{ route('progress.show', $reelJob) }}">{{ __('ui.progress.view') }}</a></p>
            @elseif($ownerStudio ?? false)
                @if($reelJob?->status === 'failed')
                    <p class="sh-text-muted">{{ __('ui.errors.error_render_failed') }}</p>
                @endif
                <p class="sh-text-muted">{{ __('ui.song_studio.reel_description') }}</p>
                @if($audioUrl)
                    <a href="#studio-reel-creation" class="sh-btn sh-btn--primary" data-open-reel>{{ $makeReelLabel }}</a>
                @endif
            @endif
        @endif
    </div>
</div>
