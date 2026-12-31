// Navigation only. The original Create form owns every submitted field, validation and pricing.
window.createSteps = function (root, api) {
    const one = selector => root.querySelector(selector);
    const all = selector => [...root.querySelectorAll(selector)];
    const byId = name => one('#create-v2-' + name);
    const copy = JSON.parse(one('#steps-top').dataset.copy);
    const wizard = byId('wizard'), bed = byId('bed'), choice = one('[data-choice-screen]');
    const topic = byId('topic'), lyrics = byId('lyrics'), style = byId('style');
    const visibility = one('[data-song-choice]'), alert = one('#steps-alert');
    const advanceButton = one('[data-advance]');
    const previous = one('[data-back]'), startPanel = one('#steps-start');
    const saved = api.saved.steps || {};
    const mapped = {language:1, words:1, idea:2, lyrics:2, style:3, describe:3, voice:4, length:5, visibility:6, review:6};
    const bedPath = ['purpose','mood','culture','describe','review'];
    const kindButtons = all('[data-kind]');
    const bedFields = {purpose:byId('bed-purpose'), mood:byId('bed-mood'), culture:byId('bed-language'), describe:byId('bed-description')};
    let kind = saved.kind || '', page = 'start', edit = false, applying = false;
    let words = saved.words || (api.saved.lyrics || api.saved.lyricsTopic || api.oldFields.includes('lyrics') ? api.tab : '');
    let writtenFor = Array.isArray(saved.writtenFor) ? saved.writtenFor : null, invalidStyle = saved.invalidStyle, invalidLength = saved.invalidLength;
    let startedEdit = saved.startedEdit, checkingFit = false;
    let pendingWrite = false, previousStyle, previousLength, changedWords;
    const create = (tag, text, cls) => {
        const el = document.createElement(tag);
        if (text) el.textContent = text;
        if (cls) el.className = cls;
        return el;
    };
    const reading = one('#reading-form') ? window.narrationSteps(one('#reading-form'), {
        api, copy, saved:saved.reading, visibility, create, button, press, notice, open, finishEdit,
        editStep(key) { startedEdit = true; open(key, true); },
    }) : null;
    if (!reading && kind === 'narration') kind = '';
    const narrating = () => !!reading && kind === 'narration';
    const isBed = () => kind === 'bed';
    const ideaKey = () => [api.selectedLanguage(), topic?.value.trim(), api.selectedLength()];
    const ideaChanged = () => ideaKey().some((value,index) => writtenFor?.[index] !== value);
    const path = () => narrating() ? reading.path : isBed() ? bedPath : [
        'language', 'words', ...(words === 'write' ? ['idea','length'] : []), 'lyrics',
        'style', 'describe', 'voice', ...(words === 'write' ? [] : ['length']),
        ...(visibility ? ['visibility'] : []), 'review'
    ];
    const snapshot = () => ({kind, page, edit, reading:reading?.data, words, writtenFor, invalidStyle, invalidLength, startedEdit, visibility:one('[name="visibility"]:checked')?.value});
    function notice(text, target = alert) {
        alert.textContent = text;
        alert.hidden = false;
        if (target !== alert) {
            target.prepend(alert);
            target.querySelector('button,textarea,input')?.focus({preventScroll:true});
        }
        alert.scrollIntoView({block:'center'});
    }
    function press(button, active) {
        button.setAttribute('aria-pressed', String(active));
    }
    function button(label, fn) {
        const el = create('button', label, 'steps-card');
        el.type = 'button';
        el.onclick = fn;
        return el;
    }
    const cards = new Map();
    for (const [key, select] of Object.entries(bedFields)) {
        if (key === 'describe') continue;
        select.hidden = true;
        const list = create('div', '', 'steps-list');
        for (const option of select.options) {
            if (option.value === 'narration bed') option.textContent = copy.narration;
            const card = button(option.textContent, () => {
                select.value = option.value;
                select.dispatchEvent(new Event('change', {bubbles:true}));
                refreshCards();
            });
            card.dataset.option = option.value;
            list.append(card);
        }
        select.after(list);
        cards.set(select, list);
    }
    const bedChips = create('div', '', 'create-v2__sound-chips');
    bedFields.describe.after(bedChips);
    function bedSuggestions() {
        const language = bedFields.culture.value;
        const field = bedFields.describe;
        field.placeholder = api.examples[language][0];
        bedChips.replaceChildren();
        for (const term of api.soundChips(language)) {
            const chip = button('+ ' + api.soundLabels[term], () => {
                const terms = field.value.split(',');
                const index = terms.findIndex(value => value.trim() === term);
                if (index >= 0) {
                    terms.splice(index,1);
                    field.value = terms.join(',').trimStart();
                } else field.value += (field.value.trim() ? ', ' : '') + term;
                field.dispatchEvent(new Event('input', {bubbles:true}));
                api.persist();
            });
            chip.className = 'sh-btn sh-btn--ghost create-v2__sound-chip';
            chip.dataset.bedChip = term;
            bedChips.append(chip);
        }
        markSuggestions();
    }
    function markSuggestions() {
        const terms = bedFields.describe.value.split(',').map(value => value.trim());
        for (const chip of bedChips.children) press(chip, terms.includes(chip.dataset.bedChip));
    }
    bedFields.describe.addEventListener('input',markSuggestions);
    function refreshCards() {
        for (const btn of kindButtons) press(btn, btn.dataset.kind === kind);
        for (const btn of all('[data-choice]')) press(btn, btn.dataset.choice === words);
        for (const [select,list] of cards) {
            for (const btn of list.children) press(btn, btn.dataset.option === select.value);
        }
        for (const radio of all('[name="song_length"]')) {
            const tag = radio.closest('label').querySelector('.steps-fit');
            tag.hidden = !lyrics.value.trim() || radio.value !== api.fitted;
        }
        const auto = one('[data-style-choice=""] strong');
        if (auto) auto.textContent = style.querySelector('[value=free_music]') ? style.options[0].text : copy.automatic;
    }
    const fitPanel = byId('couplets');
    const longer = button(copy.longer, () => {
        one('[name="song_length"][value="180"]').click();
        if (api.selectedLength() === '180') {
            fitPanel.hidden = true;
            refreshCards();
        }
    });
    longer.className = 'sh-btn sh-btn--secondary';
    fitPanel.querySelector('div').prepend(longer);
    const review = one('.create-v2__review');
    const bedReview = create('div', '', 'steps-summary');
    const bedPrice = create('p', '', 'steps-price');
    const bedTitle = byId('bed-title').closest('.sh-field');
    bedTitle.after(bedReview, bedPrice);
    const title = byId('title');
    const shownTitle = title.cloneNode();
    shownTitle.removeAttribute('name');
    shownTitle.id = 'steps-title';
    for (const input of [shownTitle, byId('bed-title')]) input.dir = 'auto';
    title.hidden = true;
    title.before(shownTitle);
    title.closest('.sh-field').querySelector('label').htmlFor = shownTitle.id;
    shownTitle.oninput = () => { title.value = shownTitle.value; api.persist(); };
    const more = byId('more-options');
    more.open = true;
    review.before(more);
    const bedHeading = bed.querySelector('h2');
    const audience = create('section', '', 'create-v2__step');
    if (visibility) {
        audience.append(create('h2', copy.visibility), visibility);
        wizard.append(audience);
        for (const radio of all('[name="visibility"]')) {
            const label = radio.closest('label');
            const heading = create('strong', label.querySelector('span').textContent);
            label.replaceChildren(radio, heading, create('small', copy[radio.value]));
            radio.checked = !radio.disabled && radio.value === (api.oldFields.includes('visibility') ? radio.defaultChecked && radio.value : saved.visibility);
        }
    }
    const languageHint = create('p', '', 'sh-notice');
    languageHint.hidden = true;
    const reminder = create('div', copy.lines, 'line-reminder');
    reminder.id = 'steps-lines';
    const marks = create('div');
    marks.setAttribute('data-ph-sensitive','');
    reminder.append(marks);
    lyrics.before(languageHint,reminder);
    lyrics.setAttribute('aria-describedby', 'steps-lines create-v2-lyrics-hint');
    function markLines() {
        marks.replaceChildren();
        for (const line of api.joinedLines(lyrics.value)) {
            const mark = create('mark', line.value);
            mark.dir = 'auto';
            marks.append(mark);
        }
        reminder.classList.toggle('has-joins', !!marks.childElementCount);
    }
    function suggestLanguage() {
        languageHint.textContent = copy.languageHint.replace(':language', byId('selected-native').textContent);
        languageHint.hidden = !api.mismatch;
    }
    lyrics.addEventListener('input', suggestLanguage);
    lyrics.addEventListener('paste', () => queueMicrotask(suggestLanguage));
    const nameFor = key => ({describe:copy.music, visibility:copy.audience, words:copy.source})[key] || copy[key];
    function summary() {
        const list = isBed() ? bedReview : review;
        list.replaceChildren();
        if (isBed()) bedPrice.textContent = api.balance;
        else {
            const first = lyrics.value.split(/\r\n|[\r\n\v\f\u0085\u2028\u2029]/u).find(line => line.length);
            shownTitle.value = title.value || [...(first?.trim() || '')].slice(0, 50).join('');
        }
        const values = {
            language:byId('selected-native').textContent, words:copy[words], idea:topic?.value, lyrics:lyrics.value,
            style:style.value || style.querySelector('[value=free_music]') ? style.selectedOptions[0]?.text : copy.automatic,
            describe:byId('direction').value, voice:one('[name="voice"]:checked')?.closest('label').querySelector('strong')?.textContent,
            length:JSON.parse(fitPanel.dataset.lengths)[api.selectedLength()],
            visibility:one('[name="visibility"]:checked')?.closest('label').querySelector('strong')?.textContent
        };
        for (const key of path().slice(0,-1)) {
            const input = bedFields[key];
            const value = isBed() ? input.selectedOptions?.[0]?.text || input.value : values[key];
            const row = create('div', '', 'steps-row');
            const text = create('div');
            const result = create('strong', value || '—');
            result.dir = 'auto';
            result.setAttribute('data-ph-sensitive','');
            text.append(create('small', nameFor(key)),result);
            const change = button(copy.edit, () => {
                startedEdit = true;
                open(key, true);
            });
            change.dataset.edit = key;
            change.className = 'steps-edit';
            change.setAttribute('aria-label', copy.edit + ' · ' + nameFor(key));
            row.append(text,change);
            list.append(row);
        }
    }
    function paint() {
        const music = isBed() && page !== 'start';
        const spoken = narrating() && page !== 'start';
        reading?.hide();
        if (!spoken && !music && page === 'review' && api.durationChanged) {
            return open('length', true, true);
        }
        root.dataset.page = page;
        one('.steps-line strong').textContent = page === 'start' ? '' : spoken ? reading.name : music ? copy.bed : copy.song;
        root.dataset.track = music ? 'bed' : words || 'song';
        document.body.classList.toggle('steps-inside', page !== 'start');
        alert.hidden = true;
        one('#steps-top').after(alert);
        for (const panel of all('#create-v2-check,#create-v2-idea-poem,#create-v2-lyrics-idea,#create-v2-couplets')) panel.hidden = true;
        const number = mapped[page] || 1;
        api.setStep(number);
        api.setMode(music);
        api.syncWriter();
        wizard.hidden = spoken || music || page === 'start';
        bed.hidden = !music;
        startPanel.hidden = page !== 'start';
        choice.hidden = page !== 'words';
        audience.hidden = spoken || page !== 'visibility';
        for (const panel of all('[data-step]')) {
            panel.hidden = music || ['start','words','visibility'].includes(page) || +panel.dataset.step !== number;
        }
        if (spoken) reading.paint(page);
        else if (music) {
            bedHeading.textContent = page === 'describe' ? copy.describe + ' ' + copy.optional : copy[page + '_question'] || copy[page];
            if (page === 'describe') bedSuggestions();
            for (const child of bed.children) {
                if (child === bedHeading || child.matches('script, input[type=hidden]')) continue;
                child.hidden = child.classList.contains('sh-field') && child !== bedTitle
                    ? !child.contains(bedFields[page] || null) : page !== 'review';
            }
        } else {
            if (page === 'language') {
                previousStyle = style.value;
                previousLength = api.selectedLength();
                const row = one('[name="language"]:checked').closest('label');
                row.parentNode.prepend(row);
                byId('language-search').value = '';
                byId('language-search').dispatchEvent(new Event('input'));
            }
            if (page === 'length') {
                api.updateLength();
                if (api.durationChanged) notice(copy.invalid);
                if (!edit && words !== 'write') api.suggestLength();
            }
            if (page === 'lyrics') {
                suggestLanguage();
                byId('heading-2').textContent = api.written ? copy.ready : copy.poem;
                markLines();
                byId('lyrics-editor').hidden = false;
            }
        }
        refreshCards();
        if (!spoken && page === 'review') summary();
        const index = page === 'start' ? 1 : path().indexOf(page) + 1;
        const total = page === 'start' ? 1 : path().length;
        one('#steps-count').textContent = copy.step.replace(':x',api.formatNumber(index)).replace(':y',api.formatNumber(total));
        one('#steps-top progress').value = index / total;
        previous.hidden = page === 'start' || edit;
        advanceButton.textContent = edit ? copy.save : page === 'review' ? (spoken ? reading.create : copy.create) : copy.next;
        api.persist();
        const heading = all('h2').find(el => el.getClientRects().length);
        if (heading) { heading.tabIndex = -1; heading.focus({preventScroll:true}); }
        window.scrollTo({top:0,behavior:'instant'});
    }
    function open(target, editing = false, replace = false) {
        page = target;
        edit = editing;
        const state = {createScreen:target, editing, track:kind};
        if (root.hasAttribute('data-return-song') && replace && history.state?.songScreen) state.songScreen = true;
        history[replace ? 'replaceState' : 'pushState'](state,'');
        paint();
    }
    function finishEdit() {
        if (startedEdit) {
            startedEdit = false;
            history.back();
        } else open('review',false,true);
    }
    function reviewOrRepair() {
        if (isBed()) return finishEdit();
        if (invalidStyle) {
            invalidStyle = false;
            open('style',true,true);
            return notice(copy.invalid);
        }
        if (invalidLength) {
            invalidLength = false;
            open('length',true,true);
            return notice(copy.invalid);
        }
        if (visibility && !one('[name="visibility"]:checked')) return open('visibility');
        api.review();
    }
    function forward() {
        if (edit) return reviewOrRepair();
        const next = path()[path().indexOf(page)+1];
        if (next === 'review' && !isBed()) return reviewOrRepair();
        open(next);
    }
    function advance() {
        if (api.busy) return;
        const question = all('#create-v2-check,#create-v2-idea-poem,#create-v2-lyrics-idea,#create-v2-couplets')
            .find(panel => panel.getClientRects().length);
        if (question) return notice(copy.answer, question);
        alert.hidden = true;
        if (page === 'start') {
            if (!kind) return notice(copy.choose);
            if (isBed() && Number(byId('song-form').dataset.bedCost) > Number(byId('song-form').dataset.spendableBalance)) return window.showCreditOffer('create', undefined, 'bed', Number(byId('song-form').dataset.bedCost));
            api.start();
            return open(path()[0]);
        }
        if (narrating()) return reading.advance(page, edit);
        if (page === 'review') {
            if (!isBed() && visibility && !one('[name="visibility"]:checked')) return open('visibility');
            byId(isBed() ? 'bed-submit' : 'song-submit').click();
            return;
        }
        if (isBed()) return forward();
        if (page === 'words') {
            if (!words) return notice(copy.choose);
            changedWords = api.tab !== words;
            applying = true;
            one('[data-choice="' + words + '"]').click();
            applying = false;
            return;
        }
        if (page === 'idea') {
            if (!api.validateIdea()) return;
            if (edit && ideaChanged()) {
                pendingWrite = true;
                return api.write();
            }
        }
        if (page === 'lyrics') {
            if (api.overLimit) return notice(copy.checkLength.replace(':length',JSON.parse(fitPanel.dataset.lengths)[api.selectedLength()]));
            return byId('next').click();
        }
        if (page === 'length') {
            if (api.unaffordable(api.selectedLength())) return api.offerLength();
            api.confirmLength();
            if (checkingFit) {
                checkingFit = false;
                return reviewOrRepair();
            }
            if (words === 'write' && lyrics.value && writtenFor && writtenFor[1] === topic.value.trim()) {
                if (ideaChanged()) {
                    api.fitWritten();
                    writtenFor = ideaKey();
                }
                return forward();
            }
            if (words === 'write' && (!lyrics.value || ideaChanged())) {
                pendingWrite = true;
                api.write();
                return;
            }
            if (words === 'write' && edit && api.written) return reviewOrRepair();
        }
        if (page === 'visibility' && !one('[name="visibility"]:checked')) return notice(copy.choose);
        forward();
    }
    const legacy = ['start','language','lyrics','style','voice','length','review'];
    function route(step) {
        if (applying) {
            applying = false;
            if (edit && changedWords) return open(words === 'write' ? 'idea' : 'lyrics', true, true);
            return forward();
        }
        if (step === 6) {
            if (edit) return finishEdit();
            return open('review', false, page === 'review');
        }
        if (step === 3 && page === 'lyrics') return forward();
        if (step === 2 && page === 'lyrics') return;
        open(legacy[step], edit);
    }
    for (const btn of kindButtons) btn.onclick = () => {
        kind = btn.dataset.kind;
        refreshCards();
        api.persist();
        if (isBed() && Number(bed.closest('form').dataset.bedCost) > Number(bed.closest('form').dataset.spendableBalance)) window.showCreditOffer('create', undefined, 'bed', Number(byId('song-form').dataset.bedCost));
    };
    for (const el of all('.create-v2__option-card')) el.append(create('small', copy.fit, 'steps-fit'));
    const automatic = one('[name="voice"][value="no_preference"]')?.closest('label').querySelector('strong');
    if (automatic) automatic.textContent = copy.automatic;
    for (const el of all('.create-v2__language-row,.create-v2__voice-card,.create-v2__option-card,[data-choice],[data-song-choice] label')) el.classList.add('steps-card');
    for (const row of all('.create-v2__language-row')) {
        row.removeAttribute('dir');
        row.querySelector('.create-v2__language-english').hidden = false;
    }
    const have = one('[data-choice=have]');
    have.parentNode.prepend(have);
    byId('start-heading').textContent = copy.words;
    byId('heading-6').textContent = copy.review;
    const describe = create('h2', copy.describe);
    one('.create-v2__sound-description').prepend(describe);
    const again = byId('write');
    if (again) {
        // The writer can run from Length while the idea panel is hidden.
        root.append(one('#writer-progress'));
        byId('lyrics-editor').prepend(again);
        byId('move-idea').addEventListener('click', () => { words = 'write'; open('idea', edit); });
        byId('use-poem').addEventListener('click', () => { words = 'have'; open('lyrics',edit); });
    }
    one('#steps-close').onclick = () => api.persist();
    one('#steps-help').onclick = () => one('[data-step-help]').click();
    previous.onclick = () => history.back();
    const pricing = one('[data-pricing-message]');
    new MutationObserver(() => {
        if (!pricing.hidden) {
            if (isBed()) bedPrice.textContent = api.balance;
            pricing.scrollIntoView({block:'center'});
        }
    }).observe(pricing, {attributes:true,childList:true});
    advanceButton.onclick = advance;
    root.addEventListener('change', () => { alert.hidden = true; refreshCards(); api.persist(); });
    window.addEventListener('popstate', event => {
        if (!event.state?.createScreen) return;
        kind = event.state.track || kind;
        page = event.state.createScreen;
        if (page !== 'start' && !path().includes(page)) page = narrating() ? path()[0] : 'words';
        edit = !!event.state.editing;
        startedEdit = edit;
        checkingFit = false;
        paint();
    });
    return {
        advance, snapshot, route, markLines,
        get applying() { return applying; },
        final: () => page === 'review',
        selectWords(value) {
            words = value;
            refreshCards();
            api.persist();
        },
        languageChanged() {
            const row = one('[name="language"]:checked').closest('label');
            row.parentNode.prepend(row);
            byId('language-search').value = '';
            byId('language-search').dispatchEvent(new Event('input'));
            row.scrollIntoView({block:'nearest'});
            if (edit) {
                const duration = all('[name="song_length"]').find(el => el.value === previousLength);
                if (duration && !duration.disabled && !duration.checked && !api.unaffordable(previousLength)) {
                    duration.checked = true;
                    duration.dispatchEvent(new Event('change',{bubbles:true}));
                }
                invalidStyle = !style.value && !!previousStyle;
                invalidLength = api.selectedLength() !== previousLength;
            }
            api.persist();
        },
        showFit(fit) {
            if (page !== 'length') open('length',edit,edit);
            checkingFit = true;
            const best = api.fit('180');
            longer.hidden = api.selectedLength() === '180' || one('[name="song_length"][value="180"]').disabled || (best && best.left >= fit.left);
        },
        writerFinished(success) {
            if (!success) {
                pendingWrite = false;
                open('idea',edit);
                return;
            }
            writtenFor = ideaKey();
            if (pendingWrite || page === 'idea') open('lyrics',edit,edit);
            pendingWrite = false;
            api.persist();
        },
        start() {
            const fresh = api.freshSong || root.dataset.studioReuse === '1';
            const returning = performance.getEntriesByType('navigation')[0]?.type === 'reload';
            const url = new URL(location.href);
            let target = saved.page || (api.saved.step ? legacy[api.saved.step] : 'start');
            if (api.errorStep && narrating()) {
                target = 'review';
            } else if (api.errorStep) {
                const errors = JSON.parse(root.dataset.errorFields);
                kind = api.saved.bedMode || errors.some(key => ['purpose','description','mood'].includes(key)) ? 'bed' : 'song';
                target = errors.includes('visibility') ? 'visibility' : errors.includes('creative_direction') || errors.includes('description') ? 'describe' : legacy[api.errorStep];
                if (isBed()) target = bedPath.includes(target) ? target : 'review';
            } else if (!api.resuming && (!returning || !saved.page)) {
                if (root.dataset.prefillMode === 'bed') { kind = 'bed'; target = 'purpose'; }
                else if (fresh || url.searchParams.has('lang') || root.dataset.prefillMode === 'song') {
                    kind = 'song'; target = root.dataset.studioReuse === '1' ? legacy[+root.dataset.prefillStep] || 'lyrics' : 'language';
                }
            }
            if (target !== 'start' && !kind) kind = api.saved.bedMode ? 'bed' : 'song';
            if (!words && target !== 'start' && !['language','words'].includes(target)) words = api.tab;
            if (target !== 'start' && !path().includes(target)) target = path()[0];
            if (fresh) api.start();
            if (!root.hasAttribute('data-return-song') && !history.state?.createScreen && target !== 'start') {
                history.replaceState({createScreen:'start',track:kind},'');
                for (const key of path().slice(0,path().indexOf(target))) history.pushState({createScreen:key,track:kind},'');
                history.pushState({},'');
            }
            open(target, !!saved.edit && saved.page === target, true);
        }
    };
};
