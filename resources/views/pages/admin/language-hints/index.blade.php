@extends('layouts.admin')

@section('title', 'Pashto Pronunciation — Admin')

@section('content')
<div class="sh-page-wrap admin-lh-page">
    <header class="sh-section">
        <h1 class="sh-heading">Pashto Pronunciation</h1>
        <p class="sh-text-muted">Save a correction once and active future Pashto lyrics will reuse it. Original lyrics always remain unchanged.</p>
    </header>

    @if (session('success'))<div class="sh-notice sh-notice--success">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="sh-notice sh-notice--error">{{ $errors->first() }}</div>@endif

    <section class="sh-card sh-section">
        <div class="sh-card__header">Test / Preview — local only, no Lyria call or credits</div>
        <div class="sh-card__body">
            <form method="POST" action="{{ route('admin.language-hints.preview') }}">@csrf
                <div class="sh-field"><label class="sh-label" for="preview_text">Pashto line</label><textarea dir="rtl" id="preview_text" name="preview_text" class="sh-textarea" rows="3" required>{{ old('preview_text') }}</textarea></div>
                <input type="hidden" name="preview_provider" value="lyria">
                <button class="sh-btn sh-btn--primary" type="submit">Preview</button>
            </form>
            @isset($preview)
                <dl>
                    <dt>Original</dt><dd dir="rtl" style="white-space:pre-wrap">{{ $preview['original_text'] }}</dd>
                    <dt>Matched hint</dt><dd>{{ collect($preview['matched_rules'])->where('effective', true)->pluck('target')->implode(', ') ?: 'None' }}</dd>
                    <dt>Lyria pronunciation instruction</dt><dd>{{ $preview['provider_guidance'] ?: 'None' }}</dd>
                    <dt>Original lyrics changed</dt><dd>NO</dd>
                    <dt>Singing Version used</dt><dd>{{ $preview['singing_version'] !== $preview['normalized_text'] ? 'YES' : 'NO' }}</dd>
                </dl>
            @endisset
        </div>
    </section>

    <section class="sh-card sh-section">
        <div class="sh-card__header">Add pronunciation hint</div>
        <div class="sh-card__body">
            <form method="POST" action="{{ route('admin.language-hints.store') }}">@csrf
                <input type="hidden" name="language_code" value="ps">
                <input type="hidden" name="match_mode" value="word">
                <input type="hidden" name="provider" value="lyria">
                <input type="hidden" name="is_active" value="0">
                <div class="sh-field"><label class="sh-label" for="word">Pashto word / phrase</label><input dir="rtl" id="word" name="word" class="sh-input" value="{{ old('word') }}" required></div>
                <div class="sh-field"><label class="sh-label" for="prompt_injection">Pronunciation instruction for Lyria</label><textarea id="prompt_injection" name="prompt_injection" class="sh-textarea" rows="3" required>{{ old('prompt_injection') }}</textarea></div>
                <div class="sh-field"><label class="sh-label" for="replacement_text">Singing Version replacement (optional)</label><input dir="rtl" id="replacement_text" name="replacement_text" class="sh-input" value="{{ old('replacement_text') }}"></div>
                <div class="sh-field"><label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', true))> Active</label></div>
                <details><summary>Advanced</summary>
                    <div class="sh-field"><label class="sh-label" for="source_reference">Source / reference (optional)</label><input id="source_reference" name="source_reference" class="sh-input" value="{{ old('source_reference') }}"></div>
                    <div class="sh-field"><label class="sh-label" for="notes">Internal notes (optional)</label><textarea id="notes" name="notes" class="sh-textarea" rows="2">{{ old('notes') }}</textarea></div>
                </details>
                <button type="submit" class="sh-btn sh-btn--primary">Save pronunciation</button>
            </form>
        </div>
    </section>

    <section class="sh-card sh-section">
        <div class="sh-card__header">Saved hints <span class="sh-badge">{{ $hints->total() }}</span></div>
        <div class="sh-card__body">
            @if ($hints->isEmpty())
                <p class="sh-text-muted">No hints yet.</p>
            @else
                <table class="admin-lh-table"><thead><tr><th>Word / phrase</th><th>Lyria instruction</th><th>Singing Version</th><th>Status</th><th></th></tr></thead><tbody>
                @foreach ($hints as $hint)
                    <tr><td dir="rtl">{{ $hint->word }}</td><td>{{ $hint->prompt_injection ?: 'None' }}</td><td dir="rtl">{{ $hint->replacement_text ?: 'None' }}</td><td>{{ $hint->is_active ? 'Active' : 'Inactive' }}</td><td>
                        <a class="sh-btn sh-btn--ghost sh-btn--sm" href="{{ route('admin.language-hints.edit', $hint) }}">Edit</a>
                        <form method="POST" action="{{ route('admin.language-hints.toggle', $hint) }}" style="display:inline">@csrf @method('PATCH')<button class="sh-btn sh-btn--ghost sh-btn--sm">{{ $hint->is_active ? 'Deactivate' : 'Activate' }}</button></form>
                        <form method="POST" action="{{ route('admin.language-hints.retire', $hint) }}" style="display:inline">@csrf @method('PATCH')<button class="sh-btn sh-btn--ghost sh-btn--sm">Retire</button></form>
                        <form method="POST" action="{{ route('admin.language-hints.destroy', $hint) }}" style="display:inline" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, 'Delete this hint?')">@csrf @method('DELETE')<button class="sh-btn sh-btn--danger sh-btn--sm">Delete</button></form>
                    </td></tr>
                @endforeach
                </tbody></table>
                <div style="margin-top: 1rem;">{{ $hints->links() }}</div>
            @endif
        </div>
    </section>
</div>
@endsection
