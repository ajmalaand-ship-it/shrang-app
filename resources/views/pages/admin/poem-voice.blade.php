@php
    $languages = \App\Services\AI\PoemVoice::LANGUAGES;
    $selected = $source?->language ?? old('language', 'ps');
    $selected = is_string($selected) && isset($languages[$selected]) ? $selected : 'ps';
@endphp
<p>{{ __('music_lab.voice_only') }}</p>
<form method="post" action="{{ route('admin.music-lab.review') }}" class="lab-stack" id="poem-voice">
    @csrf
    <input type="hidden" name="submission" value="{{ Str::uuid() }}">
    <input type="hidden" name="provider" value="gemini_tts">
    @if($source)
        <input type="hidden" name="voice_source" value="{{ $source->id }}">
        <p>{{ __('music_lab.saved_voice') }} · {{ $source->title }}</p>
        <audio controls preload="none" src="{{ route('admin.music-lab.audio', ['song' => $source] + (isset(\App\Services\AI\PoemVoice::details($source)['voice_file']) ? ['track' => 'voice'] : [])) }}"></audio>
    @else
    <label>{{ __('music_lab.poem') }}
        <textarea class="sh-input" style="height:auto;line-height:1.9" rows="8" dir="auto" required name="lyrics" maxlength="6000">
{{ old('lyrics') }}</textarea>
    </label>
    <div class="lab-grid">
        <label>{{ __('music_lab.language') }}
            <select class="sh-input" name="language">
                @foreach($languages as $code => $label)
                    <option value="{{ $code }}" data-direction="{{ __('music_lab.direction_'.$code) }}" data-bed="{{ __('music_lab.bed_'.$code) }}" @selected($selected === $code)>{{ $label }}</option>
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
        <textarea class="sh-input" style="height:auto;line-height:1.6" rows="4" dir="auto" required name="direction" maxlength="1000">{{ old('direction', __('music_lab.direction_'.$selected)) }}</textarea>
    </label>
    @endif
    @include('pages.admin.poem-music')
    <button class="sh-btn sh-btn--primary">{{ __('music_lab.review_voice') }}</button>
</form>
<script type="module">
    const form = document.getElementById('poem-voice');
    const {language, direction, text_mode: mode, music, description} = form.elements;
    function updateMusic() {
        form.querySelectorAll('[data-mode]').forEach(label => {
            const show = label.dataset.mode.split(' ').includes(music.value);
            label.style.display = show ? '' : 'none';
            label.querySelector('textarea,select').disabled = !show;
        });
        description.required = music.value === 'new';
        if (!language) form.querySelector('button').textContent = music.value === 'reuse'
            ? @js(__('music_lab.remix')) : @js(__('music_lab.review_voice'));
    }
    music.addEventListener('change', updateMusic);
    updateMusic();
    if (language) {
        let previous = language.selectedOptions[0].dataset;
        language.addEventListener('change', () => {
            const next = language.selectedOptions[0].dataset;
            if (direction.value === previous.direction) direction.value = next.direction;
            if (description.value === previous.bed) description.value = next.bed;
            previous = next;
            mode.options[1].disabled = language.value === 'fa_ir';
            if (mode.options[1].disabled) mode.value = 'written';
        });
    }
</script>
