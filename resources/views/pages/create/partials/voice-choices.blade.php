@php
    $initialVoice = old('voice');
    $initialVoice = \App\Services\SongVoices::normalize(is_string($initialVoice) ? $initialVoice : null);
@endphp
<div class="create-v2__voice-list voice-choice-list" data-voice-choices>
    @foreach(\App\Services\SongVoices::values() as $value)
        @php([$label, $description] = __('ui.voices.options.'.$value))
        <label class="create-v2__voice-card voice-choice-card">
            <input type="radio" name="voice" value="{{ $value }}" data-voice-label="{{ $label }}" @checked($initialVoice === $value)>
            <span class="create-v2__voice-icon" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M6 10v2a6 6 0 0 0 12 0v-2M12 18v4m-4 0h8"/></svg></span>
            <span dir="auto"><strong>{{ $label }}</strong><small>{{ $description }}</small></span>
            <span class="create-v2__check" aria-hidden="true">✓</span>
        </label>
    @endforeach
</div>
