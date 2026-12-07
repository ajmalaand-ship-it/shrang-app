(() => {
    const page = document.querySelector('[data-showcase]');
    if (!page) return;

    const status = page.querySelector('[data-showcase-status]');
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const scope = page.querySelector('[data-homepage-scope]');
    const order = page.querySelector('[data-showcase-order]');
    const audio = page.querySelector('[data-showcase-audio]');
    const preview = page.querySelector('[data-preview-panel]');
    let saving = false;
    let dragged = null;
    const savedKey = 'showcase-saved';
    if (sessionStorage.getItem(savedKey)) {
        sessionStorage.removeItem(savedKey);
        status.textContent = page.dataset.saved;
    }

    async function save(url, body, json = true, method = 'POST') {
        if (saving) return false;
        saving = true;
        status.textContent = '';
        try {
            const headers = {'Accept': 'application/json', 'X-CSRF-TOKEN': token};
            if (json) headers['Content-Type'] = 'application/json';
            const response = await fetch(url, {method, headers, body: json ? JSON.stringify(body) : body});
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.message || page.dataset.error);
            sessionStorage.setItem(savedKey, '1');
            location.reload();
            return true;
        } catch (error) {
            status.textContent = error instanceof TypeError ? page.dataset.error : error.message || page.dataset.error;
            saving = false;
            return false;
        }
    }

    function selectedSlot() {
        return page.querySelector('input[name="showcase-slot"]:checked')?.value;
    }

    function updatePicker() {
        page.querySelectorAll('[data-place]').forEach(button => {
            button.disabled = selectedSlot() === 'hero' && button.dataset.hero !== '1';
        });
    }

    function changeSlot(position, song) {
        const data = {scope: page.dataset.scope, hero: null, songs: [null, null, null, null], publish: song};
        page.querySelectorAll('[data-slot]').forEach(slot => {
            const key = slot.dataset.slot;
            const id = key === position ? song : slot.dataset.song || null;
            if (key === 'hero') data.hero = id;
            else data.songs[Number(key)] = key !== position && id === song ? null : id;
        });
        save(page.dataset.homepage, data);
    }

    async function reorder(row, target, after) {
        if (!row || !target || row === target || saving) return;
        const previous = Array.from(order.children);
        order.insertBefore(row, after ? target.nextElementSibling : target);
        const ids = Array.from(order.children, item => item.dataset.orderId);
        if (!await save(page.dataset.reorder, {order: ids}, true, 'PATCH')) order.append(...previous);
    }

    scope?.addEventListener('change', () => scope.form.submit());
    page.addEventListener('change', event => {
        if (event.target.name === 'showcase-slot') updatePicker();
    });
    page.addEventListener('submit', event => {
        if (!event.target.matches('[data-autosave]')) return;
        event.preventDefault();
        save(event.target.action, new URLSearchParams(new FormData(event.target)), false);
    });
    page.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.dataset.preview) {
            audio.src = button.dataset.preview;
            page.querySelector('[data-playing-title]').textContent = button.dataset.previewTitle;
            preview.hidden = false;
            audio.play().catch(() => {});
        } else if (button.hasAttribute('data-preview-close')) {
            audio.pause();
            audio.removeAttribute('src');
            audio.load();
            preview.hidden = true;
        } else if (button.dataset.place) {
            changeSlot(selectedSlot(), button.dataset.place);
        } else if (button.dataset.clearSlot !== undefined) {
            changeSlot(button.dataset.clearSlot, null);
        } else if (button.dataset.move) {
            const row = button.closest('[data-order-id]');
            const down = button.dataset.move === 'down';
            reorder(row, down ? row.nextElementSibling : row.previousElementSibling, down);
        }
    });
    order?.addEventListener('dragstart', event => {
        dragged = event.target.closest('[data-order-id]');
        if (dragged) event.dataTransfer.setData('text/plain', dragged.dataset.orderId);
    });
    order?.addEventListener('dragover', event => {
        if (dragged && event.target.closest('[data-order-id]')) event.preventDefault();
    });
    order?.addEventListener('drop', event => {
        const target = event.target.closest('[data-order-id]');
        if (!dragged || !target) return;
        event.preventDefault();
        const rect = target.getBoundingClientRect();
        reorder(dragged, target, event.clientY > rect.top + rect.height / 2);
        dragged = null;
    });
    order?.addEventListener('dragend', () => { dragged = null; });

    updatePicker();
})();
