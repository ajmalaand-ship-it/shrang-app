(() => {
    const stylesheet = document.currentScript.dataset.fontStylesheet;
    const japanese = /[\p{Script=Hiragana}\p{Script=Katakana}]|日本語/u;
    const body = document.body;
    let queued = false;
    let loaded = false;

    const observer = new MutationObserver(() => {
        if (queued) return;
        queued = true;
        requestAnimationFrame(() => {
            queued = false;
            if (!loaded) check();
        });
    });

    function load() {
        if (loaded) return;
        loaded = true;
        observer.disconnect();
        body.removeEventListener('input', loadForInput);
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = stylesheet;
        document.head.append(link);
    }

    function check() {
        const japaneseText = japanese.test(body.innerText)
            || [...body.querySelectorAll('[lang|="ja"]')].some(element =>
                element.getClientRects().length && getComputedStyle(element).visibility === 'visible');
        if (japaneseText) load();
    }

    function loadForInput(event) {
        if (typeof event.target.value === 'string' && japanese.test(event.target.value)) load();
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
