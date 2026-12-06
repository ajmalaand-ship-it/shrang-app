(() => {
    'use strict';
    const root = document.querySelector('[data-cover-widget]');
    if (!root) return;
    const labels = JSON.parse(root.dataset.labels);
    let state = JSON.parse(root.dataset.state), timer, controller;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const sheet = root.querySelector('#new-cover-sheet');
    const form = root.querySelector('[data-new-cover-form]');
    const submit = form.querySelector('[data-cover-submit]');
    const node = (tag, text, className) => { const e = document.createElement(tag); if (text) e.textContent = text; if (className) e.className = className; return e; };
    function action(url, text, primary = false) {
        const form = node('form'); form.method = 'POST'; form.action = url;
        const token = node('input'); token.type = 'hidden'; token.name = '_token'; token.value = csrf;
        const button = node('button', text, 'sh-btn ' + (primary ? 'sh-btn--primary' : 'sh-btn--ghost')); button.type = 'submit';
        form.append(token, button); return form;
    }
    function render() {
        const img = root.querySelector('[data-selected-cover]');
        img.hidden = !state.current;
        if (state.current && img.getAttribute('src') !== state.current.url) img.src = state.current.url;
        root.querySelector('[data-cover-placeholder]').hidden = !!state.current;
        root.querySelector('[data-made-for-song]').hidden = !state.current?.made_for_song;
        root.querySelector('[data-cover-working]').hidden = !state.active;
        const freeCover = root.querySelector('[data-free-cover]');
        freeCover.hidden = !state.can_make_free;
        freeCover.querySelector('button').textContent = state.automatic_failed ? labels.retry_free : labels.make_free;
        const failure = root.querySelector('[data-cover-failure]');
        failure.hidden = !state.automatic_failure_message;
        failure.textContent = state.automatic_failure_message || '';
        const help = root.querySelector('[data-cover-failure-help]');
        if (help) {
            help.hidden = !state.automatic_failure_help_url;
            if (state.automatic_failure_help_url) help.href = state.automatic_failure_help_url;
            else help.removeAttribute('href');
        }
        root.querySelectorAll('[data-new-cover]').forEach(button => {button.disabled = state.active; const price = button.querySelector('[data-cover-button-cost]'); if(price) price.textContent=' · '+(state.cost===0?labels.free:labels.credit_amount.replace(':credits',state.cost));});
        form.querySelector('[name=quoted_cost]').value = state.cost;
        root.querySelector('[data-cover-price]').textContent = labels.price.replace(':credits', state.cost).replace(':balance', Math.max(0, state.spendable - state.cost));
        submit.disabled = state.active || state.spendable < state.cost;
        const candidate = root.querySelector('[data-cover-candidate]'); candidate.replaceChildren(); candidate.hidden = !state.candidate;
        if (state.candidate) {
            const picture = node('img'); picture.src = state.candidate.preview_url; picture.alt = labels.candidate;
            candidate.append(node('h3', labels.candidate), picture, action(state.candidate.use_url, labels.use, true), action(state.candidate.keep_url, labels.keep));
        }
        const history = root.querySelector('[data-cover-history-list]'); history.replaceChildren();
        const previous = state.versions.filter(version => !version.selected && version.id !== state.candidate?.id);
        root.querySelector('[data-cover-history]').hidden = !previous.length;
        previous.forEach(version => {
            const card = node('div'); const picture = node('img'); picture.src = version.preview_url; picture.alt = labels.art;
            card.append(picture, action(version.use_url, labels.use_history)); history.append(card);
        });
    }
    async function refresh() {
        if (document.hidden || controller) return false;
        const request = new AbortController(); controller = request;
        const timeout = setTimeout(() => request.abort(), 15000);
        try {
            const response = await fetch(root.dataset.statusUrl, {headers:{Accept:'application/json'},credentials:'same-origin',cache:'no-store',signal:request.signal});
            if (!response.ok) return false;
            const data = await response.json(); if (!data.song_cover) return false;
            state = data.song_cover; render(); return true;
        } catch (_) { return false; }
        finally { clearTimeout(timeout); controller = null; schedule(); }
    }
    function schedule() { clearTimeout(timer); if (state.active && !document.hidden) timer = setTimeout(refresh, 3000); }
    root.querySelectorAll('[data-new-cover]').forEach(button => button.addEventListener('click', async () => {
        sheet.showModal(); submit.disabled = true;
        if (!await refresh()) {root.querySelector('[data-cover-price]').textContent = labels.load_error;submit.disabled = true;}
    }));
    root.querySelector('[data-cover-close]').addEventListener('click', () => sheet.close());
    sheet.addEventListener('click', event => { if (event.target === sheet) { const b = sheet.getBoundingClientRect(); if(event.clientX < b.left || event.clientX > b.right || event.clientY < b.top || event.clientY > b.bottom) sheet.close(); } });
    form.addEventListener('submit', e => { if (submit.disabled) { e.preventDefault(); return; } submit.disabled = true; });
    document.addEventListener('visibilitychange', () => { clearTimeout(timer); if (document.hidden) controller?.abort(); else if (state.active) refresh(); });
    window.addEventListener('pagehide', () => { clearTimeout(timer);controller?.abort(); });
    render();schedule();
})();
