@php
    $publicRow = $publicRow ?? false;
    $title = $publicRow ? $clip->public_display_title : $clip->display_title;
    if (preg_match('/^\s*\[[^\]]+\]\s*$/u', $title)) {
        $title = __('ui.media_display.untitled_clip');
        if (!$publicRow || $clip->lyrics_public) {
            foreach (preg_split('/\R/u', (string) $clip->lyrics_input) as $line) {
                $line = trim(preg_replace('/^\s*\[[^\]]+\]\s*/u', '', $line));
                if (preg_match('/[\p{L}\p{N}]/u', $line)) {
                    $title = mb_substr($line, 0, 80);
                    break;
                }
            }
        }
    }
    $url = $publicRow ? \App\Services\InterfaceLinks::route('player.show', $clip->slug) : \App\Services\InterfaceLinks::route('studio.show',$clip);
    $duration = round($audio?->duration_seconds ?? 0);
@endphp
<article class="ws-row" @if($publicRow) data-slug="{{ $clip->slug }}" data-song-language="{{ $clip->language }}" @endif>
    <a href="{{ $url }}" tabindex="-1" aria-hidden="true">
        @if($publicRow && $cover)
            <x-card-cover :cover="$cover" :eager="false" :alt="$title" sizes="52px" />
        @else
        <img loading="lazy" alt="" src="{{ $cover ? \App\Services\CardCover::url($cover,480) : asset('images/default-reel-bg.png') }}">
        @endif
    </a>
    <div>
        <a dir="auto" lang="{{ str_replace('_', '-', $clip->language) }}" class="sh-song-text ws-title"
           @if($publicRow && isset($liked) && $clip->lyrics_public && $clip->lyrics_input)
               title="{{ Str::limit($clip->lyrics_input, 80) }}"
           @endif
           href="{{ $url }}">{{ $title }}</a>
        <small>@if($multilingual ?? false)<bdi lang="{{ str_replace('_', '-', $clip->language) }}">{{ $languageNames[$clip->language] }}</bdi> · @endif{{ $duration ? gmdate('i:s',(int)$duration).' · ' : '' }}{{ \App\Services\InterfaceFormat::date($clip->created_at,'M j, Y') }} @unless($publicRow) @include('pages.studio.partials.version-label') @endunless @if($publicRow && isset($liked))<button type="button" class="discover-like-btn discover-like-chip {{ $liked ? 'is-liked' : '' }}" data-slug="{{ $clip->slug }}" data-liked="{{ (int)$liked }}">♥ <span class="like-count">{{ \App\Services\InterfaceFormat::number($clip->like_count ?? 0) }}</span></button>@endif</small>
        @if($clip->status==='processing')<small>{{ __('ui.dashboard.badge_processing') }}</small>@endif
        @if($clip->status==='failed')<small>{{ $failureReasons[$clip->id] ?? __('ui.dashboard.badge_failed') }}</small>@endif
    </div>
    @if($audio && $clip->status==='ready')
        <button type="button" class="ws-play" data-row-play="{{ $audio->delivery_url }}" aria-label="{{ __('ui.common.play') }}" aria-pressed="false" data-pause="{{ __('ui.common.pause') }}">▶</button>
    @else
        <span></span>
    @endif
    @unless($publicRow)
    <details class="ws-menu">
        <summary aria-label="{{ __('ui.song_studio.more') }}">•••</summary>
        <div class="sh-card">
            <a href="{{ $url }}">{{ __('ui.dashboard.open_studio') }}</a>
            @if($audio && $clip->allow_download)<a download href="{{ $audio->download_url }}">{{ __($audio->type === 'song_audio' && $audio->mime_type !== 'audio/wav' ? 'ui.song_studio.download_song' : 'ui.common.download') }}</a>@endif
            @include('pages.studio.partials.public-link', ['playerLink' => $clip->publicPlayerLink()])
            @if(in_array($clip->id,$managed,true)) @include('components.internal-visibility') @endif
            <small>{{ $langLabel }} · {{ $typeLabel }}</small>
            @if(isset($clip->ai_metadata['owner_pronounce']) && \App\Services\OwnerSongs::enabled(auth()->user()))
                <small>{{ __('song_edit.'.($clip->ai_metadata['owner_pronounce'] ? 'on' : 'off')) }}</small>
            @endif
        </div>
    </details>
    <div class="ws-expiry"><x-clip-file-expiry :clip="$clip" /></div>
    @endunless
</article>
