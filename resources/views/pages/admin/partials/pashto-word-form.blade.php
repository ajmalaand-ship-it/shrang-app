@php
    $testStore = app(\App\Services\SongTestStore::class);
    $requestedWord = request()->query('correct');
    $reportedWord = is_string($requestedWord) && $testStore->allows(auth()->user())
        && isset($testStore->read()['waiting'][$requestedWord]) ? $requestedWord : null;
@endphp
<div id="word-editor" class="word-box" data-edit-word="{{ $entry?->word }}">
    <h3>Add or correct a word</h3>
    <form method="POST" action="{{ $entry ? route('admin.pashto-pronunciation.words.correct', ['word' => $entry->word]) : route('admin.pashto-pronunciation.words.save') }}#word-editor">
        @csrf
        @if($entry) @method('PUT') @endif
        <div class="word-fields">
            <label>Word
                <input class="sh-input" name="word" value="{{ $entry->typed_word ?? $entry?->word ?? old('word', $reportedWord) }}"
                    lang="ps" dir="rtl" maxlength="80" required @readonly($entry !== null)>
            </label>
            <label>Your version with harakat (optional)
                <input class="sh-input" name="marked" value="{{ old('marked', $entry?->marked) }}"
                    lang="ps" dir="rtl" maxlength="300">
            </label>
            <label>Sing it as (optional)
                <input class="sh-input" name="sing_as" value="{{ old('sing_as', $entry->sing_as ?? '') }}"
                    lang="ps" dir="rtl" maxlength="300" placeholder="منړه">
            </label>
        </div>
        <div class="actions">
            <button class="sh-btn sh-btn--primary">Save word</button>
            @if($entry)
                <a class="sh-btn sh-btn--ghost" href="{{ route('admin.pashto-pronunciation.index', request()->only('search', 'source', 'letter', 'page')) }}#word-editor">Clear</a>
            @endif
        </div>
    </form>
    @if($entry?->source === 'admin')
        <form method="POST" action="{{ route($hasLearned ? 'admin.pashto-pronunciation.words.learned' : 'admin.pashto-pronunciation.words.delete') }}#word-editor"
            data-confirm-word="{{ $hasLearned ? 'Remove your version and use the learned version?' : 'Delete this word from the dictionary?' }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="word" value="{{ $entry->word }}">
            <input type="hidden" name="confirmed" value="0">
            <button class="sh-btn sh-btn--ghost">{{ $hasLearned ? 'Back to learned' : 'Delete word' }}</button>
        </form>
    @endif
</div>
