    <figure class="studio-song-covers__art">
        <img data-selected-cover @if($songCoverState['current']) src="{{ $songCoverState['current']['url'] }}" @endif alt="{{ __('ui.covers.art') }}" @if(!$songCoverState['current']) hidden @endif>
        <div data-cover-placeholder @if($songCoverState['current']) hidden @endif @if($automaticPending) data-cover-shimmer @endif>
            <img src="{{ asset('images/default-reel-bg.png') }}" alt="">
            <p data-cover-placeholder-label role="status">{{ $automaticPending ? __('ui.covers.making_cover') : __('ui.studio.no_cover_yet') }}</p>
        </div>
        <figcaption data-made-for-song @if(!($songCoverState['current']['made_for_song']??false)) hidden @endif>{{ __($clip->isNarration() ? 'ui.covers.settings' : 'ui.covers.made_for_song') }}</figcaption>
    </figure>
    <p data-cover-ready role="status" hidden></p>
    <p data-cover-failed role="status" @if(!$freeRetry) hidden @endif>{{ __('ui.covers.cover_failed') }}</p>
