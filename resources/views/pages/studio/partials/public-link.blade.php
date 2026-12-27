@if($playerLink)
    <div class="song-link">
        <button class="sh-btn sh-btn--ghost" type="button" aria-live="polite" data-copy-player="{{ $playerLink }}" data-copied="{{ __('ui.player.link_copied') }}">{{ __('ui.dialog_messages.copy_link') }}</button>
        <input hidden readonly dir="ltr" aria-label="{{ __('ui.dialog_messages.copy_link') }}">
    </div>
@endif
