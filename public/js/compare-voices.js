(() => {
    const page = document.querySelector('#compare');
    const audio = page.querySelector('audio');
    const filter = page.querySelector('#shortlist');
    const rows = page.querySelectorAll('article');
    const dirty = new Set();
    let current;

    function reset() {
        if (current) {
            current.textContent = current.dataset.start;
            current.removeAttribute('aria-pressed');
        }
        current = null;
    }
    audio.onended = reset;
    audio.onerror = reset;
    function applyFilter() {
        for (const row of rows) {
            row.hidden = filter.checked && !dirty.has(row) &&
                !row.querySelector('[data-rating]:not([data-rating=no])[aria-pressed=true]');
            if (row.hidden && current && row.contains(current)) {
                audio.pause();
                reset();
            }
        }
        for (const group of page.querySelectorAll('section')) {
            group.hidden = !group.querySelector('article:not([hidden])');
        }
    }
    filter.onchange = applyFilter;
    for (const row of rows) {
        for (const play of row.querySelectorAll('[data-play]')) play.onclick = () => {
            const same = audio.getAttribute('src') === play.dataset.play;
            audio.pause();
            if (current === play) return reset();
            reset();
            if (!same) audio.src = play.dataset.play;
            current = play;
            play.setAttribute('aria-pressed', 'true');
            play.textContent = play.dataset.stop;
            audio.play().catch(() => { if (current === play) reset(); });
        };

        const note = row.querySelector('input');
        const output = row.querySelector('output');
        const retry = row.querySelector('[data-retry]');
        const choices = row.querySelectorAll('[data-rating]');
        let saving = false, timer, revision = 0;
        async function save() {
            if (saving) return;
            saving = true;
            retry.hidden = true;
            const version = revision;
            try {
                const result = await fetch(page.dataset.url, {
                    method: 'POST', keepalive: true,
                    headers: {'Content-Type':'application/json', Accept:'application/json',
                        'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},
                    body: JSON.stringify({voice:row.dataset.voice, note:note.value,
                        rating:row.querySelector('[data-rating][aria-pressed=true]')?.dataset.rating ?? null})
                });
                if (result.status !== 204) throw new Error();
                if (revision === version) {
                    dirty.delete(row);
                    output.textContent = page.dataset.saved;
                    applyFilter();
                }
            } catch {
                retry.hidden = false;
            } finally {
                saving = false;
                if (revision !== version) {
                    clearTimeout(timer);
                    save();
                }
            }
        }
        function changed(delay) {
            revision++;
            dirty.add(row);
            output.textContent = '';
            clearTimeout(timer);
            if (delay) timer = setTimeout(save, delay);
            else save();
        }
        retry.onclick = save;
        note.oninput = () => changed(300);
        note.onblur = () => { if (dirty.has(row)) changed(0); };
        for (const choice of choices) choice.onclick = () => {
            for (const button of choices) button.setAttribute('aria-pressed', String(button === choice));
            changed(0);
        };
    }
    window.addEventListener('beforeunload', event => {
        if (dirty.size) { event.preventDefault(); event.returnValue = true; }
    });
    applyFilter();
})();
