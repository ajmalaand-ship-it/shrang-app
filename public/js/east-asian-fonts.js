(() => {
    const script = document.currentScript;
    const body = document.body;
    const pending = new Map([
        ['ja', {url: script.dataset.jaStylesheet, text: /[\p{Script=Hiragana}\p{Script=Katakana}]|日本語/u}],
        ['ko', {url: script.dataset.koStylesheet, text: /\p{Script=Hangul}/u}],
    ].filter(([, font]) => font.url));
    if (!pending.size) return;

    let queued = false;
    const observer = new MutationObserver(() => {
        if (queued) return;
        queued = true;
        requestAnimationFrame(() => {
            queued = false;
            if (pending.size) check();
        });
    });

    function load(locale, font) {
        pending.delete(locale);
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = font.url;
        document.head.append(link);
        if (!pending.size) {
            observer.disconnect();
            body.removeEventListener('input', loadForInput);
        }
    }

    function check() {
        const labels = script.hasAttribute('data-label-fonts');
        const text = labels ? body.innerText.replace(/日本語|한국어/gu, '') : body.innerText;
        for (const [locale, font] of pending) {
            const tagged = [...body.querySelectorAll('[lang|="' + locale + '"]')].some(element =>
                element.innerText?.trim() && !(labels && element.matches('.home-lang bdi')
                    && ['日本語', '한국어'].includes(element.innerText.trim())) && element.getClientRects().length
                && getComputedStyle(element).visibility === 'visible');
            if (font.text.test(text) || tagged) load(locale, font);
        }
    }

    function loadForInput(event) {
        const value = event.target.value;
        if (typeof value !== 'string') return;
        for (const [locale, font] of pending) {
            if (font.text.test(value)) load(locale, font);
        }
    }

    observer.observe(body, {
        subtree: true,
        childList: true,
        characterData: true,
        attributes: true,
        attributeFilter: ['class', 'hidden', 'lang', 'open', 'style'],
    });
    body.addEventListener('input', loadForInput);
    check();
})();
