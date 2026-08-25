@extends('layouts.admin')

@section('title', 'Pronunciation Knowledge Base — Admin')

@section('content')
<div class="sh-page-wrap admin-lh-page">

    <header class="sh-section">
        <h1 class="sh-heading">Pronunciation Knowledge Base</h1>
        <p class="sh-text-muted">
            Match targets recognize text. Provider pronunciation guidance is separate from an optional derived Singing Version replacement. Original lyrics always remain canonical.
        </p>
        <p class="sh-text-muted">Pashto audit: {{ $audit['total'] }} rules; {{ $audit['approved'] }} approved; {{ $audit['conflicts'] }} effective conflicts; {{ $audit['invalid'] }} invalid; {{ $audit['requiring_review'] }} require owner/linguistic review.</p>
    </header>

    @if (session('success'))
        <div class="sh-notice sh-notice--success">{{ session('success') }}</div>
    @endif

    @if ($errors->any())<div class="sh-notice sh-notice--error">{{ $errors->first() }}</div>@endif

    <section class="sh-card sh-section">
        <div class="sh-card__header">Owner QA preview — no provider call, generation, credits, or text persistence</div>
        <div class="sh-card__body">
            <form method="POST" action="{{ route('admin.language-hints.preview') }}">@csrf
                <div class="sh-field"><label class="sh-label" for="preview_text">Test Pashto text</label><textarea dir="rtl" id="preview_text" name="preview_text" class="sh-textarea" rows="4" required>{{ old('preview_text') }}</textarea></div>
                <div class="sh-field"><label class="sh-label" for="manual_singing_version">Optional manual Singing Version</label><textarea dir="rtl" id="manual_singing_version" name="manual_singing_version" class="sh-textarea" rows="3">{{ old('manual_singing_version') }}</textarea></div>
                <input type="hidden" name="preview_provider" value="lyria"><button class="sh-btn sh-btn--primary" type="submit">Preview locally</button>
            </form>
            @isset($preview)
                <dl><dt>Original</dt><dd dir="rtl" style="white-space:pre-wrap">{{ $preview['original_text'] }}</dd><dt>Normalized</dt><dd dir="rtl" style="white-space:pre-wrap">{{ $preview['normalized_text'] }}</dd><dt>Derived Singing Version</dt><dd dir="rtl" style="white-space:pre-wrap">{{ $preview['singing_version'] }}</dd><dt>Provider guidance that would be used</dt><dd>{{ $preview['provider_guidance'] ?: 'None' }}</dd><dt>Manual override</dt><dd>{{ $preview['manual_override'] ? 'YES' : 'NO' }}</dd><dt>Processing version</dt><dd>{{ $preview['processing_version'] }}</dd></dl>
                <table class="admin-lh-table"><thead><tr><th>Matched target</th><th>Review</th><th>Effective</th><th>Hint used</th><th>Replacement used</th><th>Ignored reason</th></tr></thead><tbody>@forelse($preview['matched_rules'] as $match)<tr><td dir="rtl">{{ $match['target'] }}</td><td>{{ $match['review_status'] }}</td><td>{{ $match['effective'] ? 'YES' : 'NO' }}</td><td>{{ $match['provider_hint_used'] ? 'YES' : 'NO' }}</td><td>{{ $match['replacement_used'] ? 'YES' : 'NO' }}</td><td>{{ $match['ignored_reason'] ?? '—' }}</td></tr>@empty<tr><td colspan="6">No rules matched.</td></tr>@endforelse</tbody></table>
            @endisset
        </div>
    </section>

    <section class="sh-card sh-section">
        <div class="sh-card__header">Add Hint</div>
        <div class="sh-card__body">
            <form method="POST" action="{{ route('admin.language-hints.store') }}">
                @csrf
                <div class="sh-grid admin-lh-form-grid">
                    <div class="sh-field">
                        <label class="sh-label" for="language_code">Language</label>
                        <select id="language_code" name="language_code" class="sh-select" required>
                            <option value="">— select —</option>
                            @foreach ($languages as $code)
                                <option value="{{ $code }}" @selected(old('language_code') === $code)>
                                    {{ strtoupper($code) }}
                                </option>
                            @endforeach
                        </select>
                        @error('language_code')
                            <span class="sh-field-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="sh-field">
                        <label class="sh-label" for="match_mode">Match mode</label>
                        <select id="match_mode" name="match_mode" class="sh-select" required><option value="word">Whole word/phrase</option><option value="character">Character</option></select>
                    </div>
                    <div class="sh-field">
                        <label class="sh-label" for="replacement_text">Singing Version replacement (optional)</label>
                        <input id="replacement_text" name="replacement_text" type="text" class="sh-input" value="{{ old('replacement_text') }}">
                    </div>
                    <div class="sh-field">
                        <label class="sh-label" for="source_reference">Source / approval reference</label>
                        <input id="source_reference" name="source_reference" type="text" class="sh-input" value="{{ old('source_reference') }}">
                    </div>
                    <div class="sh-field">
                        <label class="sh-label" for="word">Match target</label>
                        <input id="word" name="word" type="text" class="sh-input"
                               value="{{ old('word') }}" required>
                        @error('word')
                            <span class="sh-field-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="sh-field">
                        <label class="sh-label" for="phoneme_hint">Phoneme Hint</label>
                        <input id="phoneme_hint" name="phoneme_hint" type="text"
                               class="sh-input" value="{{ old('phoneme_hint') }}">
                    </div>
                    <div class="sh-field">
                        <label class="sh-label" for="provider">Provider (optional)</label>
                        <select id="provider" name="provider" class="sh-select"><option value="">All/current providers</option><option value="lyria">Lyria</option></select>
                    </div>
                    <div class="sh-field"><label class="sh-label" for="dialect_scope">Dialect/scope</label><select id="dialect_scope" name="dialect_scope" class="sh-select"><option value="general">General / dialect-neutral</option><option value="kandahari">Kandahari / Southwestern</option><option value="eastern">Eastern / Northeastern</option><option value="other">Other / future</option></select></div>
                    <div class="sh-field"><label class="sh-label" for="provenance_type">Provenance</label><select id="provenance_type" name="provenance_type" class="sh-select"><option value="experimental">Experimental / unverified</option><option value="owner_native_speaker">Ajmal / native-speaker review</option><option value="published_source">Published source</option><option value="lyria_listening_test">Lyria listening test</option></select></div>
                </div>
                <div class="sh-field" style="margin-top: 1rem;">
                    <label class="sh-label" for="prompt_injection">Provider pronunciation instruction</label>
                    <textarea id="prompt_injection" name="prompt_injection"
                              class="sh-textarea" rows="3">{{ old('prompt_injection') }}</textarea>
                    @error('prompt_injection')
                        <span class="sh-field-error">{{ $message }}</span>
                    @enderror
                </div>
                <div class="sh-field">
                    <label class="sh-label" for="notes">Notes</label>
                    <textarea id="notes" name="notes" class="sh-textarea"
                              rows="2">{{ old('notes') }}</textarea>
                </div>
                <div class="sh-field"><label class="sh-label" for="review_note">Owner review note</label><textarea id="review_note" name="review_note" class="sh-textarea" rows="2">{{ old('review_note') }}</textarea></div>
                <button type="submit" class="sh-btn sh-btn--primary">Save as review required</button>
            </form>
        </div>
    </section>

    <section class="sh-card sh-section">
        <div class="sh-card__header">
            All Hints
            <span class="sh-badge">{{ $hints->total() }}</span>
        </div>
        <div class="sh-card__body">
            @if ($hints->isEmpty())
                <p class="sh-text-muted">No hints yet.</p>
            @else
                <table class="admin-lh-table">
                    <thead>
                        <tr>
                            <th>Lang</th>
                            <th>Target / match</th>
                            <th>Provider guidance</th>
                            <th>Singing replacement</th>
                            <th>Scope / provider</th>
                            <th>Provenance / review</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($hints as $hint)
                            <tr>
                                <td><span class="sh-badge sh-badge--lang">{{ strtoupper($hint->language_code) }}</span></td>
                                <td><div dir="rtl">{{ $hint->word }}</div><small>{{ $hint->match_mode }}</small></td>
                                <td><div>{{ $hint->phoneme_hint ?: 'No phoneme note' }}</div><small>{{ $hint->prompt_injection ?: 'No provider instruction' }}</small></td>
                                <td dir="rtl">{{ $hint->replacement_text ?: 'None' }}</td>
                                <td>{{ $hint->dialect_scope }}<br><small>{{ $hint->provider ?: 'all/current' }}</small></td>
                                <td>{{ $hint->provenance_type }}<br><small>{{ $hint->source_reference ?: 'No source recorded' }}</small><br><strong>{{ strtoupper($hint->review_status) }}</strong></td>
                                <td>{{ $hint->is_active ? 'Active' : 'Inactive' }}</td>
                                <td>
                                    <a class="sh-btn sh-btn--ghost sh-btn--sm" href="{{ route('admin.language-hints.edit', $hint) }}">Edit</a>
                                    <form method="POST" action="{{ route('admin.language-hints.toggle', $hint) }}" style="display:inline">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="sh-btn sh-btn--ghost sh-btn--sm">{{ $hint->is_active ? 'Deactivate' : 'Activate' }}</button>
                                    </form>
                                    @if($hint->review_status === 'approved')
                                        <form method="POST" action="{{ route('admin.language-hints.unapprove', $hint) }}" style="display:inline">@csrf @method('PATCH')<button class="sh-btn sh-btn--ghost sh-btn--sm">Unapprove</button></form>
                                    @else
                                        <form method="POST" action="{{ route('admin.language-hints.approve', $hint) }}" style="display:inline">@csrf @method('PATCH')<input type="hidden" name="provenance_type" value="{{ $hint->provenance_type === 'experimental' ? 'owner_native_speaker' : $hint->provenance_type }}"><button class="sh-btn sh-btn--primary sh-btn--sm">Approve as owner-reviewed</button></form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.language-hints.retire', $hint) }}" style="display:inline">@csrf @method('PATCH')<button class="sh-btn sh-btn--ghost sh-btn--sm">Retire</button></form>
                                    <form method="POST"
                                          action="{{ route('admin.language-hints.destroy', $hint) }}"
                                          onsubmit="return confirm('Delete this hint?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="sh-btn sh-btn--danger sh-btn--sm">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div style="margin-top: 1rem;">
                    {{ $hints->links() }}
                </div>
            @endif
        </div>
    </section>

</div>
@endsection
