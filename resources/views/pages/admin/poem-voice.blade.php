@php
    $languages = \App\Services\AI\PoemVoice::LANGUAGES;
    $selected = old('language', 'ps');
@endphp
<p>{{ __('music_lab.voice_only') }}</p>
<form method="post" action="{{ route('admin.music-lab.review') }}" class="lab-stack" id="poem-voice">
    @csrf
    <input type="hidden" name="submission" value="{{ Str::uuid() }}">
    <input type="hidden" name="provider" value="gemini_tts">
    <label>{{ __('music_lab.poem') }}
        <textarea class="sh-input" style="height:auto;line-height:1.9" rows="8" dir="auto" required name="lyrics" maxlength="6000">
{{ old('lyrics') }}</textarea>
    </label>
    <div class="lab-grid">
        <label>{{ __('music_lab.language') }}
            <select class="sh-input" name="language">
                @foreach($languages as $code => $label)
                    <option value="{{ $code }}" data-direction="{{ __('music_lab.default_direction', ['language' => $label]) }}" @selected($selected === $code)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('music_lab.voice') }}
            <select class="sh-input" name="voice">
                @foreach(\App\Services\AI\PoemVoice::VOICES as $name => $key)
                    <option value="{{ $name }}" @selected(old('voice') === $name)>{{ __('music_lab.'.$key) }} · {{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('music_lab.text') }}
            <select class="sh-input" name="text_mode">
                <option value="written">{{ __('music_lab.written') }}</option>
                <option value="marked" @selected(old('text_mode') === 'marked' && $selected !== 'fa_ir') @disabled($selected === 'fa_ir')>{{ __('music_lab.with_marks') }}</option>
            </select>
        </label>
    </div>
    <label>{{ __('music_lab.direction') }}
        <textarea class="sh-input" style="height:auto;line-height:1.6" rows="4" dir="auto" required name="direction" maxlength="1000">{{ old('direction', __('music_lab.default_direction', ['language' => $languages[is_string($selected) ? $selected : 'ps'] ?? 'Pashto'])) }}</textarea>
    </label>
    <button class="sh-btn sh-btn--primary">{{ __('music_lab.review_voice') }}</button>
</form>
<script type="module">
    const {language, direction, text_mode: mode} = document.getElementById('poem-voice').elements;
    let previous = language.selectedOptions[0].dataset.direction;
    language.addEventListener('change', () => {
        const next = language.selectedOptions[0].dataset.direction;
        if (direction.value === previous) direction.value = next;
        previous = next;
        mode.options[1].disabled = language.value === 'fa_ir';
        if (mode.options[1].disabled) mode.value = 'written';
    });
</script>
