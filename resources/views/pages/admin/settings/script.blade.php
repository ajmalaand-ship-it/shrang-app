<script>
(() => {
const settingsMenu = document.createElement("button");
settingsMenu.id = "settings-menu";
settingsMenu.className = "sh-btn sh-btn--ghost";
settingsMenu.textContent = "Menu";
settingsMenu.setAttribute("aria-expanded", "false");
settingsMenu.onclick = () => settingsMenu.setAttribute("aria-expanded", String(settingsMenu.getAttribute("aria-expanded") !== "true"));
document.querySelector(".admin-sidebar__logo").append(settingsMenu);
const settingsCopy = @js(collect(__('admin_settings'))->except(['groups', 'general', 'verification', 'help'])->all());
const desk = document.getElementById('settings-desk');
const picker = desk.querySelector('#group-picker');
const searchSettings = desk.querySelector('#find-setting');
const matchesBox = desk.querySelector('#matches');
const panels = [...desk.querySelectorAll('[data-panel]')];
const storageKey = 'shrang.admin.settings.group';
let activePanel, saving = false;
const baseline = new WeakMap();
const payload = form => new URLSearchParams(new FormData(form));
const changes = () => [...activePanel.querySelectorAll('[data-edit]')].filter(form => baseline.get(form) !== payload(form).toString());

function statusText(message) {
    activePanel.querySelector('[role=status]').textContent = message;
    activePanel.querySelector('.save-group button').disabled = saving || !changes().length;
}

// The shared dialog approves a form once. Use a fresh form for each decision.
function ask(message, proceed) {
    const form = document.querySelector('#settings-confirm').content.firstElementChild.cloneNode(true);
    desk.querySelector('form[data-decision]')?.remove();
    form.dataset.decision = '';
    form.dataset.confirmMessage = message;
    desk.append(form);
    form.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        event.preventDefault();
        form.remove();
        proceed();
    });
    form.requestSubmit();
}

function openGroup(key, opened = () => {}, discard = false) {
    const target = panels.find(panel => panel.dataset.panel === key) || panels[0];
    if (activePanel && activePanel !== target) {
        picker.value = activePanel.dataset.panel;
        if (saving) return;
        if (!discard && changes().length) {
            ask(settingsCopy.discard, () => openGroup(key, opened, true));
            return;
        }
        activePanel.querySelectorAll('[data-edit]').forEach(form => form.reset());
        statusText('');
    }
    activePanel = target;
    picker.value = target.dataset.panel;
    panels.forEach(panel => panel.hidden = panel !== target);
    desk.querySelectorAll('[data-group]').forEach(button => button.setAttribute('aria-current', String(button.dataset.group === picker.value)));
    try { localStorage.setItem(storageKey, picker.value); } catch {}
    opened();
}

// Keep the existing per-setting endpoints and their validation, audit and cache handling.
async function saveChanges(forms) {
    saving = desk.inert = true;
    statusText(settingsCopy.saving);
    let count = 0;
    try {
        for (const form of forms) {
            const body = payload(form);
            const response = await fetch(form.action, {method:'POST', body, headers:{Accept:'application/json'}});
            if (response.status === 422) {
                const data = await response.json();
                throw new Error(Object.values(data.errors).flat()[0], {cause:'validation'});
            }
            if (!response.ok || !response.redirected) throw new Error();
            const html = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (!html.querySelector('#settings-desk[data-success="1"]')) throw new Error();
            baseline.set(form, body.toString());
            for (const field of form.querySelectorAll('input')) {
                if (field.type === 'checkbox') field.defaultChecked = field.checked;
                else field.defaultValue = field.value;
            }
            count++;
            if (count === forms.length) {
                activePanel.innerHTML = html.getElementById(activePanel.id).innerHTML;
                remember(activePanel);
            }
        }
        statusText(settingsCopy.saved);
    } catch (error) {
        const reason = error.cause === 'validation' ? error.message : settingsCopy.failed;
        statusText((count ? settingsCopy.partial + ' ' : '') + reason);
    } finally {
        saving = desk.inert = false;
        activePanel.querySelector('.save-group button').disabled = !changes().length;
    }
}

function confirmChangedSettings() {
    const forms = changes();
    if (saving || !forms.length || !forms.every(item => item.reportValidity())) return;
    const labels = forms.filter(item => item.closest('.careful') || item.hasAttribute('data-confirm-change')).flatMap(item =>
        [...item.querySelectorAll('label[for]')].filter(({control}) =>
            control.type === 'checkbox' ? control.checked !== control.defaultChecked : control.value !== control.defaultValue
        ).map(label => label.textContent));
    if (labels.length) {
        ask(settingsCopy.confirm + ' ' + labels.join(', '), () => saveChanges(forms));
    } else {
        saveChanges(forms);
    }
}

function remember(root) {
    root.querySelectorAll('[data-edit]').forEach(form => baseline.set(form, payload(form).toString()));
}
remember(desk);
let lastGroup;
try { lastGroup = localStorage.getItem(storageKey); } catch {}
openGroup(lastGroup);
desk.querySelectorAll('[data-group]').forEach(button => button.onclick = () => openGroup(button.dataset.group));
picker.onchange = () => openGroup(picker.value);
desk.addEventListener('submit', event => {
    if (!event.target.matches('[data-edit], .save-group')) return;
    event.preventDefault();
    confirmChangedSettings();
});
desk.addEventListener('input', event => {
    if (event.target.closest('[data-edit]')) statusText(changes().length ? settingsCopy.dirty : '');
});
window.addEventListener('beforeunload', event => {
    if (saving || changes().length) {
        event.preventDefault();
        event.returnValue = '';
    }
});
searchSettings.oninput = () => {
    const term = searchSettings.value.trim().replaceAll('_', ' ').toLowerCase();
    matchesBox.replaceChildren();
    matchesBox.hidden = !term;
    if (!term) return;
    desk.querySelectorAll('.setting').forEach(row => {
        const label = row.querySelector('label[for]');
        const panel = row.closest('[data-panel]');
        const title = panel.querySelector('h2').textContent + ' · ' + label.textContent;
        if (!(title + ' ' + label.htmlFor.replaceAll('_',' ')).toLowerCase().includes(term)) return;
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = title;
        button.onclick = () => openGroup(panel.dataset.panel, () => {
            matchesBox.hidden = true;
            searchSettings.value = '';
            label.control.focus({preventScroll:true});
            row.scrollIntoView({block:'center'});
        });
        matchesBox.append(button);
    });
    if (!matchesBox.childElementCount) matchesBox.textContent = settingsCopy.empty;
};
searchSettings.onkeydown = event => {
    if (event.key === 'Enter') matchesBox.querySelector('button')?.click();
    if (event.key === 'ArrowDown') matchesBox.querySelector('button')?.focus();
};
document.addEventListener('click', event => {
    if (!event.target.closest('.finder')) matchesBox.hidden = true;
});
searchSettings.onfocus = searchSettings.oninput;
})();
</script>
