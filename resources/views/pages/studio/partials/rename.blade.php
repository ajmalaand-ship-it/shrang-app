        <form id="song-title-form" method="POST" action="{{ route('studio.rename', $clip) }}" data-song-rename @if(!$errors->has('title')) hidden @endif>
            @csrf
            @method('PATCH')
            <label class="sh-label" for="song-title">{{ __('ui.studio.clip_name_label') }}</label>
            <input class="sh-input{{ ($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true)) ? ' sh-song-text' : '' }}"@if(($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true))) lang="{{ str_replace('_', '-', $clip->language) }}"@endif id="song-title" name="title" maxlength="200" required value="{{ old('title', $clip->title) }}">
            @error('title')<p class="sh-field-error">{{ $message }}</p>@enderror
            <button class="sh-btn sh-btn--ghost" type="submit">{{ __('ui.studio.save_name') }}</button>
        </form>
