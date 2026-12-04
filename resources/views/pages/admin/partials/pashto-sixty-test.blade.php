<h2>60-second test</h2>
@foreach($listening as $id => $review)
    <section class="sh-card" id="sixty-{{ $id }}" data-sixty-poem>
        <h3 class="sh-card__header">{{ $review['poem']['name'] }}</h3>
        <div class="sh-card__body">
            <p lang="ps" dir="rtl" style="white-space:pre-wrap">{{ $review['poem']['original'] }}</p>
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
        </div>
    </section>
@endforeach

<script>
document.querySelectorAll('[data-sixty-poem]').forEach((poem) => {
    let saving = false;
    poem.addEventListener('submit', async (event) => {
        const form = event.target;
        const button = event.submitter || form.querySelector('[aria-pressed="true"]') || form.querySelector('button[name="rating"]');
        if (!form.matches('[data-song-rating]') || !button) return;

        event.preventDefault();
        if (saving) return;
        saving = true;
        const status = form.querySelector('[role="status"]');
        status.textContent = 'Saving…';
        const body = new FormData(form);
        body.set('rating', button.value);
        const buttons = poem.querySelectorAll('button[name="rating"]');
        buttons.forEach((choice) => { choice.disabled = true; });
        try {
            const response = await fetch(form.action, {method: 'POST', body, headers: {Accept: 'application/json'}});
            if (!response.ok) throw new Error('Save failed');
            const saved = await response.json();
            form.querySelectorAll('button[name="rating"]').forEach((choice) => {
                const selected = choice.value === saved.rating;
                choice.setAttribute('aria-pressed', String(selected));
                choice.classList.toggle('sh-btn--primary', selected);
                choice.classList.toggle('sh-btn--outline', !selected);
            });
            if (saved.result) poem.querySelector('[data-sixty-results]').innerHTML = saved.result;
            status.textContent = 'Saved';
        } catch {
            status.textContent = 'Could not save. Select a rating to try again.';
        } finally {
            buttons.forEach((choice) => { choice.disabled = false; });
            saving = false;
        }
    });
});
</script>
