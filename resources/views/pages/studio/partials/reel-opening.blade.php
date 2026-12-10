@foreach(\App\Services\Reels\ReelHeader::FIELDS as $field)
    <label class="sh-field sh-label">
        {{ __('reel_photo.'.$field) }}
        <input class="sh-input" type="text" name="{{ $field }}" maxlength="60"
            lang="{{ str_replace('_', '-', $clip->language) }}"
            dir="{{ \App\Services\Reels\LyricTiming::direction((string) $clip->language) }}"
            value="{{ old($field) }}">
    </label>
    @error($field)<p class="sh-notice sh-notice--warning" role="alert">{{ $message }}</p>@enderror
@endforeach
