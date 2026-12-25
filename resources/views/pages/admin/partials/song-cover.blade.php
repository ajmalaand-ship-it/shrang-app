<div class="showcase-cover song-art">
    <svg viewBox="0 0 48 48" width="56" height="56" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round">
        <path d="M5 22v4m6-10v16m6-23v30m7-24v18m7-22v26m6-19v12m6-8v4"/>
    </svg>
    @if($card['cover'])
        <img loading="lazy" src="{{ $card['cover'] }}&amp;width=480" srcset="{{ $card['cover'] }}&amp;width=480 480w, {{ $card['cover'] }}&amp;width=960 960w" sizes="100px" alt="" onerror="this.remove()">
    @endif
</div>
