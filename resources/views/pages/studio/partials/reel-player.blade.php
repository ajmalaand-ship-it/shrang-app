<button type="button" class="ws-tile"@if(($reel->metadata['template'] ?? '') === 'youtube_video') data-wide-watch @endif data-watch="watch-{{ $reel->id }}">
    @if(($reel->metadata['template'] ?? null) === 'youtube_video')
        <video muted preload="metadata" playsinline style="width:100%;aspect-ratio:16/9;object-fit:contain;border-radius:15px" src="{{ $reel->delivery_url }}#t=0.5"></video>
    @else
    <img loading="lazy" alt="" src="{{ $cover ? \App\Services\CardCover::url($cover,480) : asset('images/default-reel-bg.png') }}">
    @endif
    <span class="ws-play">▶</span>
    <strong class="sh-song-text" dir="auto">{{ $clip->display_title }}</strong>
</button>
<dialog class="ws-player" id="watch-{{ $reel->id }}" aria-label="{{ $clip->display_title }}">
    <header>
        <button type="button" class="song-back" data-dismiss>@include('pages.studio.partials.icon', ['icon' => 'back']) <span>{{ __($inLibrary ? 'workspace.reels' : 'workspace.back') }}</span></button>
        @if($inLibrary)<a href="{{ $url }}" class="sh-song-text" dir="auto">{{ $clip->display_title }} <span class="sh-directional-arrow" style="display:inline-block" aria-hidden="true">↗</span></a>
        @else<strong dir="auto">{{ $clip->display_title }}</strong>@endif
    </header>
    <video controls playsinline preload="none"@if(($reel->metadata['template'] ?? '') === 'youtube_video') style="aspect-ratio:16/9;height:auto;max-height:100%;align-self:center" @endif data-src="{{ $reel->delivery_url }}"></video>
    <footer>
        @if($clip->allow_download)
            <a download class="sh-btn" href="{{ $reel->download_url }}">{{ __('workspace.mp4') }}</a>
        @endif
        @include('pages.studio.partials.public-link', ['playerLink' => $inLibrary ? $clip->publicPlayerLink() : $playerLink])
        @if($inLibrary || !$reelPending)
            <form method="POST" action="{{ route('studio.reel.delete',$clip) }}" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this,this.dataset.confirm)" data-confirm="{{ __('ui.studio.delete_reel_confirm') }}">
                @csrf @method('DELETE')
                <input type="hidden" name="reel_id" value="{{ $reel->id }}">
                <button class="sh-btn sh-btn--danger">{{ __('ui.studio.delete_reel_btn') }}</button>
            </form>
        @endif
    </footer>
</dialog>
