document.querySelectorAll('[data-admin-media-preview]').forEach(page => {
    const panel = page.querySelector('[data-preview-panel]');
    if (!panel) return;
    const audio = panel.querySelector('[data-showcase-audio]');
    const video = panel.querySelector('[data-admin-preview-video]');
    let playing = null;
    const tracks = panel.querySelector('[data-track]');
    if (tracks) {
        const toggle = panel.querySelector('[data-toggle]');
        const position = panel.querySelector('[data-position]');
        const output = panel.querySelector('output');
        const error = panel.querySelector('[role="status"]');
        const time = seconds => Math.floor(seconds / 60) + ':' + String(Math.floor(seconds % 60)).padStart(2, '0');
        const duration = () => Number.isFinite(playing.duration) ? playing.duration : 0;
        function update() {
            const current = playing.currentTime || 0;
            position.max = duration();
            position.disabled = !duration();
            position.value = current;
            output.textContent = time(current) + ' / ' + time(duration());
            position.setAttribute('aria-valuetext', output.textContent);
            toggle.textContent = playing.paused ? '▶' : 'Ⅱ';
            toggle.setAttribute('aria-label', playing.paused ? toggle.dataset.play : toggle.dataset.pause);
        }
        function play() {
            const track = playing;
            error.hidden = true;
            track.play().catch(reason => {
                if (playing === track && reason.name !== 'AbortError') error.hidden = false;
            });
        }
        function select() {
            reset();
            const selected = tracks.selectedOptions[0].dataset;
            page.querySelectorAll('[data-user-song]').forEach(card => {
                card.classList.toggle('preview-selected', card.dataset.userSong === selected.job);
            });
            playing = selected.video === '1' ? video : audio;
            video.hidden = playing !== video;
            playing.src = tracks.value;
            error.hidden = true;
            update();
        }
        for (const media of [audio, video]) {
            for (const event of ['loadedmetadata', 'durationchange', 'timeupdate', 'play', 'pause', 'ended']) {
                media.addEventListener(event, () => { if (playing === media) update(); });
            }
            media.addEventListener('error', () => { if (playing === media) error.hidden = false; });
        }
        tracks.addEventListener('change', () => { select(); play(); });
        toggle.addEventListener('click', () => playing.paused ? play() : playing.pause());
        position.addEventListener('input', () => { playing.currentTime = Number(position.value); update(); });
        panel.querySelectorAll('[data-jump]').forEach(button => button.addEventListener('click', () => {
            if (!duration()) return;
            playing.currentTime = Math.max(0, Math.min(duration(), playing.currentTime + Number(button.dataset.jump)));
            update();
        }));
        window.addEventListener('pagehide', () => playing.pause());
        select();
        return;
    }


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
