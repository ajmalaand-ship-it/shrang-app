@extends('layouts.admin')
@section('title', 'Edit pronunciation rule — Admin')
@section('content')
<div class="sh-page-wrap"><section class="sh-card sh-section"><div class="sh-card__header">Edit pronunciation rule</div><div class="sh-card__body">
<form method="POST" action="{{ route('admin.language-hints.update', $languageHint) }}">@csrf @method('PUT')
<p class="sh-text-muted">Material changes to an approved rule automatically return it to review required.</p>
@foreach(['word' => 'Match target', 'replacement_text' => 'Singing Version replacement (optional)', 'source_reference' => 'Source / approval reference', 'phoneme_hint' => 'Pronunciation / phoneme note'] as $field => $label)
<div class="sh-field"><label class="sh-label" for="{{ $field }}">{{ $label }}</label><input class="sh-input" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $languageHint->$field) }}" {{ $field === 'word' ? 'required' : '' }}></div>
@endforeach
<div class="sh-field"><label class="sh-label">Language</label><select class="sh-select" name="language_code">@foreach($languages as $code)<option value="{{ $code }}" @selected(old('language_code', $languageHint->language_code) === $code)>{{ strtoupper($code) }}</option>@endforeach</select></div>
<div class="sh-field"><label class="sh-label">Match mode</label><select class="sh-select" name="match_mode"><option value="word" @selected($languageHint->match_mode === 'word')>Whole word/phrase</option><option value="character" @selected($languageHint->match_mode === 'character')>Character</option></select></div>
<div class="sh-field"><label class="sh-label">Dialect/scope</label><select class="sh-select" name="dialect_scope">@foreach(['general'=>'General / dialect-neutral','kandahari'=>'Kandahari / Southwestern','eastern'=>'Eastern / Northeastern','other'=>'Other / future'] as $value=>$label)<option value="{{ $value }}" @selected(old('dialect_scope', $languageHint->dialect_scope) === $value)>{{ $label }}</option>@endforeach</select></div>
<div class="sh-field"><label class="sh-label">Provenance</label><select class="sh-select" name="provenance_type">@foreach(['experimental'=>'Experimental / unverified','owner_native_speaker'=>'Ajmal / native-speaker review','published_source'=>'Published source','lyria_listening_test'=>'Lyria listening test'] as $value=>$label)<option value="{{ $value }}" @selected(old('provenance_type', $languageHint->provenance_type) === $value)>{{ $label }}</option>@endforeach</select></div>
<div class="sh-field"><label class="sh-label">Provider applicability</label><select class="sh-select" name="provider"><option value="" @selected(!$languageHint->provider)>All/current providers</option><option value="lyria" @selected($languageHint->provider === 'lyria')>Lyria</option></select></div>
<div class="sh-field"><label class="sh-label">Provider pronunciation instruction</label><textarea class="sh-textarea" name="prompt_injection" rows="3">{{ old('prompt_injection', $languageHint->prompt_injection) }}</textarea></div>
<div class="sh-field"><label class="sh-label">Notes</label><textarea class="sh-textarea" name="notes" rows="3">{{ old('notes', $languageHint->notes) }}</textarea></div>
<div class="sh-field"><label class="sh-label">Owner review note</label><textarea class="sh-textarea" name="review_note" rows="3">{{ old('review_note', $languageHint->review_note) }}</textarea></div>
@if($errors->any())<div class="sh-notice sh-notice--error">{{ $errors->first() }}</div>@endif
<button class="sh-btn sh-btn--primary" type="submit">Save validated rule</button>
</form></div></section></div>
@endsection
