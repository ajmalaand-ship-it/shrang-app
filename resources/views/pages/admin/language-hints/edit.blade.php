@extends('layouts.admin')
@section('title', 'Edit pronunciation — Admin')
@section('content')
<div class="sh-page-wrap"><section class="sh-card sh-section"><div class="sh-card__header">Edit pronunciation</div><div class="sh-card__body">
<form method="POST" action="{{ route('admin.language-hints.update', $languageHint) }}">@csrf @method('PUT')
    <input type="hidden" name="language_code" value="{{ $languageHint->language_code }}">
    <input type="hidden" name="match_mode" value="{{ $languageHint->match_mode }}">
    <input type="hidden" name="provider" value="{{ $languageHint->provider }}">
    <input type="hidden" name="is_active" value="0">
    <div class="sh-field"><label class="sh-label" for="word">Pashto word / phrase</label><input dir="rtl" class="sh-input" id="word" name="word" value="{{ old('word', $languageHint->word) }}" required></div>
    <div class="sh-field"><label class="sh-label" for="prompt_injection">Pronunciation instruction for Lyria</label><textarea class="sh-textarea" id="prompt_injection" name="prompt_injection" rows="3" required>{{ old('prompt_injection', $languageHint->prompt_injection) }}</textarea></div>
    <div class="sh-field"><label class="sh-label" for="replacement_text">Singing Version replacement (optional)</label><input dir="rtl" class="sh-input" id="replacement_text" name="replacement_text" value="{{ old('replacement_text', $languageHint->replacement_text) }}"></div>
    <div class="sh-field"><label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $languageHint->is_active))> Active</label></div>
    <details><summary>Advanced</summary>
        <div class="sh-field"><label class="sh-label" for="source_reference">Source / reference (optional)</label><input class="sh-input" id="source_reference" name="source_reference" value="{{ old('source_reference', $languageHint->source_reference) }}"></div>
        <div class="sh-field"><label class="sh-label" for="notes">Internal notes (optional)</label><textarea class="sh-textarea" id="notes" name="notes" rows="2">{{ old('notes', $languageHint->notes) }}</textarea></div>
    </details>
    @if($errors->any())<div class="sh-notice sh-notice--error">{{ $errors->first() }}</div>@endif
    <button class="sh-btn sh-btn--primary" type="submit">Save pronunciation</button>
</form></div></section></div>
@endsection
