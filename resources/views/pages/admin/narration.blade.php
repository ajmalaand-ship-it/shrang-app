@extends('layouts.admin')
@section('title', __('narration.name'))
@section('content')
<h1>{{ __('narration.name') }}</h1>
@if(session('success')) <p role="status">{{ session('success') }}</p> @endif
<form method="POST" action="{{ route('admin.narration.save') }}" class="sh-stack">
    @csrf
    <label>{{ __('narration.name') }}
        <select name="everyone" class="sh-input">
            <option value="0">{{ __('steps.admins') }}</option>
            <option value="1" @selected($settings['everyone'] ?? false)>{{ __('steps.everyone') }}</option>
        </select>
    </label>
    @foreach($languages as $language)
        <section class="sh-card sh-stack">
            <h2>{{ app(\App\Services\LanguageService::class)->generationLanguages()[$language]['english'] }}</h2>
            <h3>{{ __('ui.create_choices.voice') }}</h3>
            @foreach($voices as $voice)
                <div>
                    <label>
                        {{ __('narration.'.$voice) }}
                        <select name="voices[{{ $language }}][]" class="sh-input">
                            <option value="">{{ __('narration.remove') }}</option>
                            <option value="{{ $voice }}" @selected(in_array($voice, $settings['voices'][$language] ?? [], true))>{{ __('narration.keep') }}</option>
                        </select>
                    </label>
                    <audio style="display:block;max-width:100%" controls preload="none" src="{{ route('narration.sample', [$language,$voice]) }}"></audio>
                </div>
            @endforeach
            <h3>{{ __('narration.types') }}</h3>
            @foreach($types as $type)
                <label><input type="checkbox" name="types[{{ $language }}][]" value="{{ $type }}" @checked(in_array($type, $settings['types'][$language] ?? [], true))> {{ __('narration.'.$type) }}</label>
                @if($language === 'ps')
                    <audio style="display:block;max-width:100%" controls preload="none" src="{{ route('narration.sample', ['test',$type]) }}"></audio>
                @endif
            @endforeach
        </section>
    @endforeach
    <button class="sh-btn sh-btn--primary">{{ __('ui.common.save') }}</button>
</form>
<script>
document.addEventListener('play', e => document.querySelectorAll('audio').forEach(a => { if (a !== e.target) a.pause(); }), true);
</script>
@endsection
