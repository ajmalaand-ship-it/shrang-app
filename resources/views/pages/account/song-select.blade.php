<div class="sh-field">
    <label class="sh-label" for="song_language">{{ __('create_start.my_song_language') }}</label>
    <select id="song_language" name="song_language" class="sh-input" required>
        @if(! $selected)
            <option value="" disabled selected>—</option>
        @endif
        @foreach(app(\App\Services\LanguageService::class)->generationLanguages() as $code => $language)
            <option value="{{ $code }}" dir="auto" @selected($selected === $code)>{{ $language['native'] }}</option>
        @endforeach
    </select>
    @error('song_language') <span class="sh-field-error">{{ $message }}</span> @enderror
</div>
