@extends('layouts.admin')
@section('title', __('create_smart.writer_admin'))
@section('content')
<div class="sh-stack">
    <nav class="showcase-actions" aria-label="{{ __('create_smart.ai_settings') }}">
        <a class="sh-btn sh-btn--ghost" href="{{ route('admin.ai.index') }}">{{ __('create_smart.ai_settings') }}</a>
        <a class="sh-btn sh-btn--primary" href="{{ route('admin.lyrics-writer.index') }}" aria-current="page">{{ __('create_smart.writer_admin') }}</a>
    </nav>
    <form method="POST" action="{{ route('admin.lyrics-writer.model') }}" class="sh-card">
        @csrf
        <div class="sh-card__body sh-stack">
            <label class="sh-label">{{ __('create_smart.model') }}
                <input class="sh-input" name="lyrics_model" value="{{ old('lyrics_model', $model) }}" maxlength="97" required>
            </label>
            @error('lyrics_model')<p class="sh-field-error" role="alert">{{ $message }}</p>@enderror
            <button class="sh-btn sh-btn--primary">{{ __('create_smart.save') }}</button>
        </div>
    </form>
    <form method="GET" action="{{ route('admin.lyrics-writer.index') }}" class="showcase-actions">
        <label class="sh-label">{{ __('create_smart.language') }}
            <select name="language" class="sh-select">
                @foreach($languages as $code => $item)
                    <option value="{{ $code }}" @selected($code === $language)>{{ $item['english'] }}</option>
                @endforeach
            </select>
        </label>
        <button class="sh-btn sh-btn--ghost">{{ __('create_smart.open') }}</button>
    </form>
    <form method="POST" action="{{ route('admin.lyrics-writer.update') }}" class="sh-card">
        @csrf
        <input type="hidden" name="language" value="{{ $language }}">
        <div class="sh-card__body sh-stack">
            <label class="sh-label">{{ __('create_smart.style_notes') }}<textarea class="sh-textarea" name="notes" rows="3" maxlength="2500">{{ old('notes', $guidance['notes']) }}</textarea></label>
            <label class="sh-label">{{ __('create_smart.examples') }}<textarea class="sh-textarea" name="examples" rows="5" dir="auto" maxlength="4000">{{ old('examples', $guidance['examples']) }}</textarea></label>
            <fieldset class="sh-stack">
                <legend>{{ __('create_smart.occasion_music') }}</legend>
                @foreach($music as $key => $direction)
                    <label class="sh-label">{{ __('ui.create_smart.occasions.'.$key) }}
                        <input class="sh-input" name="music[{{ $key }}]" value="{{ old('music.'.$key, $direction) }}" maxlength="180">
                    </label>
                @endforeach
            </fieldset>
            <button class="sh-btn sh-btn--primary">{{ __('create_smart.save') }}</button>
        </div>
    </form>
</div>
@endsection
