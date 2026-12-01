(() => {
    'use strict';
    document.querySelectorAll('[data-password-reminder-dismiss]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            if (!window.fetch) return;
            event.preventDefault();
            const card = form.closest('[data-google-password-reminder]');
            const button = form.querySelector('button');
            const error = card.querySelector('[data-password-reminder-error]');
            if (button.disabled) return;
            button.disabled = true;
            error.hidden = true;
            try {
                const response = await fetch(form.action, {
                    method: 'POST', credentials: 'same-origin', redirect: 'error',
                    headers: { Accept: 'application/json' }, body: new FormData(form),
                });
                if (!response.ok || (await response.json()).dismissed !== true) throw new Error();
                card.remove();
            } catch (_) {
                button.disabled = false;
                error.hidden = false;
            }
        });
    });
})();
