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
        (field.closest('label') || field).hidden = ['silent', 'remove', 'zabar', 'long'].includes(action);
    }

    function showTab() {
        page.querySelectorAll('#pashto-sound-rows tr').forEach(showReplacements);
        const active = activeTab();
        const filter = new URL(location.href).searchParams.get('source');
        const current = active === 'dictionary' && ['suggest', 'waiting'].includes(filter) ? filter : active;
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

    async function send(form, submitter, fields = null) {
        let body = new URLSearchParams(fields ?? new FormData(form, submitter ?? undefined));
        if (form.matches('[data-sounds]')) {
            const reset = submitter?.value === 'reset';
            const rows = reset ? [] : Array.from(form.querySelectorAll('tbody tr'), row =>
                Object.fromEntries(Array.from(row.querySelectorAll('[name]'), el =>
                    [el.name, el.type === 'checkbox' ? el.checked : el.value.trim()])));
            body = new URLSearchParams({revision: form.elements.revision.value, rows: JSON.stringify(rows), action: reset ? 'reset' : 'save'});
        }
        const response = await fetch(form.getAttribute('action'), {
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
                options.afterLocal?.();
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
                url.searchParams.set('correct', error.existingWord);
                url.hash = 'word-editor';
                const edit = document.createElement('a');
                edit.href = url;
                edit.className = 'sh-btn sh-btn--ghost';
                edit.dataset.correctWord = error.existingWord;
                edit.textContent = page.querySelector('#dictionary').dataset.editEntry;
                target.querySelector(':scope > [data-feedback]').append(edit);
            }
        } finally {
            busy = false;
        }
    }

    page.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (link && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            const url = new URL(link.href);
            if (link.matches('[data-pashto-tab]')) {
                event.preventDefault();
                const tab = link.dataset.pashtoTab;
                if (['waiting', 'suggest'].includes(tab)) {
                    navigateDictionary(url, false);
                    return;
                }
                if (tab === 'dictionary' && ['waiting', 'suggest'].includes(url.searchParams.get('source'))) {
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
        if (button.hasAttribute('data-cancel-guidance')) {
            const details = button.closest('details');
            details.open = false;
            details.querySelector('summary').focus();
        } else if (button.id === 'pashto-cancel-new-rule') {
            const details = button.closest('details');
            button.form.reset();
            details.open = false;
            details.querySelector('summary').focus();
        } else if (button.id === 'pashto-add-letter') {
            const rows = page.querySelector('#pashto-sound-rows');
            if (rows.rows.length >= 100) {
                notify(button.form, 'You can save up to 100 letter sounds.', 'danger');
                return;
            }
            const row = page.querySelector('#pashto-sound-template').content.cloneNode(true);
            const id = nextLetter++;
            row.querySelectorAll('[name]').forEach(field => {
                field.name = field.name.replace('__row__', id);
            });
            rows.append(row);
            showReplacements(rows.lastElementChild);
            rows.lastElementChild.querySelector('input[required]').focus();
        } else if (button.hasAttribute('data-remove-letter')) {
            const row = button.closest('tr');
            row.remove();
        }
    });

    page.addEventListener('submit', async event => {
        const form = event.target;
        event.preventDefault();
        if (form.matches('[data-try-it]')) {
            const panel = form.querySelector('[data-result]');
            const button = form.querySelector('button');
            panel.hidden = true;
            button.disabled = true;
            try {
                const result = await send(form);
                form.querySelector('[data-output]').textContent = result.text;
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
            showReplacements(event.target.closest('tr'));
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
            if (!toggle.form.reportValidity()) return restore();
            mutate(toggle.form, null, {restore});
        } else {
            mutate(toggle.form, null, {target: toggle.closest('label'), local: true, restore});
        }
    });

    page.addEventListener('invalid', event => {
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
