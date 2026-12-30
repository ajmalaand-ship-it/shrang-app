@extends('layouts.admin')
@section('title', $dari ? __('admin_pronunciation.title') : 'Pashto pronunciation')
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
    #letter-sounds [data-result] ol { padding-inline-start: 1.65rem; }
    #letter-sounds :is(.letter-card,.letter-fields,label,.actions,details,select,input) {min-width:0;max-width:100%;box-sizing:border-box}
    #letter-sounds .letter-card {padding:1rem;margin:.75rem 0;border:1px solid var(--sh-border,#55493e);border-radius:1rem}
    #letter-sounds .letter-card h4 {margin:0;font-size:1.1rem;line-height:1.55;overflow-wrap:anywhere;direction:ltr}
    #letter-sounds .letter-example {display:flex;align-items:center;justify-content:center;gap:1rem;font-size:1.65rem;line-height:2.1;padding-block:.4rem;overflow-wrap:anywhere}
    #letter-sounds .letter-example span {color:var(--sh-orange);transform:scaleX(-1)}
    #letter-sounds .letter-switches,#letter-sounds .letter-fields {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.5rem}
    #letter-sounds .letter-switches label {position:relative;display:flex;margin:0;cursor:pointer}
    #letter-sounds .letter-switches input {position:absolute;opacity:0;width:100%;height:100%;inset:0;margin:0;cursor:pointer}
    #letter-sounds .letter-switches span {display:flex;flex-direction:column;justify-content:center;text-align:center;flex:1;border:1px solid #80756a;border-radius:.75rem;padding:.5rem;font-size:.9rem;line-height:1.45;min-height:3.25rem}
    #letter-sounds .letter-switches input:checked+span {color:#ffac63;background:#342416;border-color:#ff9135}
    #letter-sounds .letter-switches strong {display:block}
    #letter-sounds .letter-switches input:focus-visible+span {outline:2px solid white}
    #letter-sounds [data-feedback] {min-height:1.5rem;text-align:center}
    #letter-sounds [data-feedback] p {margin:0;padding:0;background:none;border:0}
    #letter-sounds summary {cursor:pointer;padding-block:.65rem}
    #letter-sounds [data-result]>div {white-space:pre-wrap;overflow-wrap:anywhere;font-size:1.45rem;line-height:2;margin-bottom:.75rem}
    #letter-sounds mark {background:none;color:#ff9b40}
    @media(max-width:600px) {
        #letter-sounds .letter-fields {grid-template-columns:1fr}
        #letter-sounds .letter-card {padding:.7rem}
        #letter-sounds .sh-btn {white-space:normal;height:auto;min-height:44px}
    }
    #letter-sounds [data-cleanup] { flex-shrink: 0; }
    #letter-sounds form:has([data-cleanup]) { margin-block: .5rem; }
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
    .pashto-controls [data-feedback] { margin-block: .35rem; }
    .pashto-controls .actions > a[aria-current=true] { border-color: var(--sh-orange); }
    .pashto-controls .dictionary-alphabet .sh-btn { min-width: 44px; }
    .pashto-controls .yours { color: var(--sh-orange-light); }
    #dictionary [hidden] { display: none !important; }
    #dictionary .word-tools { display: flex; gap: .45rem; flex-wrap: wrap; align-items: center; margin-block: .65rem; }
    #dictionary .word-tools label { margin-inline-end: auto; }
    #dictionary [data-word-row]:has([data-pick]:checked) { background: rgba(232,115,42,.11); }
    @media(min-width: 761px) {
        #dictionary tr:has([data-row-edit]:not([hidden])) [data-row-field] ~ td { display: none; }
    }
    #dictionary [data-row-edit] { display: flex; gap: .5rem; flex-wrap: wrap; }
    #dictionary [data-row-edit] label { flex: 1 1 9rem; min-width: 8rem; }
    #dictionary [data-row-edit] input { width: 100%; font-size: 18px; }
    #dictionary [data-word-row] .actions { margin: 0; gap: .4rem; }
    #dictionary [data-word-row] .sh-btn { padding-inline: .7rem; }
    #dictionary [data-pick], #dictionary [data-pick-all] { width: 1.15rem; height: 1.15rem; vertical-align: middle; cursor: pointer; }
    .word-notes { position: fixed; bottom: 1.2rem; inset-inline-end: 1rem; z-index: 1200; display: grid; gap: .4rem; max-width: min(24rem, 90vw); pointer-events: none; }
    .word-notes button { pointer-events: auto; }
    .word-notes > div { padding: .45rem .85rem; background: var(--sh-dark-3); border: 1px solid var(--sh-orange); border-radius: var(--sh-radius); box-shadow: 0 3px 18px #0006; }
    @media(max-width: 760px) {
        .word-notes { bottom: auto; top: 3.75rem; }
        #dictionary .word-list, #dictionary .word-list tbody { display: block; min-width: 0; }
        #dictionary .word-list thead { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); display: block; }
        #dictionary .word-list [data-word-row] { display: grid; grid-template-columns: 2.6rem minmax(0,1fr) auto; border-bottom: 1px solid var(--sh-border); padding-block: .5rem; }
        #dictionary .word-list [data-word-row] td { border: 0; padding: .35rem; white-space: normal; overflow-wrap: anywhere; }
        #dictionary .word-list [data-row-field], #dictionary .word-list [data-word-row] td:last-child { grid-column: 1 / -1; }
        #dictionary [data-used]::before { content: attr(data-used) " "; }
        #dictionary [data-word-row] td:has(.sh-badge) { grid-column: 1 / 3; }
    }
.reading-options{display:grid;gap:.75rem;min-width:0;grid-template-columns:minmax(0,1fr)}
.reading-options :is(form,label){display:grid;gap:.6rem;min-width:0;margin-block:.6rem}
.reading-options summary{cursor:pointer;padding:.75rem 0}
.reading-options bdi,.reading-options p[dir=rtl]{font-size:1.25rem;line-height:1.8}
.reading-options .actions{display:flex;flex-wrap:wrap;gap:.5rem}
.reading-options .actions button{flex:1 1 110px;white-space:normal}
.reading-options .sh-input{width:100%;box-sizing:border-box}
</style>

@php
    $links = [
        'where-it-runs' => '#where-it-runs',
        'dictionary' => '#dictionary',
        'waiting' => route($pronunciationRoute.'index', ['source' => 'waiting']).'#dictionary',
        'harakat-rules' => '#harakat-rules',
        'letter-sounds' => '#letter-sounds',
        'check' => '#check',
        'recent-pashto-songs' => '#recent-pashto-songs',
        'marking' => '#marking',
        'changes' => '#changes',
    ];
@endphp
<style>
.pron-language{display:flex;align-items:center;gap:12px;margin-bottom:16px}
.pron-language select{max-width:260px;min-height:44px}
.pashto-controls [data-pashto-panel][hidden]{display:none}
.pashto-controls :is(fieldset,.choices > label,.actions > *,input,select,textarea){min-width:0;max-width:100%}
.pashto-controls :is(section,summary,p){overflow-wrap:anywhere}
@media(max-width:600px){.pashto-controls .sh-card{padding:12px}.pashto-controls{gap:12px}}
</style>
<label class="pron-language" data-design-nav>{{ __('admin_sections.language') }}
    <select data-design-nav class="sh-input" onchange="location.assign(this.value)">
        @foreach(['pashto' => !$dari, 'dari' => $dari] as $language => $chosen)
            <option data-design-nav value="{{ route('admin.'.$language.'-pronunciation.index') }}" @selected($chosen)>{{ __('admin_nav.'.$language) }}</option>
        @endforeach
    </select>
</label>
<div data-pronunciation-url="{{ route($pronunciationRoute.'index') }}">
<x-admin.side-menu :links="$links" section="where-it-runs" :local="true">
<div class="admin-page pashto-controls">
    <details class="sh-card pronunciation-help" id="pashto-pronunciation-help"
             data-storage-key="shrang.{{ $dari ? 'dari' : 'pashto' }}-pronunciation.help.{{ auth()->id() }}" open>
        <summary><strong>How this page works</strong></summary>
        <ol>
            <li>Rules guide the AI for every word in every song.</li>
            @if($dari)<li>Word dictionary: exact spelling for single words. Your version always wins.</li>
            @else<li>{{ __('admin_pronunciation.reading_order') }}</li>@endif
            @unless($dari)<li>Letter sounds: letters the singer doesn't know are swapped before singing.</li>@endunless
        </ol>
        <p>Changes apply to new songs only. <a href="{{ route('admin.jobs.index') }}">Admin → Jobs</a> shows what each song used.</p>
    </details>

    @unless($dari)<p data-pashto-panel="where-it-runs" class="sh-card path">Poem → Clean → <strong>Harakat + your rules</strong> → <strong>Dictionary</strong> → <strong>Letter sounds</strong> → Sing it as → Song shape → Prompt → Selected singer</p>@endunless

    @if($errors->any() && ! session('pashto_error_card'))
        <ul class="sh-notice sh-notice--danger">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif

    <section data-pashto-panel="where-it-runs" id="where-it-runs" class="sh-card">
@unless($dari)<a class="sh-btn sh-btn--primary" href="{{ route($pronunciationRoute.'index',['source'=>'meanings']) }}#dictionary">{{ __('admin_pronunciation.two') }} · {{ count($wordPolicy['pending'] ?? []) }}</a>@endunless
<a class="sh-btn sh-btn--ghost" href="{{ route('admin.song-controls', ['language'=>$dari?'fa_af':'ps']) }}">{{ __('songs.moved') }}</a>
        @if($dari)
            <form method="post" action="{{ route($pronunciationRoute.'settings') }}" class="actions">
                @csrf
                <label>{{ __('admin_pronunciation.kabuli_small_words') }}
                    <select name="kabuli_small_words" class="sh-input">
                        @foreach(['nobody','admin','everyone'] as $audience)
                            <option value="{{ $audience }}" @selected($controls['kabuli_small_words'] === $audience)>{{ __('admin_pronunciation.small_words_'.$audience) }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="sh-btn sh-btn--primary">{{ __('admin_pronunciation.row_save') }}</button>
            </form>
            <form method="post" action="{{ route($pronunciationRoute.'settings') }}" class="actions">
                @csrf
                <label>{{ __('admin_pronunciation.kabuli_vowels') }}
                    <select name="kabuli_vowels" class="sh-input" dir="ltr">
                        @foreach(['plain'=>'ی · و', 'distinct'=>'ې · ۆ', 'yeh'=>'ے · و'] as $mode=>$letters)
                            <option value="{{ $mode }}" @selected($controls['kabuli_vowels'] === $mode)>{{ $letters }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="sh-btn sh-btn--primary">{{ __('admin_pronunciation.row_save') }}</button>
            </form>
        @endif
        @unless($dari)<p>Skipped {{ $skippedPoems }} poems that did not look like Pashto.</p>@endunless
    </section>

    @include('pages.admin.partials.pashto-letter-sounds')
    @include('pages.admin.partials.pashto-harakat-rules')

    <section data-pashto-panel="dictionary" id="dictionary" data-edit-entry="{{ __('admin_pronunciation.edit_entry') }}" class="sh-card" aria-labelledby="dictionary-heading">
        <h2 id="dictionary-heading">Word dictionary</h2>
        @unless($dari) @include('pages.admin.partials.pashto-readings') @endunless
        @if($dari && in_array($source, ['waiting', 'learned'], true))
            <small><a href="https://en.wiktionary.org/wiki/Wiktionary:Copyrights" rel="noreferrer">Wiktionary</a>
                · <a href="https://kaikki.org/dictionary/Persian/" rel="noreferrer">Kaikki / Wiktextract</a>
                · IPA → Latin · <a href="https://creativecommons.org/licenses/by-sa/4.0/" rel="noreferrer">CC BY-SA 4.0</a></small>
        @endif
        @if($dari && $source === 'admin' && $search === '' && $letter === '' && $words->onFirstPage())
            @include('pages.admin.partials.dari-owner-review')
        @endif
        @php
            $wordNotice = $editingEntry ? ['type' => 'success', 'message' => 'Editing '.$editingEntry->word.'. Save word to apply the correction.']
                : ($editingWord !== null ? ['type' => 'danger', 'message' => 'This word is no longer in the dictionary.'] : null);
        @endphp
        @include('pages.admin.partials.pashto-card-message', ['card' => 'dictionary', 'localNotice' => $wordNotice])
        @if($errors->has('existing_word'))
            <a data-correct-word class="sh-btn sh-btn--ghost" href="{{ route($pronunciationRoute.'index', ['correct' => $errors->first('existing_word')]) }}#word-editor">{{ __('admin_pronunciation.edit_entry') }}</a>
        @endif
        @if($source === 'meanings')
            <div id="word-editor">
                <h3>{{ __('admin_pronunciation.two') }}</h3>
                @include('pages.admin.partials.meaning-editor', ['item' => null, 'choices' => []])
            </div>
        @else
        <p class="sh-text-muted">{{ __('admin_pronunciation.guided_help') }}</p>
        @include('pages.admin.partials.pashto-word-form', ['entry' => $editingEntry])
        @endif
        <form method="GET" class="actions" data-dictionary-filter action="{{ route($pronunciationRoute.'index') }}#dictionary">
            <label for="pashto-search">Search words</label>
            <input id="pashto-search" class="sh-input" style="width:auto" name="search" type="search"
                value="{{ $search }}" maxlength="80" lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">
            <input type="hidden" name="source" value="{{ $source }}">
            <input type="hidden" name="letter" value="{{ $letter }}">
            <button class="sh-btn sh-btn--ghost">Search</button>
            @if($search !== '')
                <a class="sh-btn sh-btn--ghost" href="{{ route($pronunciationRoute.'index', ['source' => $source, 'letter' => $letter]) }}#dictionary">Clear search</a>
            @endif
        </form>
        <div class="actions" data-word-filters>
            @foreach(['admin' => __('admin_pronunciation.guided'), 'learned' => 'Learned', 'waiting' => 'Waiting to learn', 'blocked' => __('admin_pronunciation.not_guided'), 'meanings' => __('admin_pronunciation.two'), 'review' => __('admin_pronunciation.duplicates')] as $filter => $label)
                <a class="sh-btn {{ $source === $filter ? 'sh-btn--primary' : 'sh-btn--ghost' }}"
                    @if($source === $filter) aria-current="true" @endif
                    href="{{ route($pronunciationRoute.'index', ['source' => $filter, 'search' => $search, 'letter' => $letter]) }}#dictionary">
                    {{ $label }} ({{ match ($filter) { 'waiting' => $waitingCount, 'learned' => ($counts['learned'] ?? 0) + ($counts['suggest'] ?? 0), 'blocked' => $blockedCount, 'meanings'=>($counts['meanings'] ?? 0)+count($wordPolicy['choices'] ?? []), default => $counts[$filter] ?? 0 } }})
                </a>
            @endforeach
        </div>
        <nav class="actions dictionary-alphabet" aria-label="Filter by first Pashto letter">
            @foreach(['', ...$alphabet] as $character)
                <a class="sh-btn sh-btn--sm {{ $letter === $character ? 'sh-btn--primary' : 'sh-btn--ghost' }}"
                    @if($letter === $character) aria-current="true" @endif
                    href="{{ route($pronunciationRoute.'index', ['source' => $source, 'search' => $search, 'letter' => $character]) }}#dictionary">
                    @if($character === '') All letters @else <bdi lang="{{ $dari ? 'fa-AF' : 'ps' }}">{{ $character }}</bdi> @endif
                </a>
            @endforeach
        </nav>
        @if($source === 'review')
            @include('pages.admin.partials.dictionary-duplicates')
        @elseif($source === 'meanings')
            @foreach($words as $entry)
                @php $choices = json_decode($entry->review_readings ?? '[]', true); @endphp
                <details class="sh-card">
                    <summary>
                        <bdi>{{ $entry->word }}</bdi> ·
                        @foreach($choices as $reading)
                            <bdi>{{ $reading['marked'] }}</bdi> ({{ $reading['hint'] }})
                        @endforeach
                    </summary>
                    @include('pages.admin.partials.meaning-editor', ['item' => $entry])
                    <form method="POST" action="{{ route($pronunciationRoute.'words.undo-guidance') }}">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="word" value="{{ $entry->word }}">
                        <button class="sh-btn sh-btn--ghost">{{ __('admin_pronunciation.remove') }}</button>
                    </form>
                </details>
            @endforeach
        @else
        @if($source !== 'blocked')
            <form method="POST" action="{{ route($pronunciationRoute.'words.actions') }}" class="word-tools"
                  id="reading-choices" data-word-tools data-busy="{{ __('admin_pronunciation.saving_words') }}" data-source="{{ $source }}" data-undo="{{ route($pronunciationRoute.'words.undo') }}"
                  data-removed="{{ __('admin_pronunciation.removed') }}" data-undo-label="{{ __('admin_pronunciation.undo') }}"
                  data-choose="{{ __('admin_pronunciation.choose_vote') }}" data-admin="{{ __('admin_pronunciation.row_admin') }}">
                @csrf
                <label><input type="checkbox" data-pick-all> {{ __('admin_pronunciation.select_page') }}</label>
                @foreach(['approve' => 'approve', 'remove' => 'remove', 'block' => 'not_guided'] as $action => $label)
                    <button type="button" class="sh-btn {{ $action === 'approve' ? 'sh-btn--primary' : 'sh-btn--ghost' }}" data-bulk="{{ $action }}" disabled>{{ __('admin_pronunciation.'.$label) }}</button>
                @endforeach
                @if($source === 'learned')
                    <button type="button" class="sh-btn sh-btn--ghost" data-bulk="edit">Correct selected</button>
                    <button type="button" class="sh-btn sh-btn--primary" data-bulk="correct" hidden>Save selected</button>
                @endif
            </form>
            <p class="sh-text-muted">{{ __('admin_pronunciation.removed_help') }}</p>
        @endif
        @if($source === 'waiting')
            @if($kabuliCandidates && $kabuliCandidates->total())
                @foreach($kabuliCandidates as $candidate)
                    <div class="actions">
                        <bdi dir="rtl">{{ $candidate->typed_word ?? $candidate->word }}</bdi>
                        <a dir="ltr" rel="noreferrer" href="https://en.wiktionary.org/wiki/{{ rawurlencode($candidate->typed_word ?? $candidate->word) }}#Persian">{{ json_decode($candidate->review_readings, true)['kabuli']['latin'] }}</a>
                        <bdi dir="rtl">{{ $candidate->marked }}</bdi>
                        <a class="link" href="{{ route($pronunciationRoute.'index', ['correct'=>$candidate->word]) }}#dictionary">{{ __('admin_pronunciation.edit_entry') }}</a>
                    </div>
                @endforeach
                {{ $kabuliCandidates->links() }}
            @endif
            @include('pages.admin.partials.pashto-waiting-words')
        @else
        <div class="table-scroll">
            <table class="admin-page__table {{ $source !== 'blocked' ? 'word-list' : '' }}">
                <thead><tr>@if($source !== 'blocked')<th></th>@endif<th>Word</th><th>With harakat</th><th>Source</th><th>Used in songs</th><th>Action</th></tr></thead>
                <tbody>
                    @forelse($words as $entry)
                        <tr data-word-row="{{ $entry->word }}" data-source="{{ $entry->source }}" data-revision="{{ $entry->revision }}" @class(['saved-word' => $highlightedWord === $entry->word])>
                            @if($source !== 'blocked') @include('pages.admin.partials.pashto-select-word') @endif
                            <td>
                                <bdi lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">{{ $entry->typed_word ?? $entry->word }}</bdi>
                                @if($dari && $entry->source === 'suggest' && !empty($entry->review_readings))
                                    <a dir="ltr" rel="noreferrer" href="https://en.wiktionary.org/wiki/{{ rawurlencode($entry->typed_word ?? $entry->word) }}#Persian">{{ json_decode($entry->review_readings, true)['kabuli']['latin'] ?? '' }}</a>
                                @endif
                                <span data-sung @if(!$entry->sing_as) hidden @endif> → {{ __('admin_pronunciation.row_as') }} <bdi dir="rtl">{{ $entry->sing_as }}</bdi></span>
                            </td>
                            <td data-row-field>
                                <bdi data-reading lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">{{ $entry->marked ?: '—' }}</bdi>
                                @if($source !== 'blocked') @include('pages.admin.partials.pashto-inline-fields', ['reading' => $entry->marked]) @endif
                            </td>
                            <td><span class="sh-badge {{ $entry->source === 'admin' ? 'yours' : 'sh-badge--status-ready' }}">{{ match ($entry->source) { 'admin' => 'Corrected by admin', 'blocked' => 'Not guided', \App\Services\Pashto\WordDictionary::SUGGESTED => $source === 'admin' ? __('admin_pronunciation.guided') : __('admin_pronunciation.suggested'), default => 'Learned' } }}</span></td>
                            <td data-used="Used in songs">{{ $entry->used_in_songs ?? '—' }}</td>
                            <td>
                                @if($source === 'blocked')
                                    <form method="POST" action="{{ route($pronunciationRoute.'words.undo-guidance') }}">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="word" value="{{ $entry->word }}">
                                        <button class="sh-btn sh-btn--ghost">Undo</button>
                                    </form>
                                @else
                                    <div class="actions" data-row-actions>
                                        <a class="sh-btn sh-btn--ghost" href="{{ route($pronunciationRoute.'index', array_replace(request()->only('search', 'source', 'letter', 'page'), ['correct' => $entry->word])) }}#word-editor" data-correct-word>Correct</a>
                                        @if($source === 'learned')
                                            <button type="button" class="sh-btn sh-btn--primary" data-row-op="approve">{{ __('admin_pronunciation.approve') }}</button>
                                        @endif
                                        @include('pages.admin.partials.pashto-remove-guidance')
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $source === 'blocked' ? 5 : 6 }}">No dictionary words found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @endif
        @endif
        <div data-word-pages>{{ $words->appends(request()->except('correct', 'page'))->fragment('dictionary')->links() }}</div>
        <p class="sh-text-muted">A word is learned when its most common marking is seen in at least 3 different poems and has more observations than any alternative.</p>
    </section>

    <section data-pashto-panel="check" id="check" class="sh-card" aria-labelledby="check-heading">
        <h2 id="check-heading">Check before songs</h2>
        @include('pages.admin.partials.pashto-card-message', ['card' => 'check', 'localNotice' => $checkNotice ?? null])
        <p class="sh-text-muted">Check up to 40 lines using your saved controls. Up to 10 checks per hour.</p>
        <form method="POST" action="{{ route($pronunciationRoute.'preview') }}#check">
            @csrf
            <label for="pashto-check-text">{{ $dari ? __('admin_pronunciation.text') : 'Pashto text' }}</label>
            <textarea id="pashto-check-text" class="sh-input" name="text" rows="4" maxlength="4000" lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl" required>{{ session('pashto_error_card') === 'check' ? old('text') : ($checkText ?? $preview['original'] ?? '') }}</textarea>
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
                        <dd><pre lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">{{ $preview[$key] }}</pre></dd>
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

    <section data-pashto-panel="recent-pashto-songs" id="recent-pashto-songs" class="sh-card" aria-labelledby="recent-pashto-songs-heading">
        <h2 id="recent-pashto-songs-heading">{{ $dari ? __('admin_pronunciation.recent') : 'Recent Pashto songs' }}</h2>
        <p class="sh-text-muted">See which jobs used the pipeline and how much of their text was marked.</p>
        <div class="table-scroll">
            <table class="admin-page__table">
                <thead><tr><th>When</th><th>Song</th><th>Length</th>@if($dari)<th>{{ __('admin_pronunciation.marking') }}</th><th>{{ __('admin_pronunciation.fallback') }}</th>@else<th>Harakat %</th><th>Letters swapped</th>@endif<th>Dictionary words</th><th>Job</th></tr></thead>
                <tbody>
                    @forelse($recent as $job)
                        @php
                            $singing = $job->request_metadata[$dari ? 'dari_pronunciation' : 'pashto_singing'] ?? [];
                            $coverage = $singing['marking']['completeness'] ?? null;
                            $duration = $job->request_metadata['requested_duration'] ?? null;
                        @endphp
                        <tr>
                            <td>{{ $job->created_at?->format('Y-m-d H:i') }} UTC</td>
                            <td><bdi lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">{{ $job->clip?->title ?? '—' }}</bdi></td>
                            <td>{{ $lengths[$duration] ?? '—' }}</td>
                            @if($dari)
                            <td>{{ isset($singing['status']) ? __('admin_pronunciation.'.$singing['status']) : '—' }}</td>
                            <td>{{ isset($singing['fallback']) ? __('admin_pronunciation.'.($singing['fallback'] ? 'yes' : 'no')) : '—' }}</td>
                            @else
                            <td>@if($coverage !== null)
                                <span class="sh-badge {{ $coverage >= 80 ? 'sh-badge--status-ready' : 'sh-badge--status-failed' }}">{{ $coverage }}%</span>
                            @else—@endif</td>
                            <td>{{ $singing['letters_swapped'] ?? '—' }}</td>
                            @endif
                            <td>{{ $dari ? ($singing['dictionary_hits'] ?? '—') : (isset($singing['dictionary_words']) ? count($singing['dictionary_words']) : '—') }}</td>
                            <td><a class="sh-btn sh-btn--ghost" href="{{ route('admin.jobs.index', ['search' => $job->id]) }}#job-{{ $job->id }}">Open job</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7">{{ $dari ? __('admin_pronunciation.empty') : 'No recent Pashto songs.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <section data-pashto-panel="marking" id="marking" class="sh-card" aria-labelledby="recent-marking-heading">
        <h2 id="recent-marking-heading">{{ __('admin_pronunciation.recent_marking') }}</h2>
        <div class="table-scroll">
            <table class="admin-page__table">
                <thead><tr>
                    <th>{{ __('admin_pronunciation.provider') }}</th>
                    <th>{{ __('admin_pronunciation.chunk') }}</th>
                    <th>{{ __('admin_pronunciation.provider_role') }}</th>
                    <th>{{ __('admin_pronunciation.seconds') }}</th>
                    <th>{{ __('admin_pronunciation.result') }}</th>
                </tr></thead>
                <tbody>
                    @forelse($recentMarkingCalls as $call)
                        <tr>
                            <td>{{ $markingProviders[$call['provider']] ?? ucfirst($call['provider']) }}</td>
                            <td>{{ $call['chunk'] }}</td>
                            <td>{{ __('admin_pronunciation.'.$call['role'].'_role') }}</td>
                            <td>{{ number_format($call['latency_ms'] / 1000, 2) }}</td>
                            <td>{{ __('admin_pronunciation.'.($call['code'] ?? ($call['repaired'] ? 'repaired' : 'valid'))) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">{{ __('admin_pronunciation.no_marking_calls') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <section data-pashto-panel="changes" id="changes" class="sh-card recent-changes" aria-labelledby="pashto-recent-changes-heading">
        <h2 id="pashto-recent-changes-heading">Recent changes</h2>
        <ul>
            @forelse($recentChanges as $change)
                <li><bdi>{{ $change->after['admin_name'] }}</bdi> <bdi>{{ $change->after['summary'] }}</bdi> ·
                    @if(str_ends_with($change->action, '.safety.toggled'))
                        <div>{{ array_values($change->before['value'])[0] ? 'On' : 'Off' }} → {{ array_values($change->after['value'])[0] ? 'On' : 'Off' }}</div>
                    @elseif(str_contains($change->action, '.letters.') && (isset($change->after['value'][0]['position']) || isset($change->before['value'][0]['position'])))
                        @foreach(\App\Services\Pashto\SingerRules::changes($change->before['value'] ?? [], $change->after['value'] ?? []) as $difference)
                            <div dir="ltr">{{ $difference }}</div>
                        @endforeach
                    @endif
                    <time datetime="{{ $change->created_at->toIso8601String() }}">{{ $change->created_at->format('j M H:i') }}</time>
                </li>
            @empty
                <li>No changes recorded yet.</li>
            @endforelse
        </ul>
        <a class="sh-btn sh-btn--ghost" href="{{ route('admin.audit-log.index') }}">Open full Audit Log</a>
    </section>
</div>
</x-admin.side-menu>
</div>
<x-admin.arabic-keyboard />
<script src="{{ asset('js/admin-pashto-pronunciation.js') }}?v={{ filemtime(public_path('js/admin-pashto-pronunciation.js')) }}" defer></script>
@endsection
