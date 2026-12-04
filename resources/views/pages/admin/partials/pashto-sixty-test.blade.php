<h2>60-second test</h2>
@foreach($listening as $id => $review)
    <section class="sh-card" id="sixty-{{ $id }}" data-sixty-poem>
        <h3 class="sh-card__header">{{ $review['poem']['name'] }}</h3>
        <div class="sh-card__body">
            <p lang="ps" dir="rtl" style="white-space:pre-wrap">{{ $review['poem']['original'] }}</p>
            @include('pages.admin.partials.pashto-song-cards')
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
