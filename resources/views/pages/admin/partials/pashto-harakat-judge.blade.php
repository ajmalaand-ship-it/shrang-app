@if(!empty($harakat['poems']))
    <section class="sh-card" id="harakat-judge">
        <h2 class="sh-card__header">Harakat judge</h2>
        <div class="sh-card__body">
            @foreach($harakat['poems'] as $line => $entry)
                @php($saved = $harakatVotes[$line]['choice'] ?? '')
                <section id="harakat-{{ $line }}" class="sh-card">
                    <h3 class="sh-card__header">Line {{ $loop->iteration }}</h3>
                    <div class="sh-card__body">
                        <p lang="ps" dir="rtl" style="white-space:pre-wrap">{{ $entry['original'] }}</p>
                        <form method="POST" action="{{ route('admin.pashto-test.harakat-rating', $line) }}">
                            @csrf
                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,18rem),1fr));gap:1rem">
                                @foreach($entry['choices'] as $label => $variant)
                                    <div>
                                        <h4>{{ $label }}@if($harakatResults) · {{ $variant['model'] }}@endif</h4>
                                        <p lang="ps" dir="rtl" style="white-space:pre-wrap">@foreach(mb_str_split($variant['text']) as $offset => $character){!! in_array($offset, $variant['added'], true) ? '<mark>'.e($character).'</mark>' : e($character) !!}@endforeach</p>
                                        <button class="sh-btn sh-btn--sm {{ $saved === $label ? 'sh-btn--primary' : 'sh-btn--outline' }}"
                                            type="submit" name="choice" value="{{ $label }}" aria-label="Best · {{ $label }}" aria-pressed="{{ $saved === $label ? 'true' : 'false' }}">Best</button>
                                    </div>
                                @endforeach
                            </div>
                            <button class="sh-btn sh-btn--sm {{ $saved === 'same' ? 'sh-btn--primary' : 'sh-btn--outline' }}"
                                type="submit" name="choice" value="same" aria-pressed="{{ $saved === 'same' ? 'true' : 'false' }}">All the same</button>
                        </form>
                    </div>
                </section>
            @endforeach
            @if($harakatResults)
                <h3>Lines won</h3>
                <ul>
                    @foreach($harakatResults['scores'] as $model => $wins)
                        <li>{{ $model }} · {{ $wins }}</li>
                    @endforeach
                    <li>All the same · {{ $harakatResults['ties'] }}</li>
                </ul>
            @endif
        </div>
    </section>
@endif
