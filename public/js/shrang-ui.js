(function () {
    'use strict';
    const dialog = document.getElementById('sh-action-dialog');
    if (!dialog) return;
    const labels = JSON.parse(dialog.dataset.labels);
    const title = document.getElementById('sh-action-title');
    const message = document.getElementById('sh-action-message');
    const cancel = document.getElementById('sh-action-cancel');
    const confirmButton = document.getElementById('sh-action-confirm');
    const copyField = document.getElementById('sh-copy-field');
    const copyInput = document.getElementById('sh-copy-link');
    const submitters = new WeakMap();
    const approved = new WeakSet();
    const submitted = new WeakSet();
    let pending = null;
    let trigger = null;
    document.addEventListener('submit', function (event) {
        submitters.set(event.target, event.submitter);
    }, true);
    function close() {
        pending = null;
        dialog.close();
        copyInput.value = '';
        if (trigger && trigger.isConnected) trigger.focus();
        trigger = null;
    }
    function open(text, source, copy) {
        trigger = source || document.activeElement;
        title.textContent = copy ? labels.copy : labels.confirm;
        message.textContent = text;
        copyField.hidden = !copy;
        confirmButton.hidden = !!copy;
        cancel.textContent = copy ? labels.close : labels.cancel;
        dialog.showModal();
        if (copy) { copyInput.focus(); copyInput.select(); }
        else cancel.focus();
    }
    // Keep keyboard navigation inside the dialog, including at either edge.
    dialog.addEventListener('keydown', function (event) {
        if (event.key !== 'Tab') return;
        const controls = Array.from(dialog.querySelectorAll('button, input')).filter(function (control) {
            return !control.disabled && control.getClientRects().length;
        });
        const first = controls[0], last = controls[controls.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
    cancel.addEventListener('click', close);
    dialog.addEventListener('cancel', function (event) { event.preventDefault(); close(); });
    document.getElementById('sh-copy-select').addEventListener('click', function () {
        copyInput.focus(); copyInput.select();
    });
    confirmButton.addEventListener('click', function () {
        if (!pending) return;
        const action = pending;
        close();
        // Re-enter the SAME form handler, retaining native validation, method,
        // action, CSRF fields and the original submit button's name/value.
        approved.add(action.form);
        try { action.form.requestSubmit(action.submitter || undefined); }
        finally { approved.delete(action.form); }
    });
    window.ShrangDialog = {
        confirmForm: function (form, text) {
            if (submitted.has(form)) return false;
            if (approved.has(form)) {
                approved.delete(form);
                submitted.add(form);
                return true;
            }
            if (dialog.open || !form.reportValidity()) return false;
            pending = {form: form, submitter: submitters.get(form)};
            open(text, submitters.get(form) || document.activeElement, false);
            return false;
        },
        copyLink: function (url, source) {
            if (dialog.open) return;
            copyInput.value = url;
            open(labels.copy_manually, source, true);
        }
    };
    document.querySelectorAll('select[data-show-selected-label]').forEach(function (select, index) {
        const label = document.createElement('span');
        label.id = 'sh-selected-label-' + index;
        label.className = 'sh-selected-label';
        label.setAttribute('aria-live', 'polite');
        select.setAttribute('aria-describedby', [select.getAttribute('aria-describedby'), label.id].filter(Boolean).join(' '));
        const wrapper = select.closest('.sh-select-wrap') || select;
        wrapper.after(label);
        function update() { label.textContent = select.selectedOptions[0]?.textContent || ''; }
        select.addEventListener('change', update);
        update();
    });
})();
