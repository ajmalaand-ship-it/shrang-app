@extends('layouts.admin')
@section('title', 'Edit pronunciation rule — Admin')
@section('content')
<div class="sh-page-wrap"><section class="sh-card sh-section"><div class="sh-card__header">Edit pronunciation rule</div><div class="sh-card__body">
<form method="POST" action="{{ route('admin.language-hints.update', $languageHint) }}">@csrf @method('PUT')
@foreach(['word' => 'Canonical input', 'replacement_text' => 'Derived Singing Version text', 'source_reference' => 'Source / approval reference', 'phoneme_hint' => 'Phoneme note', 'provider' => 'Provider'] as $field => $label)
<div class="sh-field"><label class="sh-label" for="{{ $field }}">{{ $label }}</label><input class="sh-input" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $languageHint->$field) }}" {{ $field === 'word' ? 'required' : '' }}></div>
@endforeach
<div class="sh-field"><label class="sh-label">Language</label><select class="sh-select" name="language_code">@foreach($languages as $code)<option value="{{ $code }}" @selected(old('language_code', $languageHint->language_code) === $code)>{{ strtoupper($code) }}</option>@endforeach</select></div>
<div class="sh-field"><label class="sh-label">Match mode</label><select class="sh-select" name="match_mode"><option value="word" @selected($languageHint->match_mode === 'word')>Whole word/phrase</option><option value="character" @selected($languageHint->match_mode === 'character')>Character</option></select></div>
<div class="sh-field"><label class="sh-label">Prompt pronunciation note</label><textarea class="sh-textarea" name="prompt_injection" rows="3">{{ old('prompt_injection', $languageHint->prompt_injection) }}</textarea></div>
<div class="sh-field"><label class="sh-label">Notes</label><textarea class="sh-textarea" name="notes" rows="3">{{ old('notes', $languageHint->notes) }}</textarea></div>
@if($errors->any())<div class="sh-notice sh-notice--error">{{ $errors->first() }}</div>@endif
<button class="sh-btn sh-btn--primary" type="submit">Save validated rule</button>
</form></div></section></div>
@endsection
