<div class="song-studio-player{{ $reelUrl ? '' : ' song-art' }}" data-song-player>
    @if($reelUrl)
        <div class="song-studio-reel"@if((($reelAsset ?? $reel ?? null)?->metadata['template'] ?? '') === 'youtube_video') data-wide-reel @endif data-reel-frame id="studio-reel-player">
            <video id="studioReelVideo" src="{{ $reelUrl }}" preload="metadata" playsinline loop></video>
            <span class="studio-reel-label">{{ (($reelAsset ?? $reel ?? null)?->metadata['template'] ?? '') === 'youtube_video' ? 'YouTube · 16:9' : __('studio_design.reel_format') }}</span>
            @include('pages.studio.partials.media-controls', ['mediaId' => 'studioReelVideo', 'isReel' => true, 'studioIcons' => true])
        </div>
    @else
        @if($publicPlayer ?? false)
            @php $painting = !$coverUrl && app(\App\Services\CoverSelectionService::class)->state($clip)['automatic_pending']; @endphp
            @if($painting)
                <p role="status" data-public-painting>{{ __('ui.studio.painting_cover') }}</p>
            @endif
            <img class="song-studio-public-cover" fetchpriority="high" @if($coverUrl) data-public-art @endif src="{{ $coverUrl ?: asset('images/default-reel-bg.png') }}" alt="">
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
