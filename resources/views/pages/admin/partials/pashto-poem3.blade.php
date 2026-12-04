@if(isset($poem3['cleaned']))
    <section class="sh-card" id="poem-3">
        <h2 class="sh-card__header">3-minute check · Poem 3 (new direction)</h2>
        <div class="sh-card__body">
            <details>
                <summary>Cleaned text</summary>
                <p lang="ps" dir="rtl" style="white-space:pre-wrap">{{ $poem3['cleaned'] }}</p>
            </details>
            @foreach(['poem3-1' => 'Take 1', 'poem3-2' => 'Take 2'] as $slot => $label)
                @php($status = $poem3['calls'][$slot]['status'] ?? 'pending')
                <div>
                    <h3>{{ $label }}</h3>
                    @if($status === 'ready')
                        <audio style="max-width:100%" controls preload="metadata" aria-label="{{ $label }}" src="{{ route('admin.pashto-test.three-minute-audio', ['slot' => $slot], absolute: false) }}"></audio>
                        <form method="POST" action="{{ route('admin.pashto-test.three-minute-rating', ['slot' => $slot]) }}">
                            @csrf
                            <fieldset>
                                <legend>Pashto pronunciation</legend>
                                @foreach(['Good', 'OK', 'Bad'] as $rating)
                                    @php($selected = ($poem3Ratings[$slot]['choice'] ?? '') === $rating)
                                    <button type="submit" name="choice" value="{{ $rating }}" aria-pressed="{{ $selected ? 'true' : 'false' }}"
                                        class="sh-btn sh-btn--sm {{ $selected ? 'sh-btn--primary' : 'sh-btn--outline' }}">{{ $rating }}</button>
                                @endforeach
                            </fieldset>
                        </form>
                    @else
                        <p>{{ in_array($status, ['attempting', 'pending'], true) ? 'Audio pending.' : ($status === 'blocked' ? 'Provider blocked this take.' : 'Audio unavailable.') }}</p>
                    @endif
                    @if(isset($poem3['calls'][$slot]))
                        <details>
                            <summary>Cleaned and marked text sent</summary>
                            <pre dir="auto" style="white-space:pre-wrap">{{ $poem3['sent_text'] }}</pre>
                        </details>
                        <details>
                            <summary>Lyria’s returned text</summary>
                            @forelse($poem3['returned'][$slot] ?? [] as $text)
                                <pre dir="auto" style="white-space:pre-wrap">{{ $text }}</pre>
                            @empty
                                <p>No text returned.</p>
                            @endforelse
                        </details>
                    @endif
                </div>
            @endforeach
        </div>
    </section>
@endif
