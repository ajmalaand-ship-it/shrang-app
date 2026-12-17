(() => {
    const owner = document.querySelector('[data-credit-owner]')?.dataset.creditOwner;
    if (!owner || !document.querySelector('[data-another-song]')) return;
    let returning = false, timer, controller;
    async function refresh() {
        controller?.abort();
        controller = new AbortController();
        try {
            const response = await fetch(location.pathname, {
                credentials: 'same-origin', cache: 'no-store', signal: controller.signal
            });
            if (!response.ok || response.redirected) return;
            const next = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (next.querySelector('[data-credit-owner]')?.dataset.creditOwner !== owner) return;
            const card = document.querySelector('[data-another-song]');
            const updated = next.querySelector('[data-another-song]');
            if (!updated || !card) return;
            const balance = updated.dataset.available;
            if (card.innerHTML !== updated.innerHTML) {
                card.replaceWith(document.importNode(updated, true));
                document.dispatchEvent(new Event('shrang:offers-updated'));
            }
            const badge = '.sh-nav__credits-pill strong bdi';
            if (next.querySelector(badge) && document.querySelector(badge)) {
                document.querySelector(badge).textContent = next.querySelector(badge).textContent;
            }
            document.querySelectorAll('[data-spendable-balance]').forEach(el => el.dataset.spendableBalance = balance);
            if (next.querySelector('[data-reel-upgrade][data-paid="1"]')) {
                document.dispatchEvent(new CustomEvent('shrang:upgrade-ready', {detail:next}));
            }
            returning = false;
        } catch { /* Preserve the player and existing controls on a transient network failure. */ }
    }
    function schedule() {
        if (document.hidden || !returning) return;
        clearTimeout(timer);
        timer = setTimeout(refresh, 100);
    }
    document.addEventListener('click', event => {
        if (event.target.closest('[data-invite=result]')) returning = true;
    });
    window.addEventListener('blur', () => { returning = true; });
    window.addEventListener('focus', schedule);
    window.addEventListener('pageshow', event => { if (event.persisted) { returning = true; schedule(); } });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) returning = true;
        else schedule();
    });
    window.addEventListener('storage', event => {
        if (event.key === 'shrang.payment.confirmed') { returning = true; schedule(); }
    });
})();
