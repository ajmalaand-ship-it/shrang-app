<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,19rem),1fr));gap:1rem">
    @foreach($review['songs'] as $number => $song)
        <div id="sixty-{{ $id }}-song-{{ $number }}" class="sh-card" style="min-width:0">
            <h4 class="sh-card__header">Song {{ $number }}</h4>
            <div class="sh-card__body">
                @if($song['status'] === 'ready')
                    <audio controls preload="metadata" style="display:block;width:100%" aria-label="Song {{ $number }}"
                        src="{{ route('admin.pashto-test.sixty-song', [$id, $number], absolute: false) }}"></audio>
                    <form method="POST" data-song-rating action="{{ route('admin.pashto-test.sixty-rating', [$id, $number], absolute: false) }}">
                        @csrf
                        <label class="sh-label">Optional note
                            <input class="sh-input" style="width:100%;box-sizing:border-box" name="note" maxlength="250" value="{{ $song['note'] }}">
                        </label>
                        <div role="group" aria-label="Pashto pronunciation" style="display:flex;flex-wrap:wrap;gap:.35rem">
                            @foreach(['Good', 'OK', 'Bad'] as $rating)
                                <button class="sh-btn sh-btn--sm {{ $song['rating'] === $rating ? 'sh-btn--primary' : 'sh-btn--outline' }}"
                                    type="submit" name="rating" value="{{ $rating }}" aria-pressed="{{ $song['rating'] === $rating ? 'true' : 'false' }}">{{ $rating }}</button>
                            @endforeach
                        </div>
                        <small role="status"></small>
                    </form>
                @else
                    <p>Audio unavailable.</p>
                @endif
            </div>
        </div>
    @endforeach
</div>
<div data-sixty-results aria-live="polite">
    @if($review['result'])
        @include('pages.admin.partials.pashto-sixty-results', ['result' => $review['result']])
    @endif
</div>
