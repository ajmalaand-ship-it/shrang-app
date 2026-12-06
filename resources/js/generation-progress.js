(() => {
    'use strict';
    const root = document.getElementById('shrang-progress');
    if (!root) return;
    const labels = JSON.parse(root.dataset.labels);
    const presentation = payload => ({...payload, status: payload.display_status || payload.status});
    let state = presentation(JSON.parse(root.dataset.state));
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const find = selector => root.querySelector(selector);
    let receivedAt = performance.now();
    let pollTimer, openTimer, clockTimer, controller;
    let left = false, opening = false, disposed = false;
    const busy = () => ['pending', 'running'].includes(state.status);
    const elapsed = () => state.elapsed_seconds + Math.floor((performance.now() - receivedAt) / 1000);
    const format = seconds => `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(Math.floor(seconds % 60)).padStart(2, '0')}`;
    const uuid = () => crypto.randomUUID?.() || '00000000-0000-4000-8000-' + Math.random().toString(16).slice(2).padEnd(12, '0').slice(0, 12);
    function event(name, beacon = false) {
        const data = {event: name, event_id: uuid(), _token: csrf};
        if (beacon && navigator.sendBeacon) {
            navigator.sendBeacon(root.dataset.eventUrl, new Blob([JSON.stringify(data)], {type: 'application/json'}));
        } else {
            fetch(root.dataset.eventUrl, {method: 'POST', credentials: 'same-origin', keepalive: true,
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(data)}).catch(() => {});
        }
    }
    function tick() {
        const seconds = busy() ? elapsed() : state.elapsed_seconds;
        find('[data-timer]').textContent = format(seconds);
        const delayed = busy() && seconds > state.delayed_after_seconds;
        find('[data-delayed]').hidden = !delayed;
        find('[data-status]').textContent = delayed ? labels.still_working : state.status_text;
    }
    function render() {
        const active = busy();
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
        const retry = find('[data-retry]');
        if (retry) retry.hidden = !state.can_retry;
        const stages = ['queued', 'generating', 'saving', 'done'];
        let current = stages.indexOf(state.status === 'failed' ? state.failed_stage : state.progress_stage);
        if (current < 0) current = 0;
        root.querySelectorAll('[data-stage]').forEach((row, index) => {
            if (state.steps) {
                const step = state.steps.find(step => step.id === row.dataset.stage);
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
                    opening = true; event('progress_auto_opened', true); location.assign(state.result_url);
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
    function leave() { if (!left && busy() && !opening) { left = true; event('progress_left_early', true); } }
    root.querySelectorAll('[data-leave]').forEach(link => link.addEventListener('click', leave));
    window.addEventListener('pagehide', () => { leave(); disposed = true; clearTimeout(pollTimer); clearTimeout(openTimer); clearInterval(clockTimer); controller?.abort(); });
    window.addEventListener('pageshow', e => { if (e.persisted) { disposed = false; left = false; clockTimer = setInterval(tick, 1000); render(); schedule(); } });
    find('[data-retry]')?.addEventListener('submit', e => {
        const button = e.currentTarget.querySelector('button');
        if (button.disabled) { e.preventDefault(); return; }
        button.disabled = true; event('progress_retry_clicked', true);
    });
    find('[data-open]').addEventListener('click', () => { opening = true; clearTimeout(openTimer); });
    clockTimer = setInterval(tick, 1000);
    render(); schedule(); event('progress_viewed');
})();
