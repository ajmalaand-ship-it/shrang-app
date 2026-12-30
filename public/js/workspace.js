(() => {
    const all = (selector, root=document) => [...root.querySelectorAll(selector)];
    const audio = new Audio();
    let active;
    document.addEventListener('play', event => {
        if (event.target instanceof HTMLMediaElement && !event.target.muted) audio.pause();
    }, true);
    function sync() {
        if (!active) return;
        active.setAttribute('aria-pressed', String(!audio.paused));
        active.textContent = audio.paused ? '▶' : 'Ⅱ';
        active.setAttribute('aria-label', audio.paused ? active.dataset.play : active.dataset.pause);
    }
    for (const event of ['pause','play','ended']) audio.addEventListener(event,sync);
    for (const button of all('[data-row-play]')) {
        button.dataset.play = button.getAttribute('aria-label');
        button.onclick = async () => {
            document.querySelectorAll('audio,video:not([muted])').forEach(media=>media.pause());
            if (active !== button) {
                audio.pause();
                sync();
                active = button;
                audio.src = button.dataset.rowPlay;
            }
            if (audio.paused) {
                try { await audio.play(); }
                catch (error) {
                    if (error.name !== 'AbortError') button.closest('article').querySelector('.ws-title').click();
                }
            } else audio.pause();
        };
    }
    document.addEventListener('click',event => {
        for (const menu of all('.ws-menu[open]')) {
            if (!menu.contains(event.target) || event.target.closest('[data-song-edit]')) menu.open = false;
        }
    });
    for (const button of all('[data-watch]')) {
        const dialog = document.getElementById(button.dataset.watch);
        const video = dialog.querySelector('video');
        button.onclick = () => {
            all('audio, video').forEach(el=>el.pause());
            dialog.showModal();
            video.src = video.dataset.src;
            video.play().catch(()=>{});
        };
        if (button.hasAttribute('data-wide-watch') && location.hash === '#' + dialog.id) button.click();
        dialog.querySelector('[data-dismiss]').onclick = () => dialog.close();
        dialog.onclose = () => {
            video.pause();
            video.removeAttribute('src');
            video.load();
        };

    }
    const improve = document.getElementById('ws-improve');
    if (improve) {
        for (const details of all('.ws-options > details')) {
            details.addEventListener('toggle', () => {
                if (details.open) all('.ws-options > details').filter(d=>d!==details).forEach(d=>d.open=false);
            });
        }
        const words = document.querySelector('[data-song-lyrics]');
        const buttons = all('#fix-line [data-line]');
        if (location.hash==='#fix-line' || improve.querySelector('#fix-line [role=alert],#fix-line [role=status],#fix-line audio[data-from],#fix-line [data-from]')) improve.open=true;
        if (words && buttons.length) {
            const lines = words.textContent.split('\n');
            const lookup = [...buttons];
            words.replaceChildren();
            lines.forEach((line,index) => {
                if (index) words.append('\n');
                const i = lookup.findIndex(btn=>btn.textContent.trim()===line.trim());
                if (i<0) return words.append(line);
                const edit = lookup.splice(i,1)[0];
                const link = document.createElement('button');
                link.type='button';
                link.textContent=line;
                link.onclick=()=>{
                    document.querySelector('[data-fix-this]')?.remove();
                    const action = document.createElement('button');
                    action.type='button';
                    action.className='sh-btn sh-btn--ghost';
                    action.dataset.fixThis='';
                    action.textContent=words.dataset.fix;
                    link.after(action);
                    action.onclick=()=>{
                        action.remove();
                        improve.open=true;
                        if (edit.closest("[data-change-panel]").hidden) document.querySelector('[data-change-card="fix-line"]')?.click();
                        edit.click();
                        edit.scrollIntoView({block:'center'});
                    };
                };
                words.append(link);
            });
        }
    }
    const flow = document.querySelector('[data-compact] [data-reel-flow]');
    if (!flow) return;
    const tabs = all('[data-tier]',flow);
    const cards = all('[data-screen="1"] .studio-reel-option',flow);
    const grid=flow.querySelector('.studio-reel-style');
    let lastFree;
    function tier(premium,choose) {
        const selected = flow.querySelector('[name="template"]:checked');
        if (selected && !selected.closest('[data-premium]')) lastFree = selected;
        grid.classList.toggle('ws-paid',premium);
        for (const tab of tabs) tab.setAttribute('aria-pressed',String(premium===(tab.dataset.tier==='premium')));
        for (const card of cards) card.hidden = premium!==card.hasAttribute('data-premium');
        if (premium) document.querySelector('[data-video-tools]').hidden=true;
        if (choose) {
            const input = premium
                ? flow.querySelector('[data-premium] input:checked') || flow.querySelector('[data-premium] input')
                : lastFree || flow.querySelector('[value="full_picture"]') || flow.querySelector('[data-reel-template]:not([hidden]) input');
            input?.click();
        }
    }
    for (const tab of tabs) tab.onclick=()=>tier(tab.dataset.tier==='premium',true);
    const restore = () => tier(!!flow.querySelector('[data-premium] input:checked'),false);
    restore();
    new MutationObserver(()=>{ if (flow.dataset.step==='1') restore(); }).observe(flow,{attributes:true,attributeFilter:['data-step']});
    const reduce = matchMedia('(prefers-reduced-motion: reduce)');
    const visible = new Set();
    function update(card) {
        const inside = visible.has(card) && !document.hidden;
        card.classList.toggle('ws-moving',inside && !reduce.matches);
        const sample = card.querySelector('[data-sample]');
        if (!sample) return;
        if (inside && !sample.src) {
            sample.src = sample.dataset.sample;
            sample.preload='metadata';
        }
        if (inside && !reduce.matches) sample.play().catch(()=>{});
        else sample.pause();
    }
    const observer = new IntersectionObserver(entries=>{
        for (const entry of entries) {
            if (entry.isIntersecting) visible.add(entry.target);
            else visible.delete(entry.target);
            update(entry.target);
        }
    },{threshold:.05});
    cards.forEach(c=>observer.observe(c));
    reduce.addEventListener('change',()=>cards.forEach(update));
    document.addEventListener('visibilitychange',()=>cards.forEach(update));
})();
