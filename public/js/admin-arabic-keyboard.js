(() => {
    const page = document.querySelector('[data-pronunciation-url]');
    const keys = document.querySelector('#arabic-keys');
    const opener = document.querySelector('#ak-opener').content;
    const spacer = document.body.appendChild(document.createElement('div'));
    const fields = 'textarea,input:not([type]),input[type=text],input[type=search]';
    let active;
    let mode;

    function attach() {
        for (const field of page.querySelectorAll(fields)) {
            if (field.readOnly || field.closest('.ak-field')) continue;
            const wrapper = document.createElement('span');
            wrapper.className = 'ak-field';
            field.before(wrapper);
            wrapper.append(field, opener.cloneNode(true));
        }
        if (active && !active.isConnected) close();
    }

    function reveal() {
        if (!active) return;
        const top = keys.getBoundingClientRect().top;
        spacer.style.height = keys.offsetHeight + 'px';
        const box = active.getBoundingClientRect();
        if (box.bottom > top - 10 || box.top < 60) {
            window.scrollBy({top: box.top - Math.max(62, (top - box.height) / 2), behavior:'instant'});
        }
    }

    function close() {
        if (!active) return;
        active.blur();
        if (mode === null) active.removeAttribute('inputmode');
        else active.setAttribute('inputmode', mode);
        active.nextElementSibling.setAttribute('aria-expanded', 'false');
        active = null;
        keys.hidden = true;
        spacer.style.height = '0';
    }

    function open(field) {
        if (!field || field.disabled || field.readOnly || active === field) return;
        close();
        active = field;
        mode = field.getAttribute('inputmode');
        const start = field.selectionStart;
        const end = field.selectionEnd;
        field.blur();
        field.inputMode = 'none';
        field.nextElementSibling.setAttribute('aria-expanded', 'true');
        keys.hidden = false;
        field.focus({preventScroll:true});
        field.setSelectionRange(start, end);
        reveal();
    }

    // AJAX editors and new rule rows share the same panel and delegated listeners.
    attach();
    new MutationObserver(attach).observe(page, {childList:true, subtree:true});
    page.addEventListener('pointerdown', event => {
        if (event.target.closest('.ak-toggle')) event.preventDefault();
        else if (active && event.target.matches(fields)) open(event.target);
    }, true);
    page.addEventListener('focusin', event => {
        if (active && event.target.matches(fields)) open(event.target);
    });
    page.addEventListener('click', event => {
        const toggle = event.target.closest('.ak-toggle');
        if (toggle) {
            event.preventDefault();
            const field = toggle.previousElementSibling;
            if (field === active) close();
            else open(field);
        } else if (active && !event.target.closest('.ak-field')) close();
    }, true);
    keys.addEventListener('pointerdown', event => {
        if (event.target.closest('button')) event.preventDefault();
    });
    keys.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button || !active) return;
        if (button.hasAttribute('data-close')) return close();
        const value = button.dataset.key ?? '';
        let start = active.selectionStart;
        const end = active.selectionEnd;
        if (!value && start === end && start) {
            start -= Array.from(active.value.slice(0, start)).pop().length;
        }
        if (active.maxLength >= 0 && active.value.length + value.length - end + start > active.maxLength) return;
        active.focus({preventScroll:true});
        active.setRangeText(value, start, end, 'end');
        active.dispatchEvent(new Event('input', {bubbles:true}));
        reveal();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') close();
    });
    window.addEventListener('resize', reveal);
    window.visualViewport?.addEventListener('resize', reveal);
})();
