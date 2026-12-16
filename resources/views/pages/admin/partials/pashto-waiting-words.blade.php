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
        <thead><tr><th>Word</th><th>{{ __('admin_pronunciation.votes') }}</th><th>Actions</th></tr></thead>
        <tbody>
            @forelse($words as $entry)
                @php
                    $readings = $waitingReadings[$entry->word];
                    $lead = $readings->first()->song_count;
                    $tied = $lead === ($readings->get(1)?->song_count);
                @endphp
                <tr data-word-row="{{ $entry->word }}">
                    <td><bdi lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">{{ $entry->word }}</bdi></td>
                    <td>
                        <div class="actions">
                        @foreach($readings as $reading)
                            <form method="POST" action="{{ route($pronunciationRoute.'words.approve') }}">
                                @csrf
                                <input type="hidden" name="word" value="{{ $entry->word }}">
                                <input type="hidden" name="marked" value="{{ $reading->marked }}">
                                <bdi lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">{{ $reading->marked }}</bdi>
                                — {{ trans_choice('admin_pronunciation.poems', $reading->song_count) }}
                                <button class="sh-btn sh-btn--primary">{{ __('admin_pronunciation.approve_vote') }}</button>
                            </form>
                        @endforeach
                        </div>
                        <small>
                            @if($tied)
                                {{ __('admin_pronunciation.waiting_tie') }}
                            @else
                                {{ __('admin_pronunciation.waiting_more', ['minimum' => \App\Services\Pashto\WordDictionary::MIN_POEMS, 'count' => $lead]) }}
                            @endif
                        </small>
                    </td>
                    <td>
                        <div class="actions">
                            <a class="sh-btn sh-btn--ghost" href="{{ route($pronunciationRoute.'index', array_replace(request()->only('search', 'source', 'letter', 'page'), ['correct' => $entry->word])) }}#word-editor" data-correct-word>Correct</a>
                            @include('pages.admin.partials.pashto-remove-guidance', ['entry' => $entry])
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="3">No words are waiting to learn.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
