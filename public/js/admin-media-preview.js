document.querySelectorAll('[data-admin-media-preview]').forEach(page => {
    const panel = page.querySelector('[data-preview-panel]');
    const audio = panel.querySelector('[data-showcase-audio]');
    const video = panel.querySelector('[data-admin-preview-video]');
    let playing = null;

    function reset() {
        if (!playing) return;
        playing.pause();
        playing.removeAttribute('src');
        playing.load();
        playing.hidden = true;
        playing = null;
    }

    page.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;

        if (button.dataset.preview) {
            reset();
            playing = button.dataset.previewVideo === '1' && video ? video : audio;
            audio.hidden = playing !== audio;
            playing.hidden = false;
            playing.src = button.dataset.preview;
            panel.querySelector('[data-playing-title]').textContent = button.dataset.previewTitle;
            panel.hidden = false;
            playing.play().catch(() => {});
        } else if (button.hasAttribute('data-preview-close')) {
            reset();
            panel.hidden = true;
        }
    });
});
