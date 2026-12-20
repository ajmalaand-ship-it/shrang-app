@if($clip->visibility === 'private' && !auth()->user()->email_verified_at)
    <a href="{{ route('verification.notice') }}">{{ __('publication.verify') }}</a>
@else
<form method="POST" action="{{ route('studio.admin-song-visibility', $clip) }}">
    @csrf
    @method('PATCH')
    <input type="hidden" name="visibility" value="{{ $clip->visibility === 'public' ? 'private' : 'public' }}">
    <button type="submit" class="sh-btn sh-btn--ghost sh-btn--sm">
        {{ __('internal_songs.'.($clip->visibility === 'public' ? 'private' : 'public')) }}
    </button>
</form>
@endif
