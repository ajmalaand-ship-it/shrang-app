(() => {
    const root = document.querySelector('.music-library');
    if (!root) return;
    const find = selector => root.querySelector(selector);
    const notice = find('.message');
    let timer, busy = false, polling;
    const say = (text, error = false) => {
        clearTimeout(timer);
        notice.setAttribute('role', error ? 'alert' : 'status');
        notice.textContent = text;
        timer = setTimeout(() => notice.textContent = '', error ? 6500 : 2400);
    };
    const showTab = () => {
        const tabs = find('.tabs'), active = tabs.querySelector('[aria-current]');
        if (active && tabs.scrollWidth > tabs.clientWidth) {
            const box = active.getBoundingClientRect(), list = tabs.getBoundingClientRect();
            tabs.scrollLeft += box.left - list.left - (list.width - box.width) / 2;
        }
    };
    history.replaceState(null,'',root.dataset.url);
    showTab();
    const schedule = () => {
        clearTimeout(polling);
        if (find('.tabs[data-pending]')) polling = setTimeout(poll, 4000);
    };

    // Keep open controls and playing audio on unchanged rows.
    async function refresh(saved = false) {
        if (!saved && (busy || document.hidden)) return;
        const response = await fetch(root.dataset.url, {cache:'no-store'});
        if (!response.ok) throw new Error(root.dataset.error);
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const fresh = page.querySelector('.music-library');
        if (!fresh) throw new Error(root.dataset.error);
        if (busy && !saved) return;
        if (fresh.dataset.url !== root.dataset.url) {
            // Moving the last unassigned recording removes its tab.
            root.dataset.url = fresh.dataset.url;
            history.replaceState(null,'',root.dataset.url);
            find('.report-desk').replaceWith(fresh.querySelector('.report-desk'));
            showTab();
            return;
        }
        const tabs = find('.tabs'), offset = tabs.scrollLeft;
        const incoming = fresh.querySelector('.tabs');
        tabs.toggleAttribute('data-pending',incoming.hasAttribute('data-pending'));
        if (tabs.innerHTML !== incoming.innerHTML) tabs.replaceChildren(...incoming.children);
        tabs.scrollLeft = offset;
        find('[data-summary]').textContent = fresh.querySelector('[data-summary]').textContent;
        find('[name=audience]').value = fresh.querySelector('[name=audience]').value;
        const list = find('[data-list]');
        const rows = new Map([...list.children].map(row => [row.dataset.id,row]));
        let next = list.firstElementChild;
        for (const row of [...fresh.querySelector('[data-list]').children]) {
            const old = rows.get(row.dataset.id);
            if (!old) {
                list.insertBefore(row,next);
                continue;
            }
            rows.delete(row.dataset.id);
            next = old.nextElementSibling;
            if (old.dataset.version === row.dataset.version) continue;
            row.querySelector('.more').open = old.querySelector('.more').open;
            const audio = old.querySelector('[data-music]');
            if (audio && row.querySelector('[data-music]')) row.querySelector('[data-music]').replaceWith(audio);
            old.replaceWith(row);
            if (audio) sync(audio);
        }
        for (const row of rows.values()) {
            row.querySelectorAll('audio').forEach(audio => audio.pause());
            row.remove();
        }
    }
    async function poll() {
        try { await refresh(); } catch { say(root.dataset.error,true); }
        finally { schedule(); }
    }
    schedule();

    function post(form, data, progress) {
        return new Promise((resolve,reject) => {
            const xhr = new XMLHttpRequest();
            xhr.open('POST',form.getAttribute('action'));
            xhr.setRequestHeader('Accept','application/json');
            xhr.responseType = 'json';
            xhr.timeout = 300000;
            if (progress) {
                progress.hidden = false;
                progress.value = 0;
                xhr.upload.onprogress = event => {
                    if (event.lengthComputable) progress.value = event.loaded * 100 / event.total;
                };
            }
            xhr.onload = () => {
                if (xhr.status === 200 && xhr.response?.saved) resolve();
                else reject(new Error(Object.values(xhr.response?.errors || {})[0]?.[0] || root.dataset.error));
            };
            xhr.onerror = xhr.ontimeout = xhr.onabort = () => reject(new Error(root.dataset.error));
            xhr.send(data);
        });
    }
    root.addEventListener('change', event => {
        const field = event.target;
        if (field.matches('[data-language]')) location.assign(field.value);
        if (!field.form?.matches('[data-auto]')) return;
        if (field.name === 'start') {
            const audio = field.closest('.row').querySelector('[data-music]');
            if (audio && field.validity.valid) audio.currentTime = Number(field.value);
        }
        field.form.requestSubmit();
    });
    root.addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.target;
        if (busy) return;
        const data = new FormData(form,event.submitter || undefined);
        if (form.dataset.confirm) {
            if (!window.ShrangDialog.confirmForm(form,form.dataset.confirm)) return;
            data.set('confirm','1');
        }
        if (form.elements.enabled) data.set('action',form.elements.enabled.checked ? 'on' : 'off');
        const progress = form.querySelector('progress');
        const controls = [...root.querySelectorAll('form :is(button,select,input):enabled, [data-language]')];
        busy = true;
        controls.forEach(control => control.disabled = true);
        try {
            await post(form,data,progress);
            if (progress) {
                form.reset();
                form.closest('details').open = false;
            }
            await refresh(true);
            say(root.dataset.saved);
        } catch (error) {
            if (!progress) form.reset();
            say(error.message || root.dataset.error,true);
        } finally {
            if (progress) progress.hidden = true;
            controls.forEach(control => control.disabled = false);
            busy = false;
            schedule();
        }
    });
    function sync(audio) {
        const row = audio.closest('.row');
        if (!row || !audio.matches('[data-music]')) return;
        const button = row.querySelector('.play');
        button.setAttribute('aria-pressed',String(!audio.paused));
        button.setAttribute('aria-label',(audio.paused ? button.dataset.play : button.dataset.pause)+' · '+row.querySelector('strong').textContent);
    }
    root.addEventListener('click', async event => {
        const button = event.target.closest('.play');
        if (!button) return;
        const audio = button.closest('.row').querySelector('[data-music]');
        if (!audio.paused) return audio.pause();
        audio.hidden = false;
        try { await audio.play(); } catch { say(root.dataset.error,true); }
    });
    root.addEventListener('play', event => {
        root.querySelectorAll('audio').forEach(player => { if (player !== event.target) player.pause(); });
        sync(event.target);
    },true);
    root.addEventListener('pause', event => sync(event.target),true);
    root.addEventListener('loadedmetadata', event => {
        const audio = event.target;
        if (!audio.matches('[data-music]')) return;
        const start = audio.closest('.row').querySelector('[name=start]');
        if (start && !start.parentElement.hidden) audio.currentTime = Number(start.value);
    },true);
})();
