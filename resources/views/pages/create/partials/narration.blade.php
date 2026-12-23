<form hidden id="reading-form" action="{{ route('create.narration') }}" method="post" novalidate
    data-options="{{ json_encode($readings) }}" data-default="{{ $defaultSongLanguage }}"
    data-labels="{{ json_encode(__('narration') + [
        'create' => __('offer.create'), 'public' => __('publication.public'), 'private' => __('publication.private'),
        'ps' => $v2Languages['ps']['english'], 'fa_af' => $v2Languages['fa_af']['english'], 'fa_ir' => $v2Languages['fa_ir']['english'],
    ]) }}"
    data-audio="{{ route('narration.sample', ['LANG','VOICE']) }}" data-verified="{{ (int) auth()->user()->hasVerifiedEmail() }}">
    @csrf
    <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
    <h2></h2>
    <div id="reading-options" class="sh-stack"></div>
    <div id="reading-text" hidden>
        <textarea class="sh-input sh-song-text" name="lyrics" rows="10" dir="auto" aria-label="{{ __('narration.text') }}"></textarea>
        <div role="status" hidden>{{ __('create_start.cleaned') }} <button type="button" class="sh-btn sh-btn--ghost">{{ __('create_start.undo') }}</button></div>
    </div>
    <div id="reading-review" hidden>
        <label>{{ __('narration.title') }} {{ __('ui.create.title_opt') }}
            <input name="title" class="sh-input" dir="auto" maxlength="200">
        </label>
        <div id="reading-rows"></div>
    </div>
    <p id="reading-estimate" aria-live="polite"></p>
    <div id="reading-terms" hidden>
        <x-legal-acceptance :action="__('offer.create')" />
        <p>{{ __('narration.refund') }}</p>
    </div>
</form>
<script src="{{ asset('js/narration.js') }}?v={{ filemtime(public_path('js/narration.js')) }}"></script>
