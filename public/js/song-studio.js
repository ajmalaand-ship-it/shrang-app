(() => {
    const root = document.querySelector('[data-song-page]');
    if (!root) return;

    const player = root.querySelector('[data-song-player]');
    const media = player ? [...player.querySelectorAll('audio, video')] : [];
    const format = value => {
        const seconds = Math.floor(Number.isFinite(value) ? value : 0);
        return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
    };

    player?.querySelectorAll('[data-media-tab]').forEach(button => {
        button.addEventListener('click', () => {
            if (button.getAttribute('aria-pressed') === 'true') return;
            const tab = button.dataset.mediaTab;
            media.forEach(item => item.pause());
            player.querySelectorAll('[data-media-tab]').forEach(item => item.setAttribute('aria-pressed', String(item === button)));
            player.querySelectorAll('[data-media-panel]').forEach(panel => { panel.hidden = panel.dataset.mediaPanel !== tab; });
            root.querySelectorAll('[data-song-action]').forEach(action => { action.hidden = tab !== 'song'; });
        });
    });

    root.querySelectorAll('[data-media-controls]').forEach(controls => {
        const item = document.getElementById(controls.dataset.mediaControls);
        const seek = controls.querySelector('[data-seek]');
        const current = controls.querySelector('[data-current-time]');
        const total = controls.querySelector('[data-total-time]');
        const play = controls.querySelector('[data-play]');
        const frame = controls.closest('[data-reel-frame]');
        let hideTimer;
        const showControls = () => {
            if (!frame) return;
            clearTimeout(hideTimer);
            frame.classList.remove('reel-controls-hidden');
            if (!item.paused && !seek.matches(':active')) {
                hideTimer = setTimeout(() => frame.classList.add('reel-controls-hidden'), 2000);
            }
        };
        const renderTime = () => {
            const duration = Number.isFinite(item.duration) ? item.duration : 0;
            seek.disabled = duration === 0;
            seek.max = duration;
            seek.value = item.currentTime;
            current.textContent = format(item.currentTime);
            total.textContent = format(duration);
        };
        const renderPlay = () => {
            play.setAttribute('aria-label', item.paused ? play.dataset.playLabel : play.dataset.pauseLabel);
            play.querySelector('[data-play-icon]').toggleAttribute('hidden', !item.paused);
            play.querySelector('[data-pause-icon]').toggleAttribute('hidden', item.paused);
            showControls();
        };
        const seekTo = time => {
            if (!seek.disabled) {
                item.currentTime = Math.min(item.duration, Math.max(0, time));
                renderTime();
            }
        };
        play.addEventListener('click', () => item.paused ? item.play().catch(renderPlay) : item.pause());
        seek.addEventListener('input', () => seekTo(Number(seek.value)));
        seek.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) return;
            event.preventDefault();
            seekTo(item.currentTime + (['ArrowRight', 'ArrowUp'].includes(event.key) ? 5 : -5));
        });
        controls.querySelectorAll('[data-skip]').forEach(button => {
            button.addEventListener('click', () => seekTo(item.currentTime + Number(button.dataset.skip)));
        });
        ['timeupdate', 'durationchange', 'loadedmetadata'].forEach(event => item.addEventListener(event, renderTime));
        ['play', 'pause', 'ended'].forEach(event => item.addEventListener(event, renderPlay));
        item.addEventListener('play', () => {
            media.filter(other => other !== item).forEach(other => other.pause());
        });
        renderTime();
        renderPlay();

        if (!frame) return;
        ['pointermove', 'focusin', 'pointerup', 'keydown'].forEach(event => frame.addEventListener(event, showControls));
        item.addEventListener('click', showControls);
        document.addEventListener('keydown', () => {
            if (!item.closest('[hidden]')) showControls();
        });
        const fullscreen = controls.querySelector('[data-fullscreen]');
        if (!document.fullscreenEnabled && !item.webkitEnterFullscreen) return;
        fullscreen.hidden = false;
        const enterLabel = fullscreen.getAttribute('aria-label');
        document.addEventListener('fullscreenchange', () => {
            fullscreen.setAttribute('aria-label', document.fullscreenElement === frame ? fullscreen.dataset.exitLabel : enterLabel);
            showControls();
        });
        fullscreen.addEventListener('click', async () => {
            try {
                if (document.fullscreenElement === frame) await document.exitFullscreen();
                else if (item.webkitEnterFullscreen && item.webkitSupportsFullscreen) item.webkitEnterFullscreen();
                else if (document.fullscreenEnabled) await frame.requestFullscreen();
            } catch {
                showControls();
            }
        });
    });

    const panels = [...root.querySelectorAll('[data-change-panel]')];
    const cards = [...root.querySelectorAll('[data-change-card]')];
    const builder = root.querySelector('#studio-reel-creation');
    builder?.querySelector('[data-close-reel]').addEventListener('click', () => builder.close());
    builder?.addEventListener('close', () => {
        builder.hidden = true;
        builder.querySelectorAll('video').forEach(video => video.pause());
        root.querySelector('[data-change-card="studio-reel-creation"]')?.setAttribute('aria-expanded', 'false');
        if (location.hash === '#studio-reel-creation') history.replaceState(null, '', location.pathname + location.search);
    });
    function openChangePanel(id) {
        panels.forEach(panel => { panel.hidden = panel.id !== id; });
        if (builder && !builder.hidden && !builder.open) {
            builder.showModal();
            builder.scrollTop = 0;
        }
        cards.forEach(card => card.setAttribute('aria-expanded', String(card.dataset.changeCard === id)));
    }

    cards.forEach(card => card.addEventListener('click', () => {
        const id = card.dataset.changeCard;
        const opened = card.getAttribute('aria-expanded') === 'true';
        openChangePanel(opened ? null : id);
    }));
    root.querySelectorAll('[data-open-reel]').forEach(link => link.addEventListener('click', event => {
        event.preventDefault();
        openChangePanel('studio-reel-creation');
    }));
    root.querySelector('[data-open-cover]')?.addEventListener('click', () => openChangePanel('studio-cover'));
    const linkedPanel = panels.find(panel => '#' + panel.id === location.hash);
    const visiblePanel = panels.find(panel => !panel.hidden);
    openChangePanel((visiblePanel || linkedPanel)?.id);

    const rename = root.querySelector('[data-song-rename]');
    root.querySelector('[data-song-edit]')?.addEventListener('click', event => {
        rename.hidden = !rename.hidden;
        event.currentTarget.setAttribute('aria-expanded', String(!rename.hidden));
        if (!rename.hidden) rename.querySelector('input[name="title"]').focus();
    });

    async function copyText(text) {
        try {
            await navigator.clipboard.writeText(text);
            return true;
        } catch {
            const field = document.createElement('textarea');
            const focused = document.activeElement;
            field.value = text;
            field.setAttribute('readonly', '');
            field.style.position = 'fixed';
            field.style.opacity = '0';
            document.body.append(field);
            field.select();
            try {
                return document.execCommand('copy');
            } catch {
                return false;
            } finally {
                field.remove();
                focused?.focus();
            }
        }
    }

    root.querySelector('[data-copy-lyrics]')?.addEventListener('click', async () => {
        if (await copyText(root.querySelector('[data-song-lyrics]').textContent.trim())) {
            root.querySelector('[data-lyrics-copied]').hidden = false;
        }
    });
    root.querySelector('[data-copy-caption]')?.addEventListener('click', async event => {
        const button = event.currentTarget;
        const caption = [...root.querySelector('[data-studio-caption]').children]
            .map(line => line.textContent.trim()).join('\n');
        if (await copyText(caption)) {
            button.textContent = button.dataset.copiedLabel;
            root.querySelector('[data-caption-status]').textContent = button.dataset.copiedLabel;
        }
    });

    root.querySelector('[data-copy-player]')?.addEventListener('click', async ({currentTarget: button}) => {
        if (await copyText(button.dataset.copyPlayer)) button.textContent = button.dataset.copied;
    });

    const send = root.querySelector('[data-send-file]');
    if (send) {
        const notice = root.querySelector('[data-send-error]');
        const filesSupported = file => {
            try { return navigator.canShare({files: [file]}); } catch { return false; }
        };
        const shareAvailable = navigator.share && navigator.canShare && typeof File === 'function'
            && filesSupported(new File(['test'], send.dataset.filename, {type: send.dataset.mime}));
        if (!shareAvailable) {
            if (send.hasAttribute('data-send-fallback')) send.addEventListener('click', () => { notice.hidden = false; });
            return;
        }

        let file;
        const share = async () => {
            try {
                await navigator.share({files: [file]});
            } catch (error) {
                if (error.name !== 'AbortError') root.querySelector('[data-send-error]').hidden = false;
            }
        };
        send.hidden = false;
        send.addEventListener('click', async () => {
            const notice = root.querySelector('[data-send-error]');
            notice.hidden = true;
            if (file) {
                await share();
                return;
            }
            send.disabled = true;
            try {
                const response = await fetch(send.dataset.sendFile, {credentials: 'same-origin'});
                if (!response.ok) throw new Error();
                file = new File([await response.blob()], send.dataset.filename, {type: send.dataset.mime});
                if (!filesSupported(file)) {
                    send.hidden = !send.hasAttribute('data-send-fallback');
                    notice.hidden = false;
                    return;
                }
                // The file fetch may outlast the first tap's permission to open the native sheet.
                if (navigator.userActivation?.isActive !== false) await share();
                else send.textContent = send.dataset.readyLabel;
            } catch {
                notice.hidden = false;
            } finally {
                send.disabled = false;
            }
        });
    }
})();
