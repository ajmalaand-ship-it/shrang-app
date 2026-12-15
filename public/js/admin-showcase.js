(() => {
    const editor = document.querySelector('.home-editor');
    if (!editor) return;
    const find = selector => editor.querySelector(selector);
    const picks = find('[data-picks]');
    const shelf = find('[data-shelf]');
    const status = find('[role=status]');
    const scope = find('[name=homepage]').value;
    const limit = Number(editor.dataset.limit);
    const rows = new Map([...shelf.querySelectorAll('[data-id]')].map(row => [row.dataset.id, row]));
    const ids = () => [...picks.children].map(row => row.dataset.id);
    const select = list => list.forEach(id => picks.append(rows.get(id)));
    select(JSON.parse(editor.dataset.current));
    let saved = JSON.stringify(ids());
    let matches = null;
    let saving = false;
    const dirty = () => JSON.stringify(ids()) !== saved;

    function render() {
        let available = 0;
        for (const [id, row] of rows) {
            const selected = row.parentNode === picks;
            row.hidden = !selected && matches !== null && !matches.has(id);
            if (!selected && !row.hidden) available++;
            row.querySelector('.pick-actions').hidden = !selected;
            const add = row.querySelector('[data-action=add]');
            add.hidden = selected;
            add.disabled = saving || picks.childElementCount >= limit;
            row.querySelector('[data-action=up]').disabled = saving || !row.previousElementSibling;
            row.querySelector('[data-action=down]').disabled = saving || !row.nextElementSibling;
            row.querySelector('[data-action=remove]').disabled = saving;
        }
        find('[data-empty]').hidden = available > 0;
        find('[data-count]').textContent = picks.childElementCount + ' / ' + limit;
        find('[data-save]').disabled = saving;
    }

    window.addEventListener('beforeunload', event => {
        if (!dirty() && !saving) return;
        event.preventDefault();
        event.returnValue = '';
    });
    editor.addEventListener('click', event => {
        const button = event.target.closest('[data-action]');
        if (!button || saving) return;
        const row = button.closest('[data-id]');
        switch (button.dataset.action) {
            case 'add': picks.append(row); break;
            case 'remove': {
                const ordered = [...rows.values()];
                const next = ordered.slice(ordered.indexOf(row) + 1).find(item => item.parentNode === shelf);
                shelf.insertBefore(row, next ?? find('[data-empty]'));
                break;
            }
            case 'up': row.previousElementSibling.before(row); break;
            case 'down': row.nextElementSibling.after(row); break;
        }
        status.textContent = dirty() ? editor.dataset.pending : '';
        render();
    });

    let search;
    let timer;
    find('input[type=search]').addEventListener('input', event => {
        clearTimeout(timer);
        search?.abort();
        const term = event.target.value.trim();
        if (!term) {
            matches = null;
            render();
            return;
        }
        timer = setTimeout(async () => {
            search = new AbortController();
            try {
                const url = new URL(location.href);
                url.searchParams.set('search', term);
                const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: search.signal});
                if (!response.ok) throw new Error();
                matches = new Set((await response.json()).ids);
                render();
            } catch (error) {
                if (error.name !== 'AbortError') status.textContent = editor.dataset.searchError;
            }
        }, 200);
    });

    find('[data-save]').addEventListener('click', async () => {
        saving = true;
        render();
        try {
            const response = await fetch(editor.dataset.homepage, {
                method: 'POST',
                headers: {'Content-Type': 'application/json', Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
                body: JSON.stringify({scope, songs: ids()}),
            });
            const result = await response.json();
            if (!response.ok) {
                status.textContent = result.errors?.songs?.[0] || editor.dataset.error;
                return;
            }
            if (!picks.childElementCount) select(result.current);
            saved = JSON.stringify(ids());
            status.textContent = editor.dataset.saved;
        } catch {
            status.textContent = editor.dataset.error;
        } finally {
            saving = false;
            render();
        }
    });
    render();
})();
