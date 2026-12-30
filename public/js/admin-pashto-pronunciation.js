(() => {
    const page = document.querySelector('[data-pronunciation-url]');
    if (!page) return;

    const tabs = [...page.querySelectorAll('[data-pashto-tab]')];
    const index = new URL(page.dataset.pronunciationUrl);
    let dictionaryQuery = location.search;
    let busy = false;
    let nextLetter = 100;
    const recent = '.recent-changes';

    function activeTab() {
        const hash = location.hash.slice(1);
        if (hash === 'word-editor' || (!hash && new URL(location.href).searchParams.has('correct'))) return 'dictionary';
        if (!hash && new URL(location.href).searchParams.has('source')) return 'dictionary';
        return tabs.some(tab => tab.dataset.pashtoTab === hash) ? hash : 'where-it-runs';
    }

    function showReplacements(row) {
        const action = row.querySelector('[name=action]').value;
        const dialect = row.querySelector('[data-dialect]');
        if (dialect) dialect.hidden = action !== 'preset';
        const field = row.querySelector('[name=eastern]');
        if (dialect) field.closest('label').querySelector('span').hidden = action !== 'preset';
        (field.closest('label') || field).hidden = ['silent', 'remove', 'zabar', 'long', 'initial_o'].includes(action);
    }

    function showTab() {
        page.querySelectorAll('#pashto-sound-rows [data-letter-row]').forEach(showReplacements);
        const active = activeTab();
        const filter = new URL(location.href).searchParams.get('source');
        const current = active === 'dictionary' && filter === 'waiting' ? filter : active;
        page.querySelector('.report-picker select').value = current;
        tabs.forEach(tab => {
            const selected = tab.dataset.pashtoTab === current;
            if (selected) tab.setAttribute('aria-current', 'page');
            else tab.removeAttribute('aria-current');
        });
        page.querySelectorAll('[data-pashto-panel]').forEach(panel => {
            panel.hidden = panel.dataset.pashtoPanel !== active;
        });
    }

    function notify(target, message, type) {
        let area = target.querySelector(':scope > [data-feedback]');
        if (!area) {
            area = document.createElement('div');
            area.dataset.feedback = '';
            area.setAttribute('aria-live', 'polite');
            target.append(area);
        }
        area.replaceChildren();
        if (type !== 'danger') {
            const saved = document.createElement('p');
            saved.className = 'sh-notice sh-notice--success';
            saved.textContent = 'Saved';
            area.append(saved);
        }
        if (message && (type !== 'success' || message !== 'Saved')) {
            const detail = document.createElement('p');
            detail.className = 'sh-notice sh-notice--' + type;
            detail.textContent = message;
            area.append(detail);
        }
    }

    function wordRow(word, root = page) {
        return [...root.querySelectorAll('[data-word-row]')].find(row => row.dataset.wordRow === word);
    }

    function placeEditor(focus = false) {
        const editor = page.querySelector('#word-editor');
        const row = wordRow(editor.dataset.editWord);
        if (row) {
            const insert = row.parentNode.insertRow(row.sectionRowIndex + 1);
            const cell = insert.insertCell();
            cell.colSpan = row.cells.length;
            cell.append(editor);
        }
        if (focus) editor.querySelector('[name=marked]')?.focus({preventScroll: true});
    }

    function replaceFrom(document, selector) {
        const old = page.querySelector(selector);
        const fresh = document.querySelector(selector);
        if (!old || !fresh) throw new Error('The updated section could not be loaded.');
        old.replaceWith(fresh);
        return fresh;
    }

    async function fetchPage(url) {
        const response = await fetch(url, {headers: {'Accept': 'text/html'}});
        if (!response.ok || response.redirected) throw new Error('The updated section could not be loaded.');
        return new DOMParser().parseFromString(await response.text(), 'text/html');
    }

    function keepScroll(change) {
        const y = window.scrollY;
        const x = window.scrollX;
        change();
        window.scrollTo({top: y, left: x, behavior: 'instant'});
    }

    async function loadDictionary(url, navigate, focus = false) {
        const document = await fetchPage(url);
        keepScroll(() => {
            replaceFrom(document, '#dictionary');
            if (navigate) {
                url.hash = 'dictionary';
                history.pushState(null, '', url);
            }
            dictionaryQuery = url.search;
            placeEditor(focus);
            showTab();
        });
        return document;
    }

    async function navigateDictionary(url, focus) {
        if (busy) return;
        busy = true;
        try {
            await loadDictionary(url, true, focus);
        } catch (error) {
            notify(page.querySelector('#dictionary'), error.message, 'danger');
        } finally {
            busy = false;
        }
    }

    async function send(form, submitter, fields = null, endpoint = null) {
        let body;
        if (fields || !form.matches('[data-sounds]')) {
            body = new URLSearchParams(fields ?? new FormData(form, submitter ?? undefined));
        } else {
            const reset = submitter?.value === 'reset';
            const rows = reset ? [] : [...form.querySelectorAll('[data-letter-row]')]
                .sort((a,b) => Number(a.dataset.letterRow) - Number(b.dataset.letterRow))
                .map(row =>
                Object.fromEntries(Array.from(row.querySelectorAll('[name]'), el =>
                    [el.name, el.type === 'checkbox' ? el.checked : el.value.trim()])));
            body = new URLSearchParams({revision: form.elements.revision.value, rows: JSON.stringify(rows), action: reset ? 'reset' : 'save'});
        }
        const response = await fetch(endpoint ?? form.getAttribute('action'), {
            method: 'POST',
            body,
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': form.elements._token.value,
            },
        });
        const html = response.ok && form.closest('#check');
        if (html && !response.redirected) {
            return new DOMParser().parseFromString(await response.text(), 'text/html');
        }
        const result = await response.json().catch(() => ({}));
        if (!response.ok || !result.card || response.redirected) {
            if (result.errors?.existing_word?.[0]) {
                const error = new Error(result.errors.word[0]);
                error.existingWord = result.errors.existing_word[0];
                error.folder = result.errors.existing_source?.[0] ?? 'admin';
                throw error;
            }
            const reason = Object.values(result.errors ?? {}).flat().join(' ');
            throw new Error(reason || result.message || 'The action could not be saved. Try reloading the page.');
        }
        return result;
    }

    async function mutate(form, submitter, options = {}) {
        if (busy) {
            options.restore?.();
            notify(options.target ?? form, 'Wait for the current save to finish, then try again.', 'danger');
            return;
        }
        busy = true;
        const card = form.closest('section');
        let saved = false;
        try {
            const result = await send(form, submitter, options.fields);
            saved = result.nodeType !== 9;
            if (result.nodeType === 9) {
                keepScroll(() => replaceFrom(result, '#check'));
                showTab();
                return;
            }
            if (result.card === 'dictionary') {
                const url = new URL(location.href);
                const next = options.nextWord;
                if (next) url.searchParams.set('correct', next);
                else url.searchParams.delete('correct');
                const updated = await loadDictionary(url, false, !!next);
                url.hash = 'dictionary';
                history.replaceState(null, '', url);
                const target = wordRow(result.word)?.lastElementChild ?? wordRow(options.noticeWord)?.lastElementChild ?? page.querySelector('#word-editor');
                notify(target, result.message, result.type);
                if (!next && options.waitingPosition !== undefined) {
                    page.querySelectorAll('#dictionary [data-correct-word]')[options.waitingPosition]?.focus({preventScroll: true});
                }
                replaceFrom(updated, recent);
                showTab();
            } else if (options.local) {
                options.afterLocal?.(result);
                const updated = await fetchPage(location.href);
                replaceFrom(updated, recent);
                showTab();
                notify(options.target ?? form, result.message, result.type);
            } else {
                const updated = await fetchPage(location.href);
                let target;
                keepScroll(() => {
                    const rule = form.closest('[data-rule-id]');
                    const ruleId = result.item ?? rule?.dataset.ruleId;
                    const selector = ruleId ? '[data-rule-id="' + CSS.escape(ruleId) + '"]' : null;
                    if (form.matches('[data-sounds]')) {
                        target = replaceFrom(updated, '[data-sounds]');
                        page.querySelector('[data-try-it] [data-result]').hidden = true;
                    } else if (form.closest('[data-heh-exceptions]')) {
                        target = replaceFrom(updated, '[data-heh-exceptions]');
                        const ending = '[data-rule-id="spoken-ending"]';
                        const editor = page.querySelector(ending + ' textarea[name=text]');
                        const fresh = updated.querySelector(ending + ' textarea[name=text]');
                        if (editor && fresh && editor.value === editor.defaultValue && !editor.closest('details').open) {
                            editor.value = editor.defaultValue = fresh.value;
                        }
                    } else if (rule && form.elements._method?.value !== 'DELETE') {
                        target = replaceFrom(updated, selector);
                    } else {
                        const section = replaceFrom(updated, '#' + card.id);
                        target = selector ? section.querySelector(selector) ?? section : section;
                    }
                    replaceFrom(updated, recent);
                    showTab();
                });
                notify(target.querySelector('form') ?? target, result.message, result.type);
            }
        } catch (error) {
            if (!saved) options.restore?.();
            const target = form.isConnected ? options.target ?? form : page.querySelector('#' + card.id);
            notify(target, saved ? 'Saved. ' + error.message : error.message, 'danger');
            if (error.existingWord) {
                const url = new URL(index);
                url.searchParams.set('search', error.existingWord);
                url.searchParams.set('source', error.folder);
                const editable = !['review', 'blocked'].includes(error.folder);
                if (editable) url.searchParams.set('correct', error.existingWord);
                try {
                    await loadDictionary(url, true, editable);
                    notify(page.querySelector(editable ? '#word-editor' : '#dictionary'), error.message, 'danger');
                } catch {
                    location.assign(url);
                }
            }
        } finally {
            busy = false;
        }
    }

    const notes = document.createElement('div');
    notes.className = 'word-notes';
    notes.setAttribute('aria-live', 'polite');
    page.append(notes);

    function wordNote(text, duration = 3500) {
        notes.querySelectorAll('div:not(:has(button))').forEach(item => item.remove());
        const note = document.createElement('div');
        note.textContent = text;
        notes.append(note);
        setTimeout(() => note.remove(), duration);
        return note;
    }

    function selection() {
        const tools = page.querySelector('[data-word-tools]');
        if (!tools) return;
        const boxes = [...page.querySelectorAll('#dictionary [data-pick]')];
        const picked = boxes.filter(box => box.checked);
        const all = tools.querySelector('[data-pick-all]');
        all.indeterminate = picked.length > 0 && picked.length < boxes.length;
        all.checked = picked.length > 0 && picked.length === boxes.length;
        all.disabled = !boxes.length;
        tools.querySelectorAll('[data-bulk]').forEach(button => button.disabled = !picked.length);
        const save = tools.querySelector('[data-bulk="correct"]');
        if (save) save.hidden = !picked.length || [...picked].some(input => input.closest('tr').querySelector('[data-row-edit]').hidden);
    }

    function editRow(row, editing) {
        const editor = row.querySelector('[data-row-edit]');
        const marked = editor.querySelector('[data-marked]');
        const sing = editor.querySelector('[data-sing]');
        marked.value = row.querySelector('[data-vote]:checked')?.value ?? marked.defaultValue;
        sing.value = sing.defaultValue;
        const cell = editor.closest('td');
        cell.colSpan = editing ? row.cells.length - cell.cellIndex : 1;
        editor.hidden = !editing;
        row.querySelector('[data-reading]').hidden = editing;
        row.querySelector('[data-row-actions]').hidden = editing;
        if (editing) {
            marked.focus({preventScroll: true});
            editor.scrollIntoView({block: 'nearest', behavior: 'instant'});
        } else {
            row.querySelector('[data-correct-word]').focus({preventScroll: true});
        }
    }

    // Update totals separately. Never replace other rows with unsaved edits or selections.
    let refreshTimer, revision = 0;
    function refreshWordCounts() {
        const current = ++revision;
        const panel = page.querySelector('#dictionary');
        clearTimeout(refreshTimer);
        refreshTimer = setTimeout(async () => {
            try {
                const fresh = await fetchPage(new URL(dictionaryQuery, index));
                if (current !== revision || !panel.isConnected || busy) return;
                keepScroll(() => {
                    for (const selector of ['[data-word-filters]', '[data-word-pages]', recent]) replaceFrom(fresh, selector);
                    if (!panel.querySelector('[data-word-row]') && !notes.querySelector('button')) {
                        replaceFrom(fresh, '#dictionary .word-list');
                        selection();
                    }
                    showTab();
                });
            } catch (error) {
                if (panel.isConnected) wordNote(error.message);
            }
        }, 250);
    }

    function applyReading(row, result, filter) {
        if (!result) return;
        if (filter === 'waiting' || (['learned', 'suggest'].includes(filter) && result.source !== filter)) {
            row.remove();
            return;
        }
        row.dataset.source = result.source;
        row.dataset.revision = result.revision;
        row.querySelector('[data-reading]').textContent = result.marked;
        row.querySelector('[data-marked]').defaultValue = result.marked;
        row.querySelector('[data-sing]').defaultValue = result.sing_as ?? '';
        const sung = row.querySelector('[data-sung]');
        sung.hidden = !result.sing_as;
        sung.querySelector('bdi').textContent = result.sing_as ?? '';
        if (result.source === 'admin') {
            const badge = row.querySelector('.sh-badge');
            badge.className = 'sh-badge yours';
            badge.textContent = page.querySelector('[data-word-tools]').dataset.admin;
            row.querySelector('[data-more-word]').hidden = false;
            row.querySelectorAll('[data-row-actions] form').forEach(form => form.remove());
        }
        if (!row.querySelector('[data-row-edit]').hidden) editRow(row, false);
        row.classList.add('saved-word');
    }

    function undoNote(tools, token, restore, discard) {
        const note = wordNote(tools.dataset.removed + ' · ', 10000);
        const undo = document.createElement('button');
        undo.type = 'button';
        undo.className = 'sh-btn sh-btn--ghost';
        undo.textContent = tools.dataset.undoLabel;
        note.append(undo);
        const expire = setTimeout(() => {
            if (!undo.disabled) discard();
            if (tools.isConnected && !page.querySelector('#dictionary [data-word-row]')) refreshWordCounts();
        }, 10000);
        undo.onclick = async () => {
            if (busy) return;
            busy = undo.disabled = true;
            try {
                const result = await send(tools, null, {token}, tools.dataset.undo);
                clearTimeout(expire);
                note.remove();
                if (tools.isConnected) restore();
                else await loadDictionary(new URL(dictionaryQuery, index), false);
                selection();
                refreshWordCounts();
                wordNote(result.message);
            } catch (error) {
                wordNote(error.message);
            } finally {
                if (!note.isConnected) discard();
                busy = undo.disabled = false;
            }
        };
    }

    async function actOnWords(operation, rows, vote) {
        const tools = page.querySelector('[data-word-tools]');
        if (!tools || !rows.length) return;
        if (busy) {
            wordNote(tools.dataset.busy);
            return;
        }
        const fields = new URLSearchParams({operation});
        for (const [i, row] of rows.entries()) {
            const prefix = 'items[' + i + ']';
            fields.set(prefix + '[word]', row.dataset.wordRow);
            fields.set(prefix + '[revision]', row.dataset.revision);
            if (operation === 'correct') {
                fields.set(prefix + '[marked]', row.querySelector('[data-marked]').value);
                fields.set(prefix + '[sing_as]', row.querySelector('[data-sing]').value);
            } else if (operation === 'approve' && row.dataset.source === 'waiting') {
                const marked = vote ?? row.querySelector('[data-vote]:checked')?.value;
                if (!marked) {
                    row.querySelector('[data-vote]').focus();
                    wordNote(tools.dataset.choose);
                    return;
                }
                fields.set(prefix + '[marked]', marked);
            }
        }
        busy = true;
        // Keep the viewport anchored even if the last visible rows are removed.
        const panel = tools.closest('#dictionary');
        panel.style.minHeight = panel.offsetHeight + 'px';
        const slots = [];
        const discard = () => slots.forEach(([slot]) => slot.remove());
        const restore = () => keepScroll(() => slots.forEach(([slot, row]) => slot.replaceWith(row)));
        if (operation === 'remove' || operation === 'block') {
            keepScroll(() => rows.forEach(row => {
                const slot = document.createComment('word');
                slots.push([slot, row]);
                row.replaceWith(slot);
            }));
        }
        tools.setAttribute('aria-busy', 'true');
        rows.forEach(row => row.inert = true);
        try {
            const result = await send(tools, null, fields);
            if (!result.undo) discard();
            keepScroll(() => rows.forEach(row => {
                row.querySelector('[data-pick]').checked = false;
                applyReading(row, result.updates.find(item => item.word === row.dataset.wordRow), tools.dataset.source);
            }));
            if (result.undo) undoNote(tools, result.undo, restore, discard);
            else wordNote(result.message);
            refreshWordCounts();
        } catch (error) {
            restore();
            wordNote(error.message, 6500);
        } finally {
            busy = false;
            rows.forEach(row => row.inert = false);
            tools.removeAttribute('aria-busy');
            selection();
            if (operation === 'correct' && rows[0].isConnected && !rows[0].querySelector('[data-row-edit]').hidden) {
                rows[0].querySelector('[data-marked]').focus({preventScroll: true});
            }
        }
    }

    page.addEventListener('keydown', event => {
        const field = event.target.closest('[data-row-edit] input');
        if (!field || event.isComposing || !['Enter', 'Escape'].includes(event.key)) return;
        event.preventDefault();
        const row = field.closest('[data-word-row]');
        if (event.key === 'Escape') { editRow(row, false); selection(); }
        else actOnWords('correct', [row]);
    });

    page.addEventListener('change', event => {
        if (event.target.matches('[data-pick-all]')) {
            page.querySelectorAll('#dictionary [data-pick]').forEach(box => box.checked = event.target.checked);
        }
        if (event.target.matches('[data-pick], [data-pick-all]')) selection();
    });

    page.addEventListener('click', event => {
        if (event.target.matches('[data-more-meaning]')) {
            const form = event.target.form;
            const row = form.querySelector('[data-meaning]').cloneNode(true);
            const index = form.dataset.next++;
            for (const input of row.querySelectorAll('input')) {
                input.name = input.name.replace('[0]', '[' + index + ']');
                input.value = '';
            }
            row.querySelector('[data-remove-meaning]').hidden = false;
            form.querySelector('[data-meaning-actions]').before(row);
            row.querySelector('input').focus();
            return;
        }
        if (event.target.matches('[data-remove-meaning]')) {
            event.target.closest('[data-meaning]').remove();
            return;
        }
        const bulk = event.target.closest('[data-bulk]');
        if (bulk) {
            const rows = [...page.querySelectorAll('#dictionary [data-pick]:checked')].map(box => box.closest('[data-word-row]'));
            if (bulk.dataset.bulk === 'edit') {
                rows.slice().reverse().forEach(row => {
                    if (row.querySelector('[data-row-edit]').hidden) editRow(row, true);
                });
                selection();
                return;
            }
            actOnWords(bulk.dataset.bulk, rows);
            return;
        }
        const row = event.target.closest('[data-word-row]');
        const op = event.target.closest('[data-row-op]')?.dataset.rowOp;
        if (row && op) {
            if (op === 'cancel') { editRow(row, false); selection(); }
            else actOnWords(op, [row]);
            return;
        }
        const link = event.target.closest('a[href]');
        if (link && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            if (row && link.hasAttribute('data-correct-word')) {
                event.preventDefault();
                editRow(row, true);
                return;
            }
            const url = new URL(link.href);
            if (link.matches('[data-pashto-tab]')) {
                event.preventDefault();
                const tab = link.dataset.pashtoTab;
                if (tab === 'waiting') {
                    navigateDictionary(url, false);
                    return;
                }
                if (tab === 'dictionary' && url.searchParams.get('source') === 'waiting') {
                    url.search = '';
                    navigateDictionary(url, false);
                    return;
                }
                if (url.hash !== location.hash) history.pushState(null, '', url);
                showTab();
                return;
            }
            if (link.closest('#dictionary') && url.pathname === index.pathname) {
                event.preventDefault();
                navigateDictionary(url, link.hasAttribute('data-correct-word'));
                return;
            }
        }
        const button = event.target.closest('button');
        if (!button) return;
        if (button.id === 'pashto-cancel-new-rule') {
            const details = button.closest('details');
            button.form.reset();
            details.open = false;
            details.querySelector('summary').focus();
        } else if (button.hasAttribute('data-safe-letters')) {
            if (window.confirm('Are you sure?')) mutate(button.form, button);
        } else if (button.id === 'pashto-add-letter' || button.hasAttribute('data-add-letter')) {
            const rows = page.querySelector('#pashto-sound-rows');
            if (rows.querySelectorAll('[data-letter-row]').length >= 100) {
                notify(button.form, 'You can save up to 100 letter sounds.', 'danger');
                return;
            }
            const row = page.querySelector('#pashto-sound-template').content.cloneNode(true);
            const id = nextLetter++;
            row.querySelector('[data-letter-row]').dataset.letterRow = id;
            rows.append(row);
            showReplacements(rows.lastElementChild);
            rows.lastElementChild.querySelector('input[required]').focus();
        } else if (button.hasAttribute('data-remove-letter')) {
            const row = button.closest('[data-letter-row]');
            if (+row.dataset.letterRow >= 100) return row.remove();
            if (busy || !window.confirm('Remove this letter rule?')) return;
            const next = row.nextSibling, parent = row.parentNode, form = button.form;
            row.remove();
            mutate(form, null, {restore: () => parent.insertBefore(row, next)});
        }
    });

    function compareWords(target, text, other) {
        const words = other.match(/\S+/gu) || [];
        let index = 0;
        target.replaceChildren();
        for (const part of text.split(/(\s+)/u)) {
            if (!part.trim() || part === words[index++]) {
                target.append(part);
            } else {
                const mark = document.createElement('mark');
                mark.textContent = part;
                target.append(mark);
            }
        }
    }

    page.addEventListener('submit', async event => {
        const form = event.target;
        if (form.matches('[data-reading]')) return;
        event.preventDefault();
        if (form.matches('[data-word-tools]')) return;
        if (form.matches('[data-row-approve]')) {
            actOnWords('approve', [form.closest('[data-word-row]')], form.elements.marked?.value);
            return;
        }
        if (form.matches('[data-try-it]')) {
            const panel = form.querySelector('[data-result]');
            const button = form.querySelector('button:not([type=button])');
            panel.hidden = true;
            button.disabled = true;
            try {
                const result = await send(form);
                compareWords(form.querySelector('[data-output]'), result.text, result.four);
                compareWords(form.querySelector('[data-four-output]'), result.four, result.text);
                const list = form.querySelector('ol');
                list.replaceChildren();
                for (const [key, before, after] of result.changes) {
                    const item = document.createElement('li');
                    const label = page.querySelector('[data-cleanup="' + CSS.escape(key) + '"]')?.nextElementSibling.textContent;
                    item.textContent = (label || key) + ' · ⁧' + before + '⁩ → ⁧' + after + '⁩';
                    list.append(item);
                }
                if (!list.children.length) list.textContent = list.dataset.none;
                panel.hidden = false;
            } catch (error) {
                notify(form, error.message, 'danger');
            } finally {
                button.disabled = false;
            }
            return;
        }
        if (form.hasAttribute('data-dictionary-filter')) {
            const url = new URL(form.getAttribute('action'), location.href);
            url.search = new URLSearchParams(new FormData(form));
            navigateDictionary(url);
            return;
        }
        if (form.hasAttribute('data-confirm-word')) {
            if (!window.confirm(form.dataset.confirmWord)) return;
            form.elements.confirmed.value = '1';
        }
        const correct = form.closest('#word-editor')?.dataset.editWord;
        const row = correct ? wordRow(correct) : form.closest('[data-word-row]');
        const waiting = new URL(location.href).searchParams.get('source') === 'waiting';
        let next = row?.nextElementSibling;
        if (next && !next.hasAttribute('data-word-row')) next = next.nextElementSibling;
        const previous = row?.previousElementSibling;
        mutate(form, event.submitter, {
            nextWord: waiting && correct ? next?.dataset.wordRow : null,
            waitingPosition: waiting && correct && row ? [...row.parentNode.querySelectorAll('[data-word-row]')].indexOf(row) : undefined,
            noticeWord: next?.dataset.wordRow ?? previous?.dataset.wordRow,
        });
    });

    page.addEventListener('change', event => {
        if (event.target.matches('[data-sounds] select[name=action]')) {
            showReplacements(event.target.closest('[data-letter-row]'));
            return;
        }
        const toggle = event.target.closest('input[role="switch"]');
        if (!toggle) return;
        const restore = () => {
            toggle.checked = !toggle.checked;
            if (toggle.hasAttribute('data-rule-switch')) toggle.nextElementSibling.textContent = toggle.checked ? 'On' : 'Off';
        };
        if (toggle.hasAttribute('data-rule-switch')) {
            toggle.nextElementSibling.textContent = toggle.checked ? 'On' : 'Off';
            mutate(toggle.form, null, {local: true, restore});
        } else if (toggle.form.matches('[data-sounds]')) {
            const row = toggle.closest('[data-letter-row]');
            const label = toggle.nextElementSibling.querySelector('strong');
            const paint = () => label.textContent = toggle.checked ? 'On' : 'Off';
            paint();
            if (+row.dataset.letterRow >= 100) return;
            const form = toggle.form;
            mutate(form, null, {
                local:true, target:row,
                fields:{action:'toggle', singer:toggle.name, index:row.dataset.letterRow,
                    on: Number(toggle.checked), revision:form.elements.revision.value},
                afterLocal:result => {
                    form.elements.revision.value = result.revision;
                    page.querySelector('[data-try-it] [data-result]').hidden = true;
                },
                restore:() => {restore(); paint();}
            });
        } else {
            mutate(toggle.form, null, {target: toggle.closest('label'), local: true, restore});
        }
    });

    page.addEventListener('invalid', event => {
        if (event.target.closest('[data-letter-row]')) event.target.closest('details').open = true;
        if (event.target.form) notify(event.target.form, event.target.validationMessage, 'danger');
    }, true);

    const help = page.querySelector('#pashto-pronunciation-help');
    try {
        if (localStorage.getItem(help.dataset.storageKey) === 'closed') help.open = false;
        help.addEventListener('toggle', () => {
            try { localStorage.setItem(help.dataset.storageKey, help.open ? 'open' : 'closed'); } catch {}
        });
    } catch {}

    window.addEventListener('hashchange', showTab);
    window.addEventListener('popstate', () => {
        if (location.search !== dictionaryQuery) {
            loadDictionary(new URL(location.href), false).catch(() => {});
        }
        showTab();
    });
    if (!location.hash) history.replaceState(null, '', '#' + activeTab());
    placeEditor();
    showTab();
})();
