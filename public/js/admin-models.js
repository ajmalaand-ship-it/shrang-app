(() => {
    const page = document.querySelector('.model-page');
    if (!page) return;

    // Existing POST handlers redirect to the base route. Restore only the section, never form data.
    const key = 'shrang.models.section';
    const forms = [...page.querySelectorAll('form[method="POST"]')];
    const snapshot = form => JSON.stringify([...new FormData(form)]);
    const original = new Map(forms.map(form => [form, snapshot(form)]));
    let submitting = null;
    window.addEventListener('pageshow', () => { submitting = null; });
    window.addEventListener('beforeunload', event => {
        if (forms.some(form => form !== submitting && snapshot(form) !== original.get(form))) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    page.addEventListener('submit', event => {
        if (event.defaultPrevented || !original.has(event.target)) return;
        submitting = event.target;
        try {
            const panel = submitting.closest('[data-model-panel]');
            sessionStorage.setItem(key, panel?.dataset.modelPanel || '');
        } catch {}
    });

    let last;
    try {
        last = sessionStorage.getItem(key);
        sessionStorage.removeItem(key);
    } catch {}
    if (page.dataset.result !== '1' || !last) return;
    const link = [...page.querySelectorAll('[data-section]')].find(el => el.dataset.section === last);
    const panels = [...page.querySelectorAll('[data-model-panel]')];
    if (!link || !panels.some(panel => panel.dataset.modelPanel === last)) return;
    panels.forEach(panel => { panel.hidden = panel.dataset.modelPanel !== last; });
    page.querySelector('.report-menu [aria-current]')?.removeAttribute('aria-current');
    link.setAttribute('aria-current', 'page');
    page.querySelector('.report-picker select').value = last;
    page.querySelector('.report-header h2').textContent = link.textContent;
    history.replaceState(null, '', link.href);
})();
