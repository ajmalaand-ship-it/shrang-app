@if(isset($reliability['marking']))
    @php($marking = $reliability['marking'])
    <section class="sh-card" id="harakat-reliability">
        <h2 class="sh-card__header">Harakat reliability check · 60 seconds</h2>
        <div class="sh-card__body">
            <p>{{ $marking['marked_chunks'] }}/{{ $marking['total_chunks'] }} chunks marked · {{ $marking['marks_added'] }} marks added</p>
            <ol>
                @foreach($marking['chunks'] as $chunk)
                    <li>{{ $chunk['model'] ?? 'Plain' }}@if(!empty($chunk['transplanted'])) · marks carried over @endif</li>
                @endforeach
            </ol>
            @if(($reliability['calls']['harakat-reliability']['status'] ?? '') === 'ready')
                <audio controls preload="metadata" aria-label="Harakat reliability check" style="max-width:100%"
                    src="{{ route('admin.pashto-test.reliability-audio', absolute: false) }}"></audio>
                <form method="POST" action="{{ route('admin.pashto-test.reliability-rating') }}">
                    @csrf
                    <fieldset>
                        <legend>Pashto pronunciation</legend>
                        @foreach(['Good', 'OK', 'Bad'] as $rating)
                            <button type="submit" name="choice" value="{{ $rating }}" aria-pressed="{{ $reliabilityRating === $rating ? 'true' : 'false' }}"
                                class="sh-btn sh-btn--sm {{ $reliabilityRating === $rating ? 'sh-btn--primary' : 'sh-btn--outline' }}">{{ $rating }}</button>
                        @endforeach
                    </fieldset>
                </form>
            @endif
            <details>
                <summary>Marked text sent</summary>
                <p lang="ps" dir="rtl" style="white-space:pre-wrap">{{ $marking['lyrics'] }}</p>
            </details>
        </div>
    </section>
@endif
