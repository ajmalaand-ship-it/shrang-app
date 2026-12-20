@if(auth()->check() && app(\App\Services\AdminSongPublication::class)->enabled())
    @php($previousChoice = app(\App\Services\AdminSongPublication::class)->previousChoice(auth()->user()))
    <div class="sh-field sh-stack sh-stack--sm" role="radiogroup" aria-labelledby="visibility-label" data-song-choice>
        <strong class="sh-label" id="visibility-label">{{ __('publication.choose') }}</strong>
        @foreach(['public', 'private'] as $visibility)
            <label class="sh-label">
                <input type="radio" name="visibility" required autocomplete="off" value="{{ $visibility }}"
                       @disabled($visibility === 'public' && !auth()->user()->email_verified_at)>
                <span @class(['sh-badge' => $previousChoice === $visibility])>{{ __('publication.'.$visibility) }}</span>
                — {{ __('publication.'.$visibility.'_choice') }}
            </label>
        @endforeach
        @unless(auth()->user()->email_verified_at)
            <a href="{{ route('verification.notice') }}">{{ __('publication.verify') }}</a>
        @endunless
        <p role="alert" @unless($errors->has('visibility')) hidden @endunless>{{ __('publication.choose') }}</p>
    </div>
    <script>
        (() => {
            const group = document.currentScript.previousElementSibling;
            const warning = group.querySelector('[role=alert]');
            group.addEventListener('change', () => warning.hidden = true);
            group.addEventListener('invalid', () => {
                warning.hidden = false;
                group.querySelector('input:enabled').focus();
                requestAnimationFrame(() => group.scrollIntoView({ block: 'center' }));
            }, true);
        })();
    </script>
@endif
