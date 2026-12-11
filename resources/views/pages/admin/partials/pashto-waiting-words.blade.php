@php
    $songTestStore = app(\App\Services\SongTestStore::class);
    $reported = $songTestStore->allows(auth()->user()) ? array_keys($songTestStore->read()['waiting'] ?? []) : [];
@endphp
@if($reported)
    <section class="pashto-card">
        <h3>{{ __('song_tests.reported') }}</h3>
        <ul dir="rtl" lang="{{ $dari ? 'fa-AF' : 'ps' }}">
            @foreach($reported as $word)
                <li><a href="{{ route($pronunciationRoute.'index', ['source' => 'all', 'search' => $word, 'correct' => $word]) }}#word-editor">{{ $word }}</a></li>
            @endforeach
        </ul>
    </section>
@endif
<div class="table-scroll">
    <table class="admin-page__table">
        <thead><tr><th>Word</th><th>Most common marking</th><th>Poems</th><th>Other marking</th><th>Actions</th></tr></thead>
        <tbody>
            @forelse($words as $entry)
                @php
                    $readings = $waitingReadings[$entry->word];
                    $first = $readings[0];
                    $other = $readings[1] ?? null;
                @endphp
                <tr data-word-row="{{ $entry->word }}">
                    <td><bdi lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">{{ $entry->word }}</bdi></td>
                    <td><bdi lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">{{ $first->marked }}</bdi></td>
                    <td>seen in {{ $first->song_count }} {{ $first->song_count === 1 ? 'poem' : 'poems' }}</td>
                    <td>@if($other)<bdi lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">{{ $other->marked }}</bdi> (seen in {{ $other->song_count }} {{ $other->song_count === 1 ? 'poem' : 'poems' }})@else—@endif</td>
                    <td>
                        <div class="actions">
                            <form method="POST" action="{{ route($pronunciationRoute.'words.approve') }}">
                                @csrf
                                <input type="hidden" name="word" value="{{ $entry->word }}">
                                <input type="hidden" name="marked" value="{{ $first->marked }}">
                                <button class="sh-btn sh-btn--primary">Approve</button>
                            </form>
                            <a class="sh-btn sh-btn--ghost" href="{{ route($pronunciationRoute.'index', array_replace(request()->only('search', 'source', 'letter', 'page'), ['correct' => $entry->word])) }}#word-editor" data-correct-word>Correct</a>
                            @include('pages.admin.partials.pashto-remove-guidance', ['entry' => $entry])
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">No words are waiting to learn.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
