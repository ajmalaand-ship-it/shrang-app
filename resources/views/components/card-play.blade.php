<button type="button" {{ $attributes->class('sh-card-play') }} data-showcase-play
        data-play="{{ __('ui.common.play') }}" data-pause="{{ __('ui.common.pause') }}"
        aria-label="{{ __('ui.common.play') }}" aria-pressed="false">
    <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
        <path class="sh-card-play__play" d="M6 3.5v17L21 12z"/>
        <path class="sh-card-play__pause" d="M5 4h5v16H5zM14 4h5v16h-5z"/>
    </svg>
</button>
