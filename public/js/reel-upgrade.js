(() => {
    const root = document.querySelector('[data-reel-upgrade]');
    const form = document.querySelector('[data-reel-flow]');
    if (!root || !form) return;

    const {key, paid, audio, video} = root.dataset;
    const panel = form.closest('[data-change-panel]');
    const find = selector => form.querySelector(selector);
    const offer = root.querySelector('[data-upgrade-dialog]');
    const fields = form.elements;
    let name = fields.reel_watermark_name;
    const lines = [fields.opening_line_1, fields.opening_line_2];
    const current = () => find('[name="template"]:checked')?.closest('label');
    const selected = () => fields.reel_watermark_choice?.value || 'brand';
    const summary = find('[data-summary]');
    const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)');
    const upload = panel.querySelector('[data-video-tools]');
    const videoCard = find('[data-video-card]');
    let step, draft;
    let uploading = !upload.hidden;

    function updateName() {
        const by = find('[data-by]');
        const text = name ? name.value.trim() : by.dataset.example;
        by.textContent = by.dataset.by.replace(':name', () => '\u2068' + (text || '…') + '\u2069');
        if (name) {
            const invalid = !text || /[<>]|:\/\/|www\.|(?:mailto|tel|https?|data|javascript):|[\p{L}\p{N}][.。．｡]\p{L}{2}/iu.test(text);
            name.setCustomValidity(invalid ? name.dataset.warning : '');
        }
    }

    let logo = find('[data-logo-field]');
    const logoImage = find('[data-mode="logo"] img');
    let savingLogo = false;
    function syncLogo() {
        if (!logo) return;
        const present = logoImage.hasAttribute('src');
        logo.hidden = selected() !== 'logo';
        logoImage.hidden = !present;
        find('[data-logo-pick] span').hidden = present;
        find('[data-logo-pick] span + span').hidden = !present;
        find('[data-logo-delete]').hidden = !present;
        find('[data-next]').disabled = savingLogo || (step === 3 && !logo.hidden && !present);
    }
    function bindLogo() {
        const file = find('[data-logo-file]');
        const pick = find('[data-logo-pick]');
        const remove = find('[data-logo-delete]');
        const error = find('[data-logo-error]');
        async function save(image) {
            if (savingLogo) return;
            error.textContent = '';
            if (image && image.size > 5 * 1024 * 1024) {
                error.textContent = logo.querySelector('p').textContent;
                return;
            }
            savingLogo = pick.disabled = remove.disabled = true;
            syncLogo();
            try {
                const body = new FormData();
                if (image) body.append('logo', image);
                const result = await fetch(logo.dataset.url, {
                    method: image ? 'POST' : 'DELETE', body: image ? body : undefined,
                    headers: {'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value, Accept: 'application/json'}
                });
                if (result.status !== 204) throw new Error();
                if (image) logoImage.src = logo.dataset.url + '?v=' + Date.now();
                else logoImage.removeAttribute('src');
            } catch {
                error.textContent = logo.dataset.error;
            } finally {
                savingLogo = pick.disabled = remove.disabled = false;
                syncLogo();
            }
        }
        pick.onclick = () => file.click();
        remove.onclick = () => save(null);
        file.onchange = () => {
            if (file.files.length) save(file.files[0]);
            file.value = '';
        };
    }

    if (logo) bindLogo();
    document.addEventListener('shrang:upgrade-ready', event => {
        if (name || !event.detail) return;
        const paidScreen = event.detail.querySelector('[data-reel-flow] [data-screen="3"]');
        if (!paidScreen?.querySelector('[data-name-field]')) return;
        offer?.close();
        document.querySelector('.reel-invite')?.setAttribute('hidden', '');
        find('.reel-offer')?.setAttribute('hidden', '');
        form.querySelectorAll('[data-mode]').forEach(card => {
            card.removeAttribute('aria-haspopup');
            card.querySelector('.reel-lock')?.remove();
        });
        for (const node of paidScreen.querySelectorAll('input[type=hidden][name=reel_watermark_choice], [data-name-field], [data-logo-field]')) {
            find('[data-screen="3"]').append(document.importNode(node, true));
        }
        name = fields.reel_watermark_name;
        logo = find('[data-logo-field]');
        name?.addEventListener('input', updateName);
        if (logo) bindLogo();
        root.dataset.paid = '1';
        choose('brand');
    });

    function choose(mode) {
        if (name) {
            fields.reel_watermark_choice.value = mode;
            find('[data-name-field]').hidden = name.disabled = mode !== 'name';
        }
        form.querySelectorAll('[data-mode]').forEach(card => {
            card.setAttribute('aria-pressed', String(card.dataset.mode === selected()));
        });
        syncLogo();
        updateName();
    }

    function styleTile() {
        const tile = current().querySelector('.studio-reel-tile').cloneNode(true);
        tile.querySelector('.studio-reel-tile__check').remove();
        tile.removeAttribute('aria-hidden');
        return tile;
    }

    function brandingPreviews() {
        for (const corner of form.querySelectorAll('.reel-corner')) {
            const tile = styleTile();
            const chip = corner.querySelector('.reel-chip');
            if (chip) tile.append(chip);
            corner.dataset.reelTemplate = current().dataset.reelTemplate;
            corner.replaceChildren(tile);
        }
    }

    function preview() {
        const tile = styleTile();
        const chip = find('[aria-pressed="true"] .reel-chip');
        if (chip) tile.append(chip.cloneNode(true));
        const opening = document.createElement('strong');
        opening.dir = 'auto';
        opening.textContent = lines.map(field => field.value.trim()).filter(Boolean).join('\n');
        if (opening.textContent) tile.append(opening);
        summary.dataset.reelTemplate = current().dataset.reelTemplate;
        summary.replaceChildren(tile, current().querySelector('.studio-reel-tile__name').cloneNode(true));
    }

    function animate() {
        form.querySelectorAll('video').forEach(player => {
            if (player.hasAttribute('data-sample') && player.closest('[data-screen="1"]')) return;
            if (!reduceMotion.matches && !panel.hidden && (step === 4 ? summary.contains(player) : step === 1 && current()?.contains(player))) {
                player.play().catch(() => {});
            } else player.pause();
        });
    }

    function updatePrice() {
        const choice = current()?.dataset || {};
        const submit = find('button[data-original-price]');
        const renew = find('[data-renew]');
        renew.hidden = !choice.newCost;
        renew.querySelector('span').textContent = renew.hidden ? '' : choice.newLabel + ' · ' + choice.newPrice;
        const fresh = !renew.hidden && fields.new_scenes.checked;
        const price = (fresh ? choice.newPrice : choice.price) || submit.dataset.originalPrice;
        fields.scene_quote.value = (fresh ? choice.newCost : choice.cost) || '0';
        submit.dataset.charge = fields.scene_quote.value;
        submit.textContent = submit.dataset.label + ' · ' + price;
    }
    form.addEventListener('change', event => {
        if (event.target.name === 'template') fields.new_scenes.checked = false;
        updatePrice();
    });

    function show(number, scroll = true) {
        step = number;
        updatePrice();
        form.dataset.step = step;
        form.querySelectorAll('[data-screen]').forEach(screen => screen.hidden = Number(screen.dataset.screen) !== step);
        form.querySelectorAll('.reel-track span').forEach((dot, index) => {
            dot.setAttribute('aria-current', index === step - 1 ? 'step' : 'false');
            dot.classList.toggle('passed', index < step);
        });
        upload.hidden = step !== 1 || !uploading;
        videoCard?.setAttribute('aria-expanded', String(!upload.hidden));
        const limit = panel.querySelector('[data-reel-price]');
        if (limit) limit.hidden = step !== 1;
        find('[data-prev]').hidden = step === 1;
        find('[data-next]').hidden = step === 4 || !current();
        find('button[data-original-price]').hidden = step !== 4;
        if (step === 3 && current()) brandingPreviews();
        syncLogo();
        if (step === 4) preview();
        animate();
        if (scroll) {
            const heading = find('[data-screen]:not([hidden]) h3');
            heading.tabIndex = -1;
            heading.focus({preventScroll: true});
            panel.scrollTop = 0;
        }
    }

    function advance() {
        if (find('[data-next]').disabled || !current() || (step === 3 && name && !name.reportValidity())) return;
        if (step < 4) show(step + 1);
    }
    find('[data-prev]').onclick = () => show(step - 1);
    find('[data-next]').onclick = advance;
    find('[data-skip]').onclick = () => {
        lines.forEach(field => field.value = '');
        show(3);
    };
    form.addEventListener('change', animate);
    new MutationObserver(animate).observe(panel, {attributes: true, attributeFilter: ['hidden']});
    name?.addEventListener('input', updateName);
    form.addEventListener('submit', event => {
        if (step !== 4) {
            event.preventDefault();
            advance();
        } else fields.source.value = fields.template.value === 'uploaded_video_basic' ? 'uploaded_video' : 'cover';
    });

    function buy(mode) {
        if (!current()) return;
        const template = fields.template.value;
        draft = {
            path: location.pathname, template, mode, audio,
            media: template === 'uploaded_video_basic' ? video : root.dataset.cover,
            first: lines[0].value, second: lines[1].value, expires: Date.now() + 86400000
        };
        offer.showModal();
    }
    function remember() {
        try { sessionStorage.setItem(key, JSON.stringify(draft)); } catch { /* Checkout remains usable. */ }
    }
    offer?.addEventListener('submit', remember);
    offer?.querySelector('a')?.addEventListener('click', remember);
    offer?.querySelector('[data-dismiss]').addEventListener('click', () => offer.close());
    form.querySelectorAll('[data-mode]').forEach(card => card.onclick = () => {
        if (card.hasAttribute('aria-haspopup')) buy(card.dataset.mode);
        else choose(card.dataset.mode);
    });
    find('[data-buy]')?.addEventListener('click', () => buy('clean'));

    function restore(saved) {
        const style = [...form.querySelectorAll('[name="template"]')].find(input => input.value === saved.template);
        if (style) style.checked = true;
        lines[0].value = saved.first || '';
        lines[1].value = saved.second || '';
        return Boolean(style);
    }
    document.querySelector('[data-clean-download]')?.addEventListener('click', event => {
        restore(event.currentTarget.dataset);
        document.querySelector('[data-open-reel]')?.click();
        show(3);
        buy('clean');
    });
    choose(selected());
    show(Number(form.dataset.step), !panel.hidden);
    videoCard?.addEventListener('click', () => {
        uploading = true;
        upload.hidden = false;
        videoCard.setAttribute('aria-expanded', 'true');
        upload.querySelector('h3').focus({preventScroll: true});
        upload.scrollIntoView({block: 'nearest'});
    });
    form.querySelectorAll('[data-screen="1"] label:not([data-video-card])').forEach(label => {
        label.addEventListener('click', () => {
            uploading = false;
            upload.hidden = true;
            videoCard?.setAttribute('aria-expanded', 'false');
        });
    });
    if (paid !== '1' || location.hash !== '#clean-reel') return;
    try {
        draft = JSON.parse(sessionStorage.getItem(key));
        if (!draft?.confirmed || draft.path !== location.pathname || draft.expires <= Date.now()) return;
        sessionStorage.removeItem(key);
    } catch { return; }
    history.replaceState(history.state, '', location.pathname);
    panel.hidden = false;
    if (draft.audio !== audio || draft.media !== (draft.template === 'uploaded_video_basic' ? video : root.dataset.cover) || !restore(draft)) {
        show(1);
        return;
    }
    choose(['logo','name'].includes(draft.mode) ? draft.mode : 'clean');
    show(3);
})();
