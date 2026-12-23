// Use the Create navigation, storage, pricing and cards. Only the questions differ.
window.narrationSteps = function (form, {api, copy, saved, visibility, create, button, press, notice, open, finishEdit, editStep}) {
    const options = JSON.parse(form.dataset.options), labels = JSON.parse(form.dataset.labels);
    const data = {language:options[form.dataset.default] ? form.dataset.default : '', feeling:'warm', music:'soft',
        submission_token:form.elements.submission_token.value, ...saved};
    const path = ['reading','language','text','voice','feeling','music',...(visibility ? ['visibility'] : []),'review'];
    const headings = {...labels, visibility:copy.visibility, review:copy.review};
    const field = form.elements.lyrics, title = form.elements.title, panel = form.querySelector('#reading-options');
    const estimate = form.querySelector('#reading-estimate'), cleaned = form.querySelector('[role=status]');
    const song = document.querySelector('#create-v2-song-form');
    const types = [...new Set(Object.values(options).flatMap(o => o.types))];
    const available = key => ({
        reading:types, language:Object.keys(options).filter(k => options[k].types.includes(data.reading)),
        voice:options[data.language]?.voices || [], feeling:data.reading === 'news' ? ['calm','warm'] : ['calm','warm','deep'], music:['soft','rubab','none'],
        visibility:form.dataset.verified === '1' ? ['public','private'] : ['private'],
    })[key];
    const label = (key,value) => key === 'music' && value === 'soft' ? labels.instrumental : labels[value];
    let audio, playing, checking = false, revision = 0;
    function stop() {
        audio?.pause();
        if (playing) { playing.textContent = '▶'; playing.setAttribute('aria-pressed','false'); }
        audio = playing = null;
    }
    function play(btn, voice) {
        const pause = playing === btn;
        stop();
        if (pause) return;
        const clip = new Audio(form.dataset.audio.replace('LANG',data.language).replace('VOICE',voice));
        audio = clip;
        playing = btn;
        btn.textContent = 'Ⅱ';
        btn.setAttribute('aria-pressed','true');
        clip.onended = () => { if (audio === clip) stop(); };
        clip.play().catch(() => { if (audio === clip) { stop(); notice(copy.invalid); } });
    }
    function quote() {
        const words = field.value.match(/\S+/gu)?.length || 0;
        const rate = options[data.language]?.rates[data.reading];
        const seconds = rate ? Math.ceil(words * 60 / rate) : 0;
        const tier = seconds <= 30 ? 30 : seconds <= 60 ? 60 : 180;
        const cost = Number(api.costs[tier]);
        const over = seconds > 180 ? labels.long.replace(':count',api.formatNumber(words - rate*3)) : '';
        const time = labels.time + ' \u2066' + Math.floor(seconds/60) + ':' + String(seconds%60).padStart(2,'0') + '\u2069';
        estimate.textContent = over || time + ' · ' + (field.parentElement.hidden ? api.balanceFor(cost) : api.creditCount(cost));
        estimate.classList.toggle('reading-error', !!over);
        return {cost,over};
    }
    field.value = data.text || '';
    title.value = data.title || '';
    if (data.title && data.customTitle === undefined) data.customTitle = true;
    function suggestTitle() {
        if (!data.customTitle) {
            data.title = field.value.trim().split(/[\r\n\u2028\u2029]/)[0].slice(0,200);
            title.value = data.title;
        }
    }
    function saveText() {
        document.getElementById("steps-alert").hidden = true;
        revision++;
        data.text = field.value;
        suggestTitle();
        quote();
        api.persist();
    }
    title.oninput = () => { data.title = title.value; data.customTitle = true; api.persist(); };
    field.oninput = () => { cleaned.hidden = true; saveText(); };
    field.onpaste = e => {
        e.preventDefault();
        const start = field.selectionStart, inserted = e.clipboardData.getData('text/plain');
        const raw = field.value.slice(0,start) + inserted + field.value.slice(field.selectionEnd);
        field.value = api.cleanInput(raw);
        field.setSelectionRange(api.cleanInput(raw.slice(0,start+inserted.length)).length,api.cleanInput(raw.slice(0,start+inserted.length)).length);
        data.keep = false;
        cleaned.hidden = raw === field.value;
        cleaned.querySelector('button').onclick = () => {
            field.value = raw;
            cleaned.hidden = data.keep = true;
            saveText();
        };
        saveText();
    };
    function paint(key) {
        revision++;
        form.hidden = false;
        field.lang = title.lang = ({ps:'ps',fa_af:'fa-AF',fa_ir:'fa-IR'})[data.language] || 'ps';
        if (key === 'review') suggestTitle();
        form.querySelector('h2').textContent = headings[key];
        field.parentElement.hidden = key !== 'text';
        form.querySelector('#reading-review').hidden = form.querySelector('#reading-terms').hidden = key !== 'review';
        estimate.hidden = !['text','review'].includes(key);
        panel.replaceChildren();
        panel.hidden = !estimate.hidden;
        if (!estimate.hidden) quote();
        if (key === 'review') {
            const rows = form.querySelector('#reading-rows');
            rows.replaceChildren();
            for (const item of path.slice(0,-1)) {
                const row = create('div','','steps-row'), text = create('div');
                const value = create('strong',item === 'text' ? data.text : label(item,data[item]));
                value.dir = 'auto';
                value.setAttribute('data-ph-sensitive','');
                text.append(create('small',item === 'text' ? labels.body : labels['row_'+item]),value);
                const change = button(copy.edit, () => editStep(item));
                change.className = 'steps-edit';
                change.dataset.edit = item;
                row.append(text,change);
                rows.append(row);
            }
            return;
        }
        let group;
        for (const value of available(key) || []) {
            const card = button('', () => {
                stop();
                data[key] = value;
                for (const btn of panel.querySelectorAll('[data-pick]')) press(btn,btn===card);
                api.persist();
            });
            card.dataset.pick = value;
            card.append(create('strong',label(key,value)));
            press(card, data[key] === value);
            if (key === 'music' || key === 'feeling') card.append(create('small',labels[value+'_note']));
            if (key === 'reading') card.append(create('small',labels[value+'_hint']));
            if (key === 'visibility') card.append(create('small',copy[value]));
            if (key !== 'voice') { panel.append(card); continue; }
            const gender = options[data.language].male.includes(value) ? 'male' : 'female';
            if (group !== gender) panel.append(create('strong',labels[gender]));
            group = gender;
            const row = create('div','','reading-voice');
            const listen = button('▶', () => play(listen,value));
            listen.setAttribute('aria-label',labels.playing+' · '+labels[value]);
            listen.className = 'sh-btn sh-btn--ghost';
            row.append(card,listen);
            panel.append(row);
        }
    }
    async function advance(key, edit) {
        if (checking) return;
        if (key === 'text' && !data.keep) {
            field.value = api.cleanInput(field.value);
            saveText();
        }
        const {cost,over} = quote();
        const invalid = item => item === 'text' ? !/[\p{L}\p{N}]/u.test(field.value) || over : !available(item).includes(data[item]);
        if (key === 'text' && over) return estimate.scrollIntoView({block:'center'});
        if (key !== 'review' && invalid(key)) return notice(key === 'text' ? labels.text : copy.choose);
        if (key === 'text' || key === 'review') {
            if (cost > Number(song.dataset.spendableBalance)) return window.showCreditOffer('length',undefined,'narration',cost);
        }
        if (edit || key === 'review') {
            const missing = path.slice(0,-1).find(invalid);
            if (missing) {
                open(missing,true,true);
                return notice(copy.invalid);
            }
            if (edit) return finishEdit();
            const current = revision;
            checking = true;
            try {
                await api.refreshPrices();
            } catch {
                return notice(form.closest('#create-v2').dataset.priceUnavailable);
            } finally {
                checking = false;
            }
            if (form.hidden || current !== revision) return;
            const latest = quote().cost;
            if (latest !== cost) return notice(form.closest('#create-v2').dataset.priceChanged);
            if (cost > Number(song.dataset.spendableBalance)) return window.showCreditOffer('length',undefined,'narration',cost);
            const fields = {language:data.language, reading:data.reading, voice:data.voice, feeling:data.feeling,
                music:data.music, quoted_cost:cost, ...(visibility ? {visibility:data.visibility} : {})};
            form.elements.submission_token.value = data.submission_token;
            for (const [name,value] of Object.entries(fields)) {
                const input = create('input');
                Object.assign(input,{type:'hidden',name,value});
                form.append(input);
            }
            api.finishSubmission();
            checking = true;
            form.submit();
            return;
        }
        open(path[path.indexOf(key)+1]);
    }
    form.onsubmit = event => event.preventDefault();
    return {name:labels.name, create:labels.create, data, path, paint, advance, hide() { stop(); form.hidden = true; }};
};
