        <form method="POST" action="{{ route('studio.delete', $clip) }}" data-confirm-message="{{ __('ui.studio.delete_clip_confirm') }}" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, this.dataset.confirmMessage);">
            @csrf
            @method('DELETE')
            <button type="submit" class="sh-btn sh-btn--danger">{{ __($clip->isNarration() ? 'narration.delete' : 'ui.song_studio.delete') }}</button>
        </form>
