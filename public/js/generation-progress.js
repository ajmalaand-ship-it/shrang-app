(() => {
    'use strict';
    const root = document.getElementById('shrang-progress');
    if (!root) return;
    const labels = JSON.parse(root.dataset.labels);
    const presentation = payload => ({...payload, status: payload.display_status || payload.status});
    let state = presentation(JSON.parse(root.dataset.state));
    const find = selector => root.querySelector(selector);
    let receivedAt = performance.now();
    let pollTimer, openTimer, clockTimer, controller;
    let disposed = false;
    const busy = () => ['pending', 'running'].includes(state.status);
    const elapsed = () => state.elapsed_seconds + Math.floor((performance.now() - receivedAt) / 1000);
    const format = seconds => `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(Math.floor(seconds % 60)).padStart(2, '0')}`;
    function tick() {
        const seconds = busy() ? elapsed() : state.elapsed_seconds;
        find('[data-timer]').textContent = format(seconds);
        const delayed = busy() && seconds > state.delayed_after_seconds;
        find('[data-delayed]').hidden = !delayed;
        find('[data-status]').textContent = delayed && !state.steps ? labels.still_working : state.status_text;
    }
    function render() {
        const active = busy();
        if (state.status==='failed' && state.balance_after_failure!=null) {
            document.querySelectorAll('.sh-nav__credits-pill strong bdi').forEach(el=>el.textContent=state.balance_after_failure);
        }
        root.dataset.status = active ? 'busy' : state.status;
        find('[data-title]').textContent = state.title;
        find('[data-icon]').textContent = state.status === 'done' ? '✓' : state.status === 'failed' ? '!' : '';
        root.querySelectorAll('[data-busy]').forEach(node => { node.hidden = !active; });
        find('[data-failure]').hidden = state.status !== 'failed';
        find('[data-failure-message]').textContent = state.failure_presentation?.message || '';
        const help = find('[data-failure-help]');
        if (help) {
            const url = state.failure_presentation?.help_url;
            help.hidden = !url;
            if (url) help.href = url;
            else help.removeAttribute('href');
        }
        const credits = find('[data-released]');
        credits.textContent = state.failure_presentation?.credits_message || '';
        credits.hidden = !credits.textContent;
        const knownWork = !!state.failure_presentation?.known_work;
        // Keep both recovery actions above the stage history on small screens.
        const stagesList = find('.shrang-progress__stages');
        if (state.status === 'failed' && stagesList) find('[data-failure]').after(stagesList);
        const actions = find('[data-known-work]');
        if (actions) actions.hidden = !knownWork;
        const edit = find('[data-default-edit]');
        const offer = state.failure_presentation?.recovery;
        const clips = find('[data-recovery-clips]');
        if (clips) clips.hidden = offer?.action !== 'clips';
        if (edit) {
            edit.hidden = knownWork || (offer && !offer.valid);
            if (offer) {
                edit.textContent = offer.edit;
                const primary = !['retry','clips'].includes(offer.action);
                edit.classList.toggle('sh-btn--primary', primary);
                edit.classList.toggle('sh-btn--ghost', !primary);
            }
        }
        const shortage = find('[data-recovery-shortfall]');
        if (shortage) {
            shortage.hidden = !offer?.short;
            find('[data-recovery-price]').textContent = offer?.price || '';
            find('[data-recovery-gap]').textContent = offer?.short || '';
            const lengths = find('[data-recovery-lengths]');
            lengths.textContent = offer?.alternatives || '';
            lengths.hidden = !offer?.alternatives;
        }
        const retry = find('[data-retry]');
        if (retry) retry.hidden = !state.can_retry;
        if (state.steps && stagesList) {
            const ids = Array.from(stagesList.children, row => row.dataset.stage);
            if (ids.join() !== state.steps.map(step => step.id).join()) {
                stagesList.replaceChildren(...state.steps.map(step => {
                    const row = document.createElement('li'), dot = document.createElement('span');
                    row.dataset.stage = step.id;
                    dot.className = 'shrang-progress__dot';
                    row.append(dot, step.label);
                    return row;
                }));
            }
        }
        const stages = ['queued', 'generating', 'saving', 'done'];
        let current = stages.indexOf(state.status === 'failed' ? state.failed_stage : state.progress_stage);
        if (current < 0) current = 0;
        root.querySelectorAll('[data-stage]').forEach((row, index) => {
            if (state.steps) {
                const step = state.steps.find(step => step.id === row.dataset.stage);
                if (step?.state === 'current') row.setAttribute('aria-current','step'); else row.removeAttribute('aria-current');
                row.dataset.state = step?.state || 'waiting';
                row.querySelector('span').textContent = step?.state === 'done' ? '✓' : step?.state === 'failed' ? '!' : '';
                return;
            }
            const done = state.status === 'done' || index < current;
            const failed = state.status === 'failed' && index === current;
            row.dataset.state = done ? 'done' : failed ? 'failed' : active && index === current ? 'current' : 'waiting';
            row.querySelector('span').textContent = done ? '✓' : failed ? '!' : '';
            if (active && index === current) row.setAttribute('aria-current', 'step'); else row.removeAttribute('aria-current');
        });
        const typical = state.typical_range;
        find('[data-typical]').hidden = !typical;
        if (typical) find('[data-typical]').textContent = labels.typical.replace(':low', format(typical.p50)).replace(':high', format(typical.p75));
        const another = find('[data-another-song]');
        if (another) another.hidden = state.status !== 'done';
        const back = find('[data-song-back]');
        if (back && state.status === 'done' && state.result_url) {
            back.href = back.dataset.studio;
            back.querySelector('span').textContent = back.dataset.readyLabel;
        }
        const open = find('[data-open]');
        open.hidden = state.status !== 'done' || !state.result_url;
        if (state.result_url) open.href = state.result_url;
        tick();
        if (!active) {
            clearTimeout(pollTimer);
            clearInterval(clockTimer);
            if (state.status === 'done' && state.result_url && !openTimer && !document.hidden) {
                openTimer = setTimeout(() => {
                    if (disposed || document.hidden) { openTimer = null; return; }
                    location.replace(state.result_url);
                }, 1500);
            }
        }
    }
    function schedule() {
        clearTimeout(pollTimer);
        if (!disposed && busy() && !document.hidden) pollTimer = setTimeout(poll, elapsed() >= 180 ? 10000 : 3000);
    }
    async function poll() {
        if (disposed || document.hidden || !busy() || (controller && !controller.signal.aborted)) return;
        const requestController = new AbortController();
        controller = requestController;
        const abortTimer = setTimeout(() => requestController.abort(), 15000);
        try {
            const response = await fetch(root.dataset.statusUrl, {credentials: 'same-origin', headers: {'Accept': 'application/json'}, signal: requestController.signal, cache: 'no-store'});
            if (response.status === 401 || response.status === 403 || response.status === 404) { disposed = true; return; }
            if (!response.ok) throw new Error('status_unavailable');
            const next = await response.json();
            if (!disposed && controller === requestController && next.id === state.id && ['pending', 'running', 'done', 'failed'].includes(next.status)) {
                state = presentation(next); receivedAt = performance.now(); render();
            }
        } catch (_) { /* Preserve real state during transient connection failures. */ }
        finally {
            clearTimeout(abortTimer);
            if (controller === requestController) { controller = null; schedule(); }
        }
    }
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) { clearTimeout(pollTimer); controller?.abort(); clearTimeout(openTimer); openTimer = null; }
        else { if (busy()) poll(); else render(); }
    });
    window.addEventListener('pagehide', () => { disposed = true; clearTimeout(pollTimer); clearTimeout(openTimer); clearInterval(clockTimer); controller?.abort(); });
    window.addEventListener('pageshow', e => { if (e.persisted) { disposed = false; clockTimer = setInterval(tick, 1000); render(); schedule(); } });
    find('[data-retry]')?.addEventListener('submit', e => {
        const button = e.currentTarget.querySelector('button');
        if (button.disabled) { e.preventDefault(); return; }
        button.disabled = true;
    });
    find('[data-another-song] a')?.addEventListener('click', () => clearTimeout(openTimer));
    find('[data-open]').addEventListener('click', () => { clearTimeout(openTimer); });
    clockTimer = setInterval(tick, 1000);
    render(); schedule();
})();
