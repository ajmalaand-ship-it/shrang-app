(() => {
    const root = document.querySelector('[data-reel-upgrade]');
    if (!root) return;
    const {key, paid, audio, video, cover} = root.dataset;
    const panel = document.querySelector('#studio-reel-creation');
    const formFor = source => panel.querySelector(source === 'uploaded_video' ? '.studio-video-reel-form' : '.studio-hero__reel-form');
    const selectStyle = (form, template) => {
        const styles = [...form.querySelectorAll('[name="template"]')];
        const selected = styles.find(input => input.value === template);
        if (selected) selected.checked = true;
        return Boolean(selected) || !styles.length;
    };
    if (paid === '1') {
        panel.querySelectorAll('.studio-reel-watermark').forEach(group => {
            const choices = group.querySelectorAll('input[type="checkbox"]');
            choices.forEach(input => input.addEventListener('change', () => {
                if (input.checked) choices.forEach(other => { if (other !== input) other.checked = false; });
            }));
        });
        if (location.hash !== '#clean-reel') return;
        let draft;
        try {
            draft = JSON.parse(sessionStorage.getItem(key));
            if (!draft?.confirmed || draft.path !== location.pathname || draft.expires <= Date.now()) return;
            sessionStorage.removeItem(key);
        } catch { return; }
        history.replaceState(null, '', location.pathname);
        const form = formFor(draft.source);
        if (!form || draft.audio !== audio || draft.media !== (draft.source === 'uploaded_video' ? video : cover)
            || !selectStyle(form, draft.template)) {
            document.querySelector('[data-open-reel]')?.click();
            return;
        }
        form.elements.opening_line_1.value = draft.first;
        form.elements.opening_line_2.value = draft.second;
        form.querySelectorAll('.studio-reel-watermark input[type="checkbox"]').forEach(input => input.checked = false);
        form.requestSubmit();
        return;
    }

    const offer = root.querySelector('[data-upgrade-dialog]');
    const download = root.querySelector('[data-download-choice]');
    let draft;
    function openOffer(form, original) {
        if (!form) {
            document.querySelector('[data-open-reel]')?.click();
            return;
        }
        // Retired styles are download-only. Show the current replacement style before purchase.
        if (original) selectStyle(form, original.template);
        if (!original && !form.reportValidity()) return;
        const style = form.querySelector('[name="template"]:checked')?.closest('label')?.querySelector('.studio-reel-tile__name');
        offer.querySelector('[data-upgrade-style]').textContent = style?.textContent || '';
        const source = form.elements.source?.value || 'cover';
        draft = {
            path: location.pathname, source, audio, media: source === 'uploaded_video' ? video : cover,
            template: form.elements.template?.value,
            first: original?.first ?? form.elements.opening_line_1.value,
            second: original?.second ?? form.elements.opening_line_2.value,
            expires: Date.now() + 86400000
        };
        offer.showModal();
    }
    function remember() {
        try { sessionStorage.setItem(key, JSON.stringify(draft)); } catch { /* Checkout stays available. */ }
    }
    offer.addEventListener('submit', remember);
    offer.querySelector('a')?.addEventListener('click', remember);
    root.querySelectorAll('[data-dismiss]').forEach(button => button.addEventListener('click', () => button.closest('dialog').close()));
    panel.querySelectorAll('[data-clean-reel]').forEach(button => button.addEventListener('click', () => openOffer(button.form)));
    if (!download) return;
    document.querySelector('[data-download-reel]').addEventListener('click', event => {
        event.preventDefault();
        download.showModal();
    });
    download.querySelector('a').addEventListener('click', () => download.close());
    download.querySelector('[data-clean-download]').addEventListener('click', event => {
        download.close();
        const original = event.currentTarget.dataset;
        const videoForm = original.template === 'uploaded_video_basic' && formFor('uploaded_video');
        openOffer(videoForm || formFor('cover'), original);
    });
})();
