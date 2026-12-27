(() => {
    document.querySelectorAll('[data-copy-player]').forEach(button => {
        const field = button.nextElementSibling;
        const label = button.textContent;
        let reset;
        button.onclick = async () => {
            clearTimeout(reset);
            button.textContent = label;
            try {
                await navigator.clipboard.writeText(button.dataset.copyPlayer);
                field.hidden = true;
                button.textContent = button.dataset.copied;
                reset = setTimeout(() => button.textContent = label, 2400);
            } catch {
                field.value = button.dataset.copyPlayer;
                field.hidden = false;
                field.focus();
                field.select();
                field.setSelectionRange(0, field.value.length);
            }
        };
    });

    const back = document.querySelector('[data-song-back]');
    const library = document.querySelector('.ws-library');
    if (!back && !library) return;
    function closePanel() {
        const dialog = document.querySelector('#sh-action-dialog[open]') || document.querySelector('dialog[open]');
        if (dialog) {
            if (dialog.id === 'sh-action-dialog') document.getElementById('sh-action-cancel').click();
            else dialog.close();
            return true;
        }
        if (document.querySelector('#audio-regeneration-dialog-backdrop:not([hidden])')) {
            window.studioCloseRegenerationDialog();
            return true;
        }
        const panel = document.querySelector('[data-change-panel]:not([hidden])') || document.querySelector('#fix-line details[open]');
        if (panel) {
            if (panel.matches('details')) panel.open = false;
            else panel.hidden = true;
            document.querySelectorAll('[data-change-card]').forEach(card => card.setAttribute('aria-expanded','false'));
            const improve = document.getElementById('ws-improve');
            if (improve) improve.open = false;
            history.replaceState(history.state, '', location.pathname + location.search);
            back?.scrollIntoView({block:'center'});
            return true;
        }
        const fix = document.querySelector('[data-fix-this]');
        if (fix) {
            fix.remove();
            return true;
        }
        const rename = document.querySelector('[data-song-rename]:not([hidden])');
        if (rename) {
            document.querySelector('[data-song-edit]')?.click();
            return true;
        }
        const details = document.querySelector('.ws-options details[open], .ws-menu[open], .public-song details[open]');
        if (details) {
            details.open = false;
            return true;
        }
        return false;
    }
    document.querySelectorAll('[data-panel-back]').forEach(button => button.onclick = closePanel);

    // Only duplicate the current GET, never a form submission.
    function guard() {
        if (!history.state?.songScreen) history.pushState({...history.state, songScreen:true}, '');
    }
    if (back) {
        guard();
        back.addEventListener('click', event => {
            if (!history.state?.songScreen || event.ctrlKey || event.metaKey || event.shiftKey) return;
            if (back.hasAttribute('data-reuse-back')) return;
            event.preventDefault();
            history.back();
        });
    } else {
        function syncLibrary() {
            if (library.querySelector('.ws-menu[open], dialog[open]')) guard();
            else if (history.state?.songScreen) history.back();
        }
        library.querySelectorAll('.ws-menu').forEach(menu => menu.addEventListener('toggle', syncLibrary));
        library.querySelectorAll('[data-watch]').forEach(tile => {
            const dialog = document.getElementById(tile.dataset.watch);
            tile.addEventListener('click', guard);
            dialog.addEventListener('close', syncLibrary);
        });
    }
    window.addEventListener('popstate', event => {
        if (event.state?.songScreen || event.state?.createScreen) return;
        if (closePanel()) {
            if (back || library?.querySelector('dialog[open], .ws-menu[open]')) guard();
        } else if (back) {
            location.replace(back.href);
        }
    });
})();
