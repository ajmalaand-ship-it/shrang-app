(() => {
    'use strict';
    const root = document.querySelector('[data-cover-widget]');
    if (!root) return;
    const labels = JSON.parse(root.dataset.labels);
    let state = JSON.parse(root.dataset.state), timer, controller, readyTimer;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const form = root.querySelector('[data-new-cover-form]');
    const submit = form.querySelector('[data-cover-submit]');
    const node = (tag, text, className) => { const e = document.createElement(tag); if (text) e.textContent = text; if (className) e.className = className; return e; };
    function action(url, text, primary = false) {
        const form = node('form'); form.method = 'POST'; form.action = url;
        const token = node('input'); token.type = 'hidden'; token.name = '_token'; token.value = csrf;
        const button = node('button', text, 'sh-btn ' + (primary ? 'sh-btn--primary' : 'sh-btn--ghost')); button.type = 'submit';
        form.append(token, button); return form;
    }
    function creditLabel(count, fallback = count) {
        if (!labels.point_forms) return fallback;
        const ending = count % 100;
        const choice = count >= 100 && ending >= 3 ? ending : count;
        const index = choice <= 2 ? choice : choice <= 10 ? 3 : choice < 100 ? 4 : 5;
        return labels.point_forms[index].replace(':count', new Intl.NumberFormat('en-US').format(count));
    }
    function render() {
        const img = root.querySelector('[data-selected-cover]');
        img.hidden = !state.current;
        if (state.current && img.getAttribute('src') !== state.current.url) img.src = state.current.url;
        const notice = root.querySelector('.studio-reel-no-cover');
        if (notice && !notice.hidden) {
            if (!state.current) {
                notice.textContent = state.automatic_pending ? notice.dataset.pending : notice.dataset.missing;
            } else {
                notice.hidden = true;
                const panel = notice.closest('[data-change-panel]');
                for (const sample of panel.querySelectorAll('.studio-reel-tile__cover, .studio-reel-tile__art')) {
                    sample.removeAttribute('srcset');
                    sample.src = state.current.url;
                }
                const tabs = panel.querySelector('[data-await-cover]');
                if (tabs) {
                    for (const radio of panel.querySelectorAll('[data-premium] input')) radio.disabled = false;
                    tabs.hidden = false;
                }
                const upgrade = root.querySelector('[data-reel-upgrade]');
                if (upgrade) upgrade.dataset.cover = state.current.id;
            }
        }
        const placeholder = root.querySelector('[data-cover-placeholder]');
        placeholder.hidden = !!state.current;
        placeholder.toggleAttribute('data-cover-shimmer', state.automatic_pending);
        const placeholderLabel = root.querySelector('[data-cover-placeholder-label]');
        const placeholderText = state.automatic_pending ? labels.making_cover : labels.no_cover;
        if (placeholderLabel.textContent !== placeholderText) placeholderLabel.textContent = placeholderText;
        const freeRetry = state.automatic_failed && state.can_make_free;
        root.querySelectorAll('[data-open-cover], [data-change-card="studio-cover"]').forEach(button => {
            button.dataset.charge = freeRetry ? 0 : state.cost;
        });
        root.querySelector('[data-cover-failed]').hidden = !freeRetry;
        root.querySelector('[data-made-for-song]').hidden = !state.current?.made_for_song;
        root.querySelector('[data-cover-working]').hidden = !state.active || (state.automatic_pending && !state.current);
        const freeCover = root.querySelector('[data-free-cover]');
        freeCover.hidden = !state.can_make_free;
        freeCover.querySelector('button').textContent = freeRetry ? labels.new_cover : labels.make_free;
        form.hidden = state.automatic_pending || freeRetry;
        const cardPrice = root.querySelector('[data-cover-card-price]');
        if (cardPrice) {
            cardPrice.textContent = freeRetry || state.cost === 0 ? labels.free : labels.credit_amount.replace(':credits', creditLabel(state.cost));
        }
        form.querySelector('[name=quoted_cost]').value = state.cost;
        root.querySelector('[data-cover-price]').textContent = labels.price.replace(':credits', creditLabel(state.cost))
            .replace(':balance', creditLabel(Math.max(0, state.spendable - state.cost)));
        submit.disabled = state.active || state.spendable < state.cost;
        const candidate = root.querySelector('[data-cover-candidate]'); candidate.replaceChildren(); candidate.hidden = state.automatic_pending || !state.candidate;
        if (state.candidate) {
            const picture = node('img'); picture.src = state.candidate.preview_url; picture.alt = labels.candidate;
            candidate.append(node('h3', labels.candidate), picture, action(state.candidate.use_url, labels.use, true), action(state.candidate.keep_url, labels.keep));
        }
        const history = root.querySelector('[data-cover-history-list]'); history.replaceChildren();
        const previous = state.versions.filter(version => !version.selected && version.id !== state.candidate?.id);
        const historyOptions = root.querySelector('[data-cover-history]');
        historyOptions.hidden = state.automatic_pending || !previous.length;
        if (historyOptions.hidden) historyOptions.open = false;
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
            const previous = state;
            state = data.song_cover;
            if (previous.automatic_pending && !state.automatic_pending) {
                root.querySelector('[data-cover-advanced]').open = false;
            }
            render();
            if (previous.automatic_pending && state.current && state.current.id !== previous.current?.id) {
                const img = root.querySelector('[data-selected-cover]');
                const coverId = state.current.id;
                img.decode().then(() => {
                    if (state.current?.id !== coverId) return;
                    const note = root.querySelector('[data-cover-ready]');
                    img.classList.add('studio-song-covers__arrived');
                    note.hidden = false;
                    note.textContent = labels.cover_ready;
                    clearTimeout(readyTimer);
                    readyTimer = setTimeout(() => {
                        note.hidden = true;
                        img.classList.remove('studio-song-covers__arrived');
                    }, 4000);
                }).catch(() => {});
            }
            return true;
        } catch (_) { return false; }
        finally { clearTimeout(timeout); controller = null; schedule(); }
    }
    function schedule() { clearTimeout(timer); if (state.active && !document.hidden) timer = setTimeout(refresh, 3000); }
    root.querySelector('[data-change-card="studio-cover"]')?.addEventListener('click', async event => {
        if (event.currentTarget.getAttribute('aria-expanded') === 'true' || form.hidden || controller) return;
        submit.disabled = true;
        if (!await refresh()) {
            root.querySelector('[data-cover-price]').textContent = labels.load_error;
            submit.disabled = true;
        }
    });
    form.addEventListener('submit', e => { if (submit.disabled) { e.preventDefault(); return; } submit.disabled = true; });
    document.addEventListener('visibilitychange', () => { clearTimeout(timer); if (document.hidden) controller?.abort(); else if (state.active) refresh(); });
    window.addEventListener('pagehide', () => { clearTimeout(timer);controller?.abort(); });
    render();schedule();
})();
