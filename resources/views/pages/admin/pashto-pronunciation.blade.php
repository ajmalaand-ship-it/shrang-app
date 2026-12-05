@extends('layouts.admin')
@section('title', 'Pashto pronunciation')
@section('content')
<style>
    .admin-body:has(.pashto-controls), .pashto-controls :is(input, select, textarea, button, pre) {
        font-family: var(--sh-font-rtl);
    }
    .pashto-controls { display: grid; gap: 1.25rem; min-width: 0; }
    .pashto-controls > section { min-width: 0; border: 1px solid var(--sh-border); }
    .pashto-controls :is(label, legend, summary, th, .sh-badge, .sh-btn, .sh-text-muted) { font-size: 14px; }
    .pashto-controls .sh-card { padding: 1rem 1.25rem; border-radius: var(--sh-radius-lg); background: var(--sh-dark-2); }
    .pashto-controls .sh-btn { min-height: 44px; }
    .pashto-controls .sh-btn--ghost { color: var(--sh-orange-light); }
    .pashto-controls h2 { font-size: 1.25rem; margin: 0; }
    .pashto-controls h3 { font-size: 1.05rem; margin: .55rem 0; }
    .pashto-controls .sh-text-muted { margin: .25rem 0 .8rem; }
    .pashto-controls .path { line-height: 2; }
    .pashto-controls .pronunciation-help summary { cursor: pointer; }
    .pashto-controls .pronunciation-help ol { padding-inline-start: 1.4rem; margin-block: .6rem; }
    .pashto-controls .recent-changes ul { padding-inline-start: 1.25rem; margin-block: .55rem; }
    .pashto-controls .pronunciation-help li, .pashto-controls .recent-changes li { margin-block: .35rem; }
    .pashto-controls .path strong { color: var(--sh-orange-light); }
    .pashto-controls .choices, .pashto-controls .actions { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; margin-block: .75rem; }
    .pashto-controls .choice { display: inline-flex; align-items: center; gap: .5rem; min-height: 44px; padding: .45rem .8rem; background: var(--sh-dark-3); border: 1px solid var(--sh-border); border-radius: var(--sh-radius); cursor: pointer; }
    .pashto-controls .choice:has(:checked) { border-color: var(--sh-orange); }
    .pashto-controls input:is([type=checkbox], [type=radio]) { accent-color: var(--sh-orange); }
    .pashto-controls .table-scroll { overflow-x: auto; }
    .pashto-controls table { width: 100%; }
    .pashto-controls tr.saved-word { background: rgba(232, 115, 42, .17); }
    .pashto-controls th, .pashto-controls td { padding: .55rem; text-align: start; vertical-align: middle; }
    .pashto-controls .sound-note { min-width: 13rem; }
    .pashto-controls .letter-input { width: 4rem; min-width: 3.4rem; text-align: center; }
    .pashto-controls [lang=ps] { font-size: clamp(18px, 2vw, 24px); line-height: 1.6; }
    .pashto-controls .rule-list { list-style: none; padding: 0; margin: 0 0 1rem; }
    .pashto-controls .rule { padding-block: .8rem; border-bottom: 1px solid var(--sh-border); }
    .pashto-controls .rule-heading { display: flex; align-items: center; gap: .6rem; }
    .pashto-controls .rule-built-in { font-size: 14px; font-weight: 400; color: var(--sh-text-muted); }
    .pashto-controls .rule-copy, .pashto-controls .rule-form textarea { font-size: 18px; }
    .pashto-controls .rule-switch { display: inline-flex; align-items: center; gap: .6rem; min-height: 44px; cursor: pointer; }
    .pashto-controls .rule-switch input {
        appearance: none; display: grid; align-items: center; justify-items: start;
        width: 2.65rem; height: 1.5rem; padding: .125rem; margin: 0;
        border: 1px solid var(--sh-text-muted); border-radius: var(--sh-radius-pill);
        background: var(--sh-dark-3); cursor: pointer;
    }
    .pashto-controls .rule-switch input::before {
        content: ""; width: 1.05rem; height: 1.05rem; border-radius: 50%; background: currentColor; color: #d2ccc4;
    }
    .pashto-controls .rule-switch input:checked { justify-items: end; background: #235336; border-color: #91dba9; }
    .pashto-controls .rule-switch input:checked::before { color: #c2f2d1; }
    .pashto-controls .rule-switch input:focus-visible { outline: 2px solid var(--sh-orange); outline-offset: 3px; }
    .pashto-controls .rule-state { color: var(--sh-text-muted); }
    .pashto-controls .rule-switch input:checked + .rule-state { color: #a3e5b9; }
    .pashto-controls .rule-form, .pashto-controls .word-box { display: grid; gap: .55rem; margin-block: .8rem; }
    .pashto-controls .word-box { padding: .8rem; background: var(--sh-dark-3); border-radius: var(--sh-radius); }
    .pashto-controls :is(.word-fields, .check-results) { display: grid; gap: .6rem; }
    .pashto-controls .word-fields { grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); }
    .pashto-controls .check-results > div { padding: .65rem; background: var(--sh-dark-3); border-radius: var(--sh-radius); }
    .pashto-controls .check-results .outgoing { border: 1px solid var(--sh-orange); }
    .pashto-controls pre { margin: .35rem 0 0; white-space: pre-wrap; overflow-wrap: anywhere; }
    .pashto-controls .yours { color: var(--sh-orange-light); }
</style>

<div class="admin-page pashto-controls">
    <details class="sh-card pronunciation-help" id="pashto-pronunciation-help"
             data-storage-key="shrang.pashto-pronunciation.help.{{ auth()->id() }}" open>
        <summary><strong>How this page works</strong></summary>
        <ol>
            <li>Rules guide the AI for every word in every song.</li>
            <li>Word dictionary: exact spelling for single words. Your version always wins.</li>
            <li>Letter sounds: letters the singer doesn't know are swapped before singing.</li>
        </ol>
        <p>Changes apply to new songs only. <a href="{{ route('admin.jobs.index') }}">Admin → Jobs</a> shows what each song used.</p>
    </details>

    <p class="sh-card path">Poem → Clean → <strong>Harakat + your rules</strong> → <strong>Dictionary</strong> → <strong>Letter sounds</strong> → Song shape → Prompt → Lyria 3.5</p>

    @if($errors->any() && ! session('pashto_error_card'))
        <ul class="sh-notice sh-notice--danger">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif

    <section id="where-it-runs" class="sh-card" aria-labelledby="where-it-runs-heading">
        <h2 id="where-it-runs-heading">Where it runs</h2>
        @include('pages.admin.partials.pashto-card-message', ['card' => 'where-it-runs'])
        <p class="sh-text-muted">Choose which Pashto songs use pronunciation preparation and how Lyria gets their letters.</p>
        <form method="POST" action="{{ route('admin.pashto-pronunciation.settings') }}">
            @csrf
            <fieldset>
                <legend>Song length</legend>
                <div class="choices">
                    @foreach([30 => '30 seconds', 60 => '60 seconds', 180 => '3 minutes'] as $seconds => $label)
                        <label class="choice">
                            <input type="hidden" name="lengths[{{ $seconds }}]" value="0">
                            <input type="checkbox" role="switch" name="lengths[{{ $seconds }}]" value="1"
                                @checked(old("lengths.$seconds", $settings['lengths'][$seconds]))>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset>
                <legend>Way of singing</legend>
                <div class="choices">
                    @foreach($presets as $value => $label)
                        <label class="choice">
                            <input type="radio" name="letters" value="{{ $value }}" @checked(old('letters', $settings['letters']) === $value)>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <button class="sh-btn sh-btn--primary">Save</button>
        </form>
    </section>

    @include('pages.admin.partials.pashto-letter-sounds')
    @include('pages.admin.partials.pashto-harakat-rules')

    <section id="dictionary" class="sh-card" aria-labelledby="dictionary-heading">
        <h2 id="dictionary-heading">Word dictionary</h2>
        @php
            $wordNotice = $editingEntry ? ['type' => 'success', 'message' => 'Editing '.$editingEntry->word.'. Save word to apply the correction.']
                : ($editingWord !== null ? ['type' => 'danger', 'message' => 'This word is no longer in the dictionary.'] : null);
        @endphp
        @include('pages.admin.partials.pashto-card-message', ['card' => 'dictionary', 'localNotice' => $wordNotice])
        <p class="sh-text-muted">Exact spelling for single words. Your version always wins over the AI.</p>
        @include('pages.admin.partials.pashto-word-form', ['entry' => $editingEntry])
        <form method="GET" class="actions" action="{{ route('admin.pashto-pronunciation.index') }}#dictionary">
            <label for="pashto-search">Search words</label>
            <input id="pashto-search" class="sh-input" style="width:auto" name="search" type="search"
                value="{{ $search }}" maxlength="80" lang="ps" dir="rtl">
            <input type="hidden" name="source" value="{{ $source }}">
            <button class="sh-btn sh-btn--ghost">Search</button>
            @if($search !== '')
                <a class="sh-btn sh-btn--ghost" href="{{ route('admin.pashto-pronunciation.index', ['source' => $source]) }}#dictionary">Clear search</a>
            @endif
        </form>
        <div class="actions">
            @foreach(['all' => 'All', 'learned' => 'Learned', 'admin' => 'Yours', 'waiting' => 'Waiting to learn'] as $filter => $label)
                <a class="sh-btn {{ $source === $filter ? 'sh-btn--primary' : 'sh-btn--ghost' }}"
                    @if($source === $filter) aria-current="true" @endif
                    href="{{ route('admin.pashto-pronunciation.index', ['source' => $filter, 'search' => $search]) }}#dictionary">
                    {{ $label }} ({{ $filter === 'waiting' ? $waitingCount : ($filter === 'all' ? $counts->sum() : ($counts[$filter] ?? 0)) }})
                </a>
            @endforeach
        </div>
        @if($source === 'waiting')
            @include('pages.admin.partials.pashto-waiting-words')
        @else
        <div class="table-scroll">
            <table class="admin-page__table">
                <thead><tr><th>Word</th><th>With harakat</th><th>Source</th><th>Used in songs</th><th>Action</th></tr></thead>
                <tbody>
                    @forelse($words as $entry)
                        <tr @class(['saved-word' => $highlightedWord === $entry->word])>
                            <td><bdi lang="ps" dir="rtl">{{ $entry->word }}</bdi></td>
                            <td><bdi lang="ps" dir="rtl">{{ $entry->marked }}</bdi></td>
                            <td><span class="sh-badge {{ $entry->source === 'admin' ? 'yours' : 'sh-badge--status-ready' }}">{{ $entry->source === 'admin' ? 'Yours' : 'Learned' }}</span></td>
                            <td>{{ $entry->used_in_songs }}</td>
                            <td><a class="sh-btn sh-btn--ghost" href="{{ route('admin.pashto-pronunciation.index', array_replace(request()->only('search', 'source', 'page'), ['correct' => $entry->word])) }}#dictionary">Correct</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No dictionary words found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @endif
        {{ $words->fragment('dictionary')->links() }}
        <p class="sh-text-muted">A word is learned when its most common marking is seen in at least 3 different poems and has more observations than any alternative.</p>
    </section>

    <section id="check" class="sh-card" aria-labelledby="check-heading">
        <h2 id="check-heading">Check before songs</h2>
        @include('pages.admin.partials.pashto-card-message', ['card' => 'check', 'localNotice' => $checkNotice ?? null])
        <p class="sh-text-muted">Check up to 40 lines using your saved controls. Up to 10 checks per hour.</p>
        <form method="POST" action="{{ route('admin.pashto-pronunciation.preview') }}#check">
            @csrf
            <label for="pashto-check-text">Pashto text</label>
            <textarea id="pashto-check-text" class="sh-input" name="text" rows="4" maxlength="4000" lang="ps" dir="rtl" required>{{ session('pashto_error_card') === 'check' ? old('text') : ($checkText ?? $preview['original'] ?? '') }}</textarea>
            <div class="actions">
                <label for="pashto-check-length">Song length</label>
                <select id="pashto-check-length" class="sh-input" style="width:auto" name="seconds">
                    @foreach($lengths as $seconds => $label)
                        <option value="{{ $seconds }}" @selected((int) (session('pashto_error_card') === 'check' ? old('seconds', 60) : ($previewSeconds ?? 60)) === $seconds)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="sh-btn sh-btn--primary">Check</button>
            </div>
        </form>
        @isset($preview)
            <p class="sh-text-muted">Harakat completeness {{ $preview['marking']['completeness'] === null ? '—' : $preview['marking']['completeness'].'%' }}</p>
            <dl class="check-results">
                @foreach(['original' => 'Your text', 'after_harakat' => 'After harakat', 'after_dictionary' => 'After dictionary', 'lyrics' => 'Sent to Lyria'] as $key => $label)
                    <div @class(['outgoing' => $key === 'lyrics'])>
                        <dt>{{ $label }}</dt>
                        <dd><pre lang="ps" dir="rtl">{{ $preview[$key] }}</pre></dd>
                    </div>
                @endforeach
            </dl>
            @include('pages.admin.partials.pashto-dictionary-words', ['entries' => $preview['dictionary_words']])
            <details>
                <summary>Full text for Lyria</summary>
                <pre dir="auto">{{ $preview['prompt'] }}</pre>
            </details>
        @endisset
    </section>

    <section id="recent-pashto-songs" class="sh-card" aria-labelledby="recent-pashto-songs-heading">
        <h2 id="recent-pashto-songs-heading">Recent Pashto songs</h2>
        <p class="sh-text-muted">See which jobs used the pipeline and how much of their text was marked.</p>
        <div class="table-scroll">
            <table class="admin-page__table">
                <thead><tr><th>When</th><th>Song</th><th>Length</th><th>Harakat %</th><th>Letters swapped</th><th>Dictionary words</th><th>Job</th></tr></thead>
                <tbody>
                    @forelse($recent as $job)
                        @php
                            $singing = $job->request_metadata['pashto_singing'] ?? [];
                            $coverage = $singing['marking']['completeness'] ?? null;
                            $duration = $job->request_metadata['requested_duration'] ?? null;
                        @endphp
                        <tr>
                            <td>{{ $job->created_at?->format('Y-m-d H:i') }} UTC</td>
                            <td><bdi lang="ps" dir="rtl">{{ $job->clip?->title ?? '—' }}</bdi></td>
                            <td>{{ $lengths[$duration] ?? '—' }}</td>
                            <td>@if($coverage !== null)
                                <span class="sh-badge {{ $coverage >= 80 ? 'sh-badge--status-ready' : 'sh-badge--status-failed' }}">{{ $coverage }}%</span>
                            @else—@endif</td>
                            <td>{{ $singing['letters_swapped'] ?? '—' }}</td>
                            <td>{{ isset($singing['dictionary_words']) ? count($singing['dictionary_words']) : '—' }}</td>
                            <td><a class="sh-btn sh-btn--ghost" href="{{ route('admin.jobs.index', ['search' => $job->id]) }}#job-{{ $job->id }}">Open job</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7">No recent Pashto songs.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <section class="sh-card recent-changes" aria-labelledby="pashto-recent-changes-heading">
        <h2 id="pashto-recent-changes-heading">Recent changes</h2>
        <ul>
            @forelse($recentChanges as $change)
                <li><bdi>{{ $change->after['admin_name'] }}</bdi> <bdi>{{ $change->after['summary'] }}</bdi> ·
                    <time datetime="{{ $change->created_at->toIso8601String() }}">{{ $change->created_at->format('j M H:i') }}</time>
                </li>
            @empty
                <li>No changes recorded yet.</li>
            @endforelse
        </ul>
        <a class="sh-btn sh-btn--ghost" href="{{ route('admin.audit-log.index') }}">Open full Audit Log</a>
    </section>
</div>
<script>
    (() => {
        const page = document.querySelector('.pashto-controls');
        const help = page.querySelector('#pashto-pronunciation-help');
        try {
            if (localStorage.getItem(help.dataset.storageKey) === 'closed') help.open = false;
            help.addEventListener('toggle', () => {
                if (!help.open) {
                    try { localStorage.setItem(help.dataset.storageKey, 'closed'); } catch { /* Browser storage is optional. */ }
                }
            });
        } catch {
            // The help can still be toggled when browser storage is unavailable.
        }
        const show = (card, message, type = 'success') => {
            const area = document.getElementById('pashto-message-' + card);
            if (!area) return;
            const notice = document.createElement('p');
            notice.className = 'sh-notice sh-notice--' + type;
            notice.textContent = message;
            area.replaceChildren(notice);
        };
        page.addEventListener('pashto-message', event => {
            show(event.detail.card, event.detail.message, event.detail.type);
        });
        page.addEventListener('invalid', event => {
            const card = event.target.closest('section')?.id;
            if (card) show(card, event.target.validationMessage, 'danger');
        }, true);
        page.addEventListener('change', event => {
            const toggle = event.target.closest('[data-rule-switch]');
            if (!toggle) return;
            toggle.nextElementSibling.textContent = toggle.checked ? 'On' : 'Off';
            toggle.form.requestSubmit();
        });
        const addRule = page.querySelector('#pashto-new-rule');
        page.querySelector('#pashto-cancel-new-rule').addEventListener('click', () => {
            addRule.querySelectorAll('textarea, input[name="example"]').forEach(field => { field.value = ''; });
            addRule.open = false;
            addRule.querySelector('summary').focus();
        });
        page.addEventListener('click', event => {
            const edit = event.target.closest('[data-edit-pashto-rule]');
            if (edit && !edit.parentElement.open) {
                show('harakat-rules', 'Editing rule ' + edit.dataset.editPashtoRule + '. Save rule to apply changes.');
            }
        });
        page.addEventListener('submit', event => {
            const form = event.target;
            if (!form.matches('[data-confirm-word]')) return;
            if (!window.confirm(form.dataset.confirmWord)) {
                event.preventDefault();
                show('dictionary', 'Cancelled. No word was removed.', 'danger');
                return;
            }
            form.elements.confirmed.value = '1';
        });
    })();
</script>
@endsection
