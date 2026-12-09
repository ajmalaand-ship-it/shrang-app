@extends('layouts.admin')

@section('title', __('song_tests.title'))
@section('admin-content-class', 'song-test-content')

@push('head')
    <meta name="robots" content="noindex">
    <style>
        .song-test-content { min-width: 0; }
        .song-test-links { display: flex; flex-wrap: wrap; gap: .5rem 1rem; margin-block: 1rem; }
        .song-test-media { min-width: 0; }
        .song-test { border: 1px solid #ccc5; border-radius: .75rem; padding: 1rem; margin-block: 1rem; min-width: 0; }
        .song-test-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 1rem; }
        .song-test audio, .song-test input:not([type=checkbox]), .song-test textarea, .song-test select { width: 100%; }
        .song-test input:not([type=checkbox]), .song-test select { min-height: 44px; }
        .song-test textarea { min-height: 4rem; }
        .song-test label, .song-test select, .song-test textarea { display: block; margin-block: .35rem; }
        .song-test ol { padding-inline-start: 2rem; overflow-wrap: anywhere; }
        .song-test li { margin-block: .35rem; }
        .song-test-word { color: inherit; background: none; border: 0; font: inherit; cursor: pointer; text-decoration: underline dotted; padding: .2em .1em; }
        .song-test-word[aria-pressed=true] { background: #e6b63d; color: #16120a; }
        .song-test-lines { display: flex; flex-wrap: wrap; gap: .25rem .85rem; }
        .song-test-results { overflow: auto; }
        .song-test-results td, .song-test-results th { text-align: start; padding: .5rem; }
        @media (min-width: 1200px) {
            .song-test-media { display: grid; grid-template-columns: minmax(8rem, 1fr) minmax(0, 2fr); gap: .75rem; }
        }
        @media (max-width: 700px) {
            .song-test-content { padding: .75rem; }
            .song-test-grid { grid-template-columns: minmax(0, 1fr); }
            .song-test-lines label { min-height: 36px; }
        }
    </style>
@endpush

@section('content')
<section lang="en" dir="ltr">
    @if($errors->any())
        <ul role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    <h2>{{ __('song_tests.groups') }}</h2>
    <ul>
        @foreach($groups as $id => $item)
            <li><a href="{{ route('admin.song-tests.group', $id) }}" @if($id === $group) aria-current="page" @endif>{{ $item['title'] }}</a></li>
        @endforeach
    </ul>

    @if(!$selected)
        <form class="song-test" method="POST" action="{{ route('admin.song-tests.create') }}">
            @csrf
            <h2>{{ __('song_tests.add') }}</h2>
            <label>{{ __('song_tests.name') }} <input class="sh-input" name="title" maxlength="120" required></label>
            <div id="song-test-entries">
                <fieldset class="song-test-grid">
                    <label>{{ __('song_tests.clip') }} <input class="sh-input" name="songs[0][clip]" required></label>
                    <label>{{ __('song_tests.way') }} <select class="sh-input" name="songs[0][way]"><option>B</option><option>C</option></select></label>
                    <label>{{ __('song_tests.measured_start') }} <input class="sh-input" type="number" name="songs[0][start]" min="0" step="any" required></label>
                    <label>{{ __('song_tests.measured_end') }} <input class="sh-input" type="number" name="songs[0][end]" min="0" step="any" required></label>
                </fieldset>
            </div>
            <button class="sh-btn" type="button" id="song-test-add">{{ __('song_tests.add_song') }}</button>
            <button class="sh-btn" type="submit">{{ __('song_tests.create') }}</button>
        </form>
    @else
        <h2>{{ $selected['title'] }}</h2>
        <p>{{ __('song_tests.progress', ['answered' => count($answers), 'total' => count($songs)]) }}</p>
        <nav class="song-test-links" aria-label="{{ __('song_tests.jump') }}">
            @foreach($songs as $number => $song)
                <a href="#song-{{ $number }}">{{ __('song_tests.test', ['number' => $number]) }}</a>
            @endforeach
        </nav>
        @foreach($songs as $number => $song)
            @php
                $clip = $clips->get($song['clip']);
                $answer = $answers[$number] ?? [];
                $profile = config('interface.locales.'.(in_array($clip?->language, ['fa_af', 'fa_ir'], true) ? 'fa' : ($clip?->language ?? 'en')), []);
            @endphp
            <article class="song-test" id="song-{{ $number }}">
                <h3>{{ __('song_tests.test', ['number' => $number]) }} @if($answer) · {{ __('song_tests.saved') }} @endif</h3>
                @if(!$clip)
                    <p>{{ __('song_tests.unavailable') }}</p>
                    @continue
                @endif
                <form class="song-test-grid" method="POST" action="{{ route('admin.song-tests.save', [$group, $number]) }}">
                    @csrf
                    <div class="song-test-media">
                        <audio controls preload="none" aria-label="{{ __('song_tests.play', ['number' => $number]) }}" src="{{ route('admin.song-tests.audio', [$group, $number]) }}"></audio>
                        <ol dir="{{ $profile['direction'] ?? $clip->script_direction ?? 'auto' }}" lang="{{ $clip->language }}" style="font-family: {{ $profile['font'] ?? 'inherit' }}">
                            @foreach(\App\Http\Controllers\Admin\SongTestController::lines($clip) as $line)
                                <li>
                                    @foreach(preg_split('/(\p{L}[\p{L}\p{M}\x{200C}\x{200D}]*)/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE) as $index => $part)
                                        @if($index % 2)<button type="button" class="song-test-word" aria-pressed="false">{{ $part }}</button>@else{{ $part }}@endif
                                    @endforeach
                                </li>
                            @endforeach
                        </ol>
                    </div>
                    <div>
                        @foreach(['start' => ['singing', ['good', 'late', 'too_late']], 'end' => ['ending', ['good', 'tail']], 'overall' => ['overall', range(1, 5)]] as $field => [$label, $options])
                            <label>{{ __('song_tests.'.$label) }}
                                <select class="sh-input" name="{{ $field }}" required>
                                    <option value="">{{ __('song_tests.choose') }}</option>
                                    @foreach($options as $option)
                                        <option value="{{ $option }}" @selected(($answer[$field] ?? null) == $option)>{{ is_int($option) ? $option : __('song_tests.'.$option) }}</option>
                                    @endforeach
                                </select>
                            </label>
                            @if($field === 'start')
                                <fieldset>
                                    <legend>{{ __('song_tests.skipped') }}</legend>
                                    <div class="song-test-lines">
                                        <label><input type="checkbox" name="none" value="1" @checked($answer && empty($answer['skipped']))> {{ __('song_tests.none') }}</label>
                                        @foreach(\App\Http\Controllers\Admin\SongTestController::lines($clip) as $line)
                                            <label><input type="checkbox" name="skipped[]" value="{{ $loop->iteration }}" @checked(in_array($loop->iteration, $answer['skipped'] ?? []))> {{ $loop->iteration }}</label>
                                        @endforeach
                                    </div>
                                </fieldset>
                                <label>{{ __('song_tests.words') }} <small>{{ __('song_tests.words_help') }}</small>
                                    <textarea class="sh-input" name="words" dir="auto" maxlength="2000">{{ $answer['words'] ?? '' }}</textarea>
                                </label>
                            @endif
                        @endforeach
                        <label>{{ __('song_tests.note') }} <textarea class="sh-input" name="note" dir="auto" maxlength="4000">{{ $answer['note'] ?? '' }}</textarea></label>
                        <button class="sh-btn" type="submit">{{ __('song_tests.save') }}</button>
                    </div>
                </form>
            </article>
        @endforeach
        <form method="POST" action="{{ route('admin.song-tests.send', $group) }}">
            @csrf
            <button class="sh-btn" type="submit">{{ __('song_tests.send') }}</button>
        </form>
        @if($results)
            <h2>{{ __('song_tests.results') }}</h2>
            <div class="song-test-results" tabindex="0">
                <table>
                    <thead><tr>
                        @foreach(['way', 'title', 'singing', 'skipped', 'words', 'ending', 'overall', 'note', 'measured_start', 'measured_end'] as $column)
                            <th scope="col">{{ __('song_tests.'.$column) }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach($results as $number => $song)
                            @php($answer = $answers[$number])
                            <tr>
                                <td>{{ $song['way'] }}</td><th scope="row">{{ __('song_tests.test', ['number' => $number]) }}</th>
                                <td>{{ __('song_tests.'.$answer['start']) }}</td>
                                <td>{{ implode(', ', $answer['skipped']) ?: __('song_tests.none') }}</td>
                                <td dir="auto">{{ $answer['words'] ?? '' }}</td><td>{{ __('song_tests.'.$answer['end']) }}</td>
                                <td>{{ $answer['overall'] }}</td><td dir="auto">{{ $answer['note'] ?? '' }}</td>
                                <td>{{ $song['start'] }}</td><td>{{ $song['end'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</section>
<script>
    document.getElementById('song-test-add')?.addEventListener('click', (event) => {
        const entries = document.getElementById('song-test-entries');
        const index = entries.children.length;
        if (index >= 24) return;
        const row = entries.firstElementChild.cloneNode(true);
        for (const input of row.querySelectorAll('input, select')) {
            input.name = input.name.replace('[0]', `[${index}]`);
            input.value = input.tagName === 'SELECT' ? 'B' : '';
        }
        entries.append(row);
        row.querySelector('input').focus();
        event.currentTarget.disabled = index === 23;
    });
    for (const form of document.querySelectorAll('article.song-test form')) {
        const text = form.elements.words;
        const buttons = Array.from(form.querySelectorAll('.song-test-word'));
        const words = () => text.value.match(/[\p{L}][\p{L}\p{M}\u200c\u200d]*/gu) ?? [];
        const reflect = () => {
            const selected = new Set(words());
            for (const button of buttons) button.setAttribute('aria-pressed', selected.has(button.textContent));
        };
        for (const button of buttons) {
            button.addEventListener('click', () => {
                const word = button.textContent;
                const selected = words();
                text.value = selected.includes(word) ? selected.filter((value) => value !== word).join(', ') : [...selected, word].join(', ');
                reflect();
            });
        }
        text.addEventListener('input', reflect);
        reflect();
        for (const check of form.querySelectorAll('input[type=checkbox]')) {
            check.addEventListener('change', () => {
                if (check.checked && check.name === 'none') {
                    for (const line of form.querySelectorAll('[name="skipped[]"]')) line.checked = false;
                } else if (check.checked) {
                    form.elements.none.checked = false;
                }
            });
        }
    }
</script>
@endsection
