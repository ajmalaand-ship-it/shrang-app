export function countLyricsCharacters(text, config) {
    return [...withoutLyricsMarks(text, config)].length;
}

const lyricLineBreak = /\r\n|\r(?!\n)|[\n\v\f\u0085\u2028\u2029]/u;
const lyricStanzaBreak = new RegExp('(?:' + lyricLineBreak.source + ')[\\p{Zs}\\t]*(?:' + lyricLineBreak.source + ')', 'u');

function lyricLineWords(line) {
    if (/^[\p{Zs}\t]*\[[^\]]+\][\p{Zs}\t]*$/u.test(line)) return 0;
    const lyrics = line.replace(/\[\s*(?:intro|verse|(?:pre[- ]|post[- ])?chorus|bridge|instrumental(?:\s+break)?|interlude|refrain|hook|solo|outro)(?:\s+[\p{Nd}]+)?\s*\]/giu, ' ');
    return (lyrics.match(/[\p{L}\p{N}][\p{L}\p{N}\p{M}\u200c\u200d]*(?:['’][\p{L}\p{N}][\p{L}\p{N}\p{M}\u200c\u200d]*)*/gu) || []).length;
}

export function countLyricsWords(text) {
    return text.split(lyricLineBreak).reduce((total, line) => total + lyricLineWords(line), 0);
}

export function fittingLyricLines(text, limit) {
    let words = 0;
    let lines = 0;
    for (const stanza of text.split(lyricStanzaBreak)) {
        const counts = stanza.split(lyricLineBreak).map(lyricLineWords).filter(Boolean);
        const count = counts.reduce((total, words) => total + words, 0);
        if (words + count > limit) return lines || fittingLines(stanza, limit);
        words += count;
        lines += counts.length;
    }
    return lines;
}

function fittingLines(text, limit) {
    let words = 0;
    let lines = 0;
    for (const line of text.split(lyricLineBreak)) {
        const count = lyricLineWords(line);
        if (count === 0) continue;
        if (lines > 0 && words + count > limit) break;
        words += count;
        lines++;
    }
    return lines;
}

function withoutLyricsMarks(text, config) {
    return text.replace(new RegExp(`[${config.ignoredCharacterRanges}]`, 'gu'), '');
}

export function detectLyricsScript(text, config, selected = null) {
    const letters = withoutLyricsMarks(text, config).match(/\p{L}/gu) || [];
    if (letters.length < config.minimumLetters) return null;
    for (const [script, expression] of [
        ['latin', /\p{Script=Latin}/u], ['arabic', /\p{Script=Arabic}/u], ['devanagari', /\p{Script=Devanagari}/u],
        ['japanese', /[\p{Script=Hiragana}\p{Script=Katakana}\p{Script=Han}]/u], ['hangul', /\p{Script=Hangul}/u],
    ]) {
        if (script === 'japanese' && selected !== 'ja' && !letters.some(letter => /[\p{Script=Hiragana}\p{Script=Katakana}]/u.test(letter))) continue;
        if (letters.filter(letter => expression.test(letter)).length / letters.length > config.dominance) {
            return {script, label: config.labels[script]};
        }
    }
    return null;
}

export function isMismatch(detected, selected, config) {
    const expected = config.languageScripts[selected];
    return !!detected && !!expected && detected.script !== expected;
}

function eventId() {
    return globalThis.crypto?.randomUUID?.() ?? '00000000-0000-4000-8000-'+Math.random().toString(16).slice(2).padEnd(12, '0').slice(0, 12);
}

function initCreateV2(root) {
    const config = JSON.parse(root.dataset.detector);
    const styles = JSON.parse(root.dataset.styles);
    const languages = JSON.parse(root.dataset.languages);
    const costs = JSON.parse(root.dataset.lengthCosts);
    let quoteReady = false, quoteRefreshing = false;
    const form = root.querySelector('#create-v2-song-form');
    const wizard = root.querySelector('#create-v2-wizard');
    const bed = root.querySelector('#create-v2-bed');
    const lyrics = root.querySelector('#create-v2-lyrics');
    const style = root.querySelector('#create-v2-style');
    const direction = root.querySelector('#create-v2-direction');
    const decision = root.querySelector('#create-v2-mismatch-decision');
    const mismatch = root.querySelector('#create-v2-mismatch');
    const submit = root.querySelector('#create-v2-song-submit');
    const search = root.querySelector('#create-v2-language-search');
    const dialog = root.querySelector('#create-v2-credit-backdrop');
    const draftKey = root.dataset.draftKey;
    const bedSubmitText = root.querySelector('#create-v2-bed-submit').textContent;
    const errorStep = Number(root.dataset.errorStep);
    const oldFields = JSON.parse(root.dataset.oldFields);
    const writerEnabled = root.dataset.writerEnabled === '1';
    const writerTimeouts = JSON.parse(root.dataset.lyricsTimeouts);
    const writerTimeoutMargin = Number(root.dataset.lyricsTimeoutMargin);
    const writerText = JSON.parse(root.dataset.writerText || '{}');
    const topic = root.querySelector('#create-v2-topic');
    let writing = false;
    let lyricsTab = 'have';
    let written = false;
    const fields = ['lyrics', 'title', 'creative_direction', 'submission_token'];
    const languageInputs = [...wizard.querySelectorAll('input[name="language"]')];
    const lengthInputs = [...wizard.querySelectorAll('input[name="song_length"]')];
    const selectedLanguage = () => wizard.querySelector('[name="language"]:checked')?.value || 'en';
    const selectedLength = () => wizard.querySelector('[name="song_length"]:checked')?.value || (selectedLanguage() === 'ps' ? '30' : '60');
    const selectedVoiceInput = () => wizard.querySelector('[name="voice"]:checked');
    const selectedVoice = () => selectedVoiceInput()?.value || 'no_preference';
    const threeMinuteLanguages = JSON.parse(root.dataset.threeMinuteLanguages || JSON.stringify(Object.keys(languages)));
    const languageSupport = JSON.parse(root.dataset.languageSupport);
    const wordLimits = JSON.parse(root.dataset.wordLimits);
    const wordLengths = JSON.parse(root.dataset.wordLengthLabels);
    const chooseLongerLabels = JSON.parse(root.dataset.chooseLongerLabels);
    const wordFit = root.querySelector('#create-v2-word-fit');
    const wordWarning = root.querySelector('#create-v2-word-warning');
    const wordWarningText = root.querySelector('#create-v2-word-warning-text');
    const chooseLonger = root.querySelector('#create-v2-choose-longer');
    let wordCount = 0;
    const defaultLength = language => language === 'ps' ? '30' : '60';
    const read = key => { try { return JSON.parse(sessionStorage.getItem(key) || 'null'); } catch { return null; } };
    const write = (key, value) => { try { sessionStorage.setItem(key, JSON.stringify(value)); } catch { /* The form remains usable without storage. */ } };
    let saved = read(draftKey) || (errorStep ? read(draftKey + '.pending') : null) || {};
    if (typeof saved !== 'object' || Array.isArray(saved)) saved = {};
    let lengths = saved.lengths && typeof saved.lengths === 'object' && !Array.isArray(saved.lengths) ? saved.lengths : {};
    let currentStep = errorStep || Number(root.dataset.prefillStep) || Math.min(6, Math.max(1, Number(saved.step) || 1));
    let furthestStep = Math.max(currentStep, Math.min(6, Number(saved.furthest) || 1));
    let bedMode = root.dataset.prefillMode === 'bed' ? true : root.dataset.prefillMode === 'song' ? false : errorStep ? (JSON.parse(root.dataset.errorFields).some(key => ['purpose', 'mood', 'description'].includes(key)) || saved.bedMode === true) : saved.bedMode === true;
    let submitting = false;
    let warnedPair = null;
    let dialogTrigger = null;
    const field = name => form.querySelector(`[name="${name}"]`);
    function restoreRadio(name, value) {
        const input = [...wizard.querySelectorAll(`[name="${name}"]`)].find(input => input.value === String(value));
        if (input) input.checked = true;
    }
    if (!oldFields.includes('language') && languages[saved.language]) restoreRadio('language', saved.language);
    fields.forEach(name => {
        const input = field(name);
        if (input && !oldFields.includes(name) && typeof saved[name] === 'string' && (name !== 'submission_token' || /^[0-9a-f-]{36}$/i.test(saved[name]))) input.value = saved[name];
    });
    if (!oldFields.includes('voice')) {
        const voice = {deep_male: 'male', warm_male: 'male', soft_female: 'female', strong_female: 'female'}[saved.voice] || saved.voice;
        restoreRadio('voice', voice);
    }
    if (!oldFields.includes('song_length') && !oldFields.includes('pashto_mode')) restoreRadio('song_length', lengths[selectedLanguage()] || defaultLength(selectedLanguage()));
    else lengths[selectedLanguage()] = selectedLength();
    if (!oldFields.includes('style') && typeof saved.style === 'string') style.dataset.selected = saved.style;
    if (!oldFields.includes('mismatch_decision') && saved.continued === true) decision.value = 'continued';
    if (saved.bed && typeof saved.bed === 'object') {
        ['purpose', 'mood', 'description', 'language', 'title'].forEach(name => {
            const input = bed.querySelector(`[name="${name}"]`);
            if (!oldFields.includes(name) && typeof saved.bed[name] === 'string') input.value = saved.bed[name];
        });
    }
    if (errorStep && bedMode) {
        // Server-flashed values belong to the active Bed form, not the song controls.
        ['purpose', 'mood', 'description', 'language', 'title'].forEach(name => {
            const songInput = field(name);
            const input = bed.querySelector(`[name="${name}"]`);
            if (input && oldFields.includes(name) && songInput && name !== 'language') input.value = songInput.value;
        });
    }
    const capture = (event, properties = {}) => fetch(root.dataset.eventUrl, {
        method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '', Accept: 'application/json'},
        body: JSON.stringify({event, event_id: eventId(), ...properties}), keepalive: true,
    }).catch(() => {});
    function state() {
        const result = {step: currentStep, furthest: furthestStep, language: selectedLanguage(), style: style.value, voice: selectedVoice(), lengths, lyricsTab, lyricsTopic: topic?.value || '', written, continued: decision.value === 'continued', bedMode, bed: {}};
        fields.forEach(name => { if (field(name)) result[name] = field(name).value; });
        ['purpose', 'mood', 'description', 'language', 'title'].forEach(name => { result.bed[name] = bed.querySelector(`[name="${name}"]`).value; });
        return result;
    }
    lyricsTab = writerEnabled && saved.lyricsTab === 'write' ? 'write' : 'have';
    written = saved.written === true && !!lyrics.value.trim() && !oldFields.includes('lyrics');
    if (topic && typeof saved.lyricsTopic === 'string') topic.value = saved.lyricsTopic;
    const persist = () => { if (!submitting) write(draftKey, state()); };
    function go(step, focus = true) {
        currentStep = Math.min(6, Math.max(1, Number(step)));
        furthestStep = Math.max(furthestStep, currentStep);
        wizard.querySelectorAll('[data-step]').forEach(panel => { panel.hidden = Number(panel.dataset.step) !== currentStep; });
        root.querySelectorAll('[data-step-target]').forEach(button => {
            const number = Number(button.dataset.stepTarget);
            button.disabled = number > furthestStep;
            button.classList.toggle('is-complete', number < currentStep);
            button.classList.toggle('is-current', number === currentStep);
            if (number === currentStep) button.setAttribute('aria-current', 'step'); else button.removeAttribute('aria-current');
        });
        root.querySelector('#create-v2-step-count').textContent = `Step ${currentStep} of 6`;
        root.querySelector('#create-v2-step-actions').hidden = currentStep === 6;
        root.querySelector('#create-v2-prev').hidden = currentStep === 1;
        if (currentStep === 5 && !lengths[selectedLanguage()]) {
            const available = lengthInputs.filter(input => !input.disabled);
            const best = available.find(input => wordCount <= wordLimits[input.value]) || available.at(-1);
            if (best) {
                restoreRadio('song_length', best.value);
                updateLength();
            }
        }
        updateReview();
        if (currentStep === 2) evaluateMismatch(false);
        persist();
        if (focus) {
            root.querySelector(`#create-v2-heading-${currentStep}`).focus({preventScroll: true});
            root.scrollIntoView({behavior: 'instant', block: 'start'});
        }
    }
    function setMode(isBed) {
        bedMode = isBed;
        wizard.disabled = isBed; wizard.hidden = isBed;
        bed.disabled = !isBed; bed.hidden = !isBed;
        form.action = isBed ? form.dataset.bedAction : form.dataset.songAction;
        root.querySelector('#create-v2-progress').hidden = isBed;
        root.querySelector('#create-v2-page-title').textContent = isBed ? root.dataset.backgroundMusic : root.dataset.createSong;
        updateCost(); persist();
    }
    function updateCost() {
        const cost = Number(costs[selectedLength()]);
        form.dataset.actionCost = String(bedMode ? Number(form.dataset.bedCost) : cost);
        form.querySelector('[name=quoted_cost]').value = form.dataset.actionCost;
        root.querySelector('#create-v2-uses-balance').textContent = root.dataset.usesTemplate.replace('__CREDITS__', cost).replace('__BALANCE__', Math.max(0, Number(form.dataset.spendableBalance) - cost));
    }
    function updateWordGuidance() {
        const target = lengthInputs.find(input => wordCount <= wordLimits[input.value]);
        const fitText = target ? wordFit.dataset.fit.replace('__LENGTH__', wordLengths[target.value]) : wordFit.dataset.long;
        wordFit.textContent = fitText.replace('__COUNT__', wordCount);
        wordFit.hidden = wordCount === 0;

        const chosen = selectedLength();
        wordWarning.hidden = wordCount <= wordLimits[chosen];
        if (wordWarning.hidden) return;
        wordWarningText.textContent = chosen === '30'
            ? '30 seconds will use the first ' + fittingLyricLines(lyrics.value, wordLimits[30]) + ' lines of your lyrics. Choose 60 seconds to use more.'
            : wordWarningText.dataset.template.replace('__LENGTH__', wordLengths[chosen]);
        const longer = lengthInputs.find(input => Number(input.value) > Number(chosen) && !input.disabled);
        chooseLonger.hidden = !longer;
        if (longer) {
            chooseLonger.dataset.length = longer.value;
            chooseLonger.textContent = chooseLongerLabels[longer.value];
        }
    }
    function updateLength() {
        const language = selectedLanguage();
        const ps = language === 'ps';
        const experimental = languageSupport[language] === 'experimental';
        const allowThreeMinutes = threeMinuteLanguages.includes(language);
        const longest = lengthInputs.find(input => input.value === '180');
        if (longest) {
            longest.disabled = !allowThreeMinutes;
            if (!allowThreeMinutes && longest.checked) restoreRadio('song_length', defaultLength(selectedLanguage()));
        }
        const writerLongest = root.querySelector('[data-writer-length="180"]');
        if (writerLongest) writerLongest.disabled = !allowThreeMinutes;
        root.querySelector('#create-v2-pashto').dataset.lengthSupport = languageSupport[language];
        root.querySelector('#create-v2-pashto-notice').hidden = !ps;
        root.querySelectorAll('[data-length-tag], [data-length-description]').forEach(label => {
            label.textContent = label.dataset.lengthDescription === '180' && !allowThreeMinutes
                ? 'Unavailable for this language.'
                : label.dataset[ps && label.dataset.lengthDescription ? 'pashto' : (experimental ? 'experimental' : 'standard')];
        });
        updateWordGuidance(); syncWriter(); updateCost(); updateReview();
    }
    function updateReview() {
        const styleLabel = style.selectedOptions[0]?.textContent || 'Let Shrang choose';
        const styleSummary = direction.value.trim() ? `${styleLabel} · ${direction.value.trim()}` : styleLabel;
        const values = {language: languages[selectedLanguage()].english, lyrics: lyrics.value.trim().split(/\r?\n/)[0] || 'Add your lyrics', style: styleSummary, voice: selectedVoiceInput()?.dataset.voiceLabel || {no_preference: 'Any voice', male: 'Male', female: 'Female'}[selectedVoice()], length: selectedLength() === '180' ? '3 minutes' : `${selectedLength()} seconds`};
        root.querySelectorAll('[data-review-value]').forEach(label => { label.textContent = values[label.dataset.reviewValue]; });
    }
    function updateStyles() {
        const previous = style.dataset.selected || style.value;
        const choices = {'': 'Let Shrang choose', ...styles[selectedLanguage()]};
        style.replaceChildren();
        const cards = root.querySelector('#create-v2-style-cards'); cards.replaceChildren();
        for (const [value, label] of Object.entries(choices)) {
            const option = document.createElement('option'); option.value = value; option.textContent = label; option.selected = value === previous; style.append(option);
            const button = document.createElement('button'); button.type = 'button'; button.className = 'create-v2__style-card'; button.dataset.styleChoice = value;
            const title = document.createElement('strong'); title.textContent = label;
            const subtitle = document.createElement('small'); subtitle.textContent = value ? `A ${label.toLowerCase()} arrangement for your song.` : 'Best match for your words';
            const check = document.createElement('span'); check.className = 'create-v2__check'; check.setAttribute('aria-hidden', 'true'); check.textContent = '✓';
            button.append(title, subtitle, check); cards.append(button);
        }
        style.dataset.selected = '';
        syncStyleCards(); updateDirectionChips();
        root.querySelector('#create-v2-style-subtitle').textContent = `Styles for ${languages[selectedLanguage()].english} songs`;
        const selectedCard = root.querySelector('#create-v2-selected-language');
        selectedCard.dataset.language = selectedLanguage();
        root.querySelector('#create-v2-selected-native').textContent = languages[selectedLanguage()].native;
        root.querySelector('#create-v2-selected-english').textContent = languages[selectedLanguage()].english;
        root.querySelector('#create-v2-lyrics-language-native').textContent = languages[selectedLanguage()].native;
        root.querySelector('#create-v2-lyrics-language-english').textContent = languages[selectedLanguage()].english;
        const lyricsHelp = root.querySelector('#create-v2-lyrics-language-help');
        lyricsHelp.textContent = lyricsHelp.dataset.template.replace('__LANGUAGE__', languages[selectedLanguage()].english);
        filterLanguages();
        updateLength();
    }
    const normalizeDirectionTerm = value => value.normalize('NFKC').trim().replace(/\s+/gu, ' ').toLocaleLowerCase();
    function syncDirectionChips() {
        const terms = direction.value.split(',').map(normalizeDirectionTerm);
        root.querySelectorAll('[data-sound-chip]').forEach(button => button.setAttribute('aria-pressed', String(terms.includes(normalizeDirectionTerm(button.dataset.soundChip)))));
    }
    function updateDirectionChips() {
        const language = selectedLanguage();
        const chips = ['ps', 'fa_af', 'fa_ir'].includes(language) ? ['Rubab', 'Tabla', 'Harmonium', 'Slow & emotional', 'Wedding', 'Upbeat']
            : ['ur', 'hi'].includes(language) ? ['Tabla', 'Harmonium', 'Sitar', 'Slow & emotional', 'Wedding', 'Upbeat']
            : language === 'ar' ? ['Oud', 'Qanun', 'Darbuka', 'Slow & emotional', 'Wedding', 'Upbeat']
            : ['Piano', 'Acoustic guitar', 'Strings', 'Drums', 'Slow & emotional', 'Upbeat'];
        const container = root.querySelector('#create-v2-direction-chips');
        container.replaceChildren();
        chips.forEach(text => {
            const button = document.createElement('button'); button.type = 'button'; button.className = 'sh-btn sh-btn--ghost create-v2__sound-chip';
            button.dataset.soundChip = text; button.textContent = `+ ${text}`; container.append(button);
        });
        syncDirectionChips();
    }
    function syncStyleCards() { root.querySelectorAll('[data-style-choice]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.styleChoice === style.value))); }
    function syncWriter() {
        if (!writerEnabled) return;
        const writingTab = lyricsTab === 'write';
        root.querySelector('#create-v2-writer').hidden = !writingTab;
        root.querySelector('#create-v2-lyrics-editor').hidden = writingTab && !lyrics.value.trim();
        root.querySelector('#create-v2-written').hidden = !written;
        for (const [tab, selected] of [['have', !writingTab], ['write', writingTab]]) {
            const button = root.querySelector(`#create-v2-tab-${tab}`);
            button.setAttribute('aria-selected', String(selected)); button.tabIndex = selected ? 0 : -1;
        }
        root.querySelectorAll('[data-writer-length]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.writerLength === selectedLength())));
        const button = root.querySelector('#create-v2-write');
        button.disabled = writing;
        button.setAttribute('aria-busy', String(writing));
        button.querySelector('[data-writing-spinner]').hidden = !writing;
        button.querySelector('[data-writing-text]').textContent = writing ? writerText.writing : (written ? writerText.again : writerText.button.replace('__LANGUAGE__', languages[selectedLanguage()].english));
    }
    if (writerEnabled) {
        const error = root.querySelector('#create-v2-writer-error');
        for (const tab of ['have', 'write']) {
            const button = root.querySelector(`#create-v2-tab-${tab}`);
            button.addEventListener('click', () => { lyricsTab = tab; syncWriter(); persist(); });
            button.addEventListener('keydown', event => {
                if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
                event.preventDefault();
                const next = event.key === 'Home' ? 'have' : event.key === 'End' ? 'write' : tab === 'have' ? 'write' : 'have';
                root.querySelector(`#create-v2-tab-${next}`).click(); root.querySelector(`#create-v2-tab-${next}`).focus();
            });
        }
        const updateTopicCount = () => { root.querySelector('#create-v2-topic-count').textContent = countLyricsCharacters(topic.value, config); };
        updateTopicCount();
        topic.addEventListener('input', () => { updateTopicCount(); error.hidden = true; topic.dataset.arabic = String(/\p{Script=Arabic}/u.test(topic.value)); persist(); });
        root.querySelectorAll('[data-writer-length]').forEach(button => button.addEventListener('click', () => {
            restoreRadio('song_length', button.dataset.writerLength);
            wizard.querySelector('[name="song_length"]:checked').dispatchEvent(new Event('change', {bubbles: true}));
        }));
        root.querySelector('#create-v2-write').addEventListener('click', async () => {
            if (writing || submitting) return;
            if (!topic.value.trim() || countLyricsCharacters(topic.value, config) > Number(topic.dataset.characterLimit)) { error.textContent = writerText.topic_error.replace(':max', topic.dataset.characterLimit); error.hidden = false; topic.focus(); return; }
            const snapshot = {language: selectedLanguage(), song_length: Number(selectedLength()), topic: topic.value.trim(), style: style.value, creative_direction: direction.value};
            const previous = lyrics.value;
            writing = true; error.hidden = true; syncWriter();
            const controller = new AbortController(); const timer = setTimeout(() => controller.abort(), (writerTimeouts[snapshot.song_length] + writerTimeoutMargin) * 1000);
            let publicFailure = null;
            try {
                const response = await fetch(root.dataset.lyricsUrl, {
                    method: 'POST', signal: controller.signal, credentials: 'same-origin',
                    headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''},
                    body: JSON.stringify(snapshot),
                });
                const result = await response.json();
                if (!response.ok && typeof result.error_code === 'string' && typeof result.message === 'string') publicFailure = result;
                if (!response.ok || typeof result.lyrics !== 'string' || !result.lyrics.trim()) throw new Error('lyrics_unavailable');
                if (selectedLanguage() !== snapshot.language || Number(selectedLength()) !== snapshot.song_length || lyrics.value !== previous || topic.value.trim() !== snapshot.topic || style.value !== snapshot.style || direction.value !== snapshot.creative_direction || bedMode) throw new Error('context_changed');
                // The page can predate an Admin limit edit; use the current server limit.
                if (Number.isSafeInteger(result.lyrics_max_chars) && result.lyrics_max_chars > 0) {
                    lyrics.dataset.characterLimit = String(result.lyrics_max_chars);
                    lyrics.removeAttribute('maxlength');
                    const limitLabel = root.querySelector('#create-v2-lyrics-limit');
                    if (limitLabel) limitLabel.textContent = String(result.lyrics_max_chars);
                    else {
                        const counter = root.querySelector('#create-v2-lyrics-count');
                        counter.parentElement.replaceChildren(counter, ' / ', String(result.lyrics_max_chars));
                    }
                }
                lyrics.value = result.lyrics; written = true; syncWriter();
                lyrics.dispatchEvent(new Event('input', {bubbles: true}));
                lyrics.focus();
            } catch {
                error.textContent = publicFailure?.message || writerText.error;
                const helpUrl = publicFailure?.help_url || error.dataset.defaultHelp;
                if (helpUrl && error.dataset.helpLabel) {
                    const link = document.createElement('a');
                    link.href = helpUrl;
                    link.textContent = error.dataset.helpLabel;
                    error.append(' ', link);
                }
                error.hidden = false;
            } finally {
                clearTimeout(timer); writing = false; syncWriter(); persist();
            }
        });
    }
    function updateLyrics() {
        wordCount = countLyricsWords(lyrics.value);
        updateWordGuidance();
        root.querySelector('#create-v2-lyrics-count').textContent = countLyricsCharacters(lyrics.value, config);
        lyrics.dir = 'auto'; lyrics.dataset.arabic = String(/\p{Script=Arabic}/u.test(lyrics.value));
        root.querySelector('#create-v2-lyrics-error').hidden = true;
        syncWriter(); updateReview();
    }
    function evaluateMismatch(track = true) {
        const detected = detectLyricsScript(lyrics.value, config, selectedLanguage());
        if (!isMismatch(detected, selectedLanguage(), config) || decision.value === 'continued') { mismatch.hidden = true; return null; }
        const pair = `${detected.script}:${selectedLanguage()}`;
        root.querySelector('#create-v2-mismatch-text').textContent = root.dataset.mismatchTemplate.replace('__DETECTED__', detected.label).replace('__SELECTED__', languages[selectedLanguage()].english);
        mismatch.hidden = false; mismatch.dataset.detected = detected.script;
        if (track && pair !== warnedPair) { warnedPair = pair; capture('language_mismatch_warning_shown', {detected_script: detected.script, selected_language: selectedLanguage()}); }
        return detected;
    }
    function validateLyrics() {
        const maximum = Number(lyrics.dataset.characterLimit);
        const tooLong = countLyricsCharacters(lyrics.value, config) > maximum;
        if (!lyrics.value.trim() || tooLong) {
            lyricsTab = 'have'; syncWriter(); go(2);
            const error = root.querySelector('#create-v2-lyrics-error');
            error.textContent = tooLong ? `Your lyrics are too long. Keep them within ${maximum} characters (pronunciation marks excluded).` : 'Please add your lyrics to continue.';
            error.hidden = false; lyrics.focus(); return false;
        }
        if (evaluateMismatch()) { go(2); mismatch.scrollIntoView({block: 'center'}); return false; }
        return true;
    }
    function changeLanguage() {
        restoreRadio('song_length', lengths[selectedLanguage()] || defaultLength(selectedLanguage()));
        decision.value = ''; updateStyles(); evaluateMismatch();
        capture('song_language_selected', {language: selectedLanguage()}); go(2);
    }
    languageInputs.forEach(input => {
        input.addEventListener('change', changeLanguage);
        input.closest('label').addEventListener('click', () => queueMicrotask(() => { if (currentStep === 1 && input.checked) changeLanguage(); }));
    });
    function selectLanguage(code) {
        restoreRadio('language', code);
        wizard.querySelector('[name="language"]:checked').dispatchEvent(new Event('change', {bubbles: true}));
    }
    function filterLanguages() {
        const normalize = value => value.normalize('NFKD').replace(/\p{M}/gu, '').toLocaleLowerCase().trim();
        const query = normalize(search.value);
        root.querySelectorAll('.create-v2__language-row').forEach(row => {
            row.hidden = row.querySelector('input').checked || !normalize(row.dataset.search).includes(query);
        });
        root.querySelector('#create-v2-language-empty').hidden = [...root.querySelectorAll('.create-v2__language-row')].some(row => !row.hidden);
    }
    search.addEventListener('input', filterLanguages);
    search.addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        const matches = [...root.querySelectorAll('.create-v2__language-row')].filter(row => !row.hidden);
        if (matches.length === 1) selectLanguage(matches[0].querySelector('input').value);
    });
    root.querySelector('#create-v2-style-cards').addEventListener('click', event => {
        const button = event.target.closest('[data-style-choice]'); if (!button) return;
        style.value = button.dataset.styleChoice; syncStyleCards(); updateReview(); persist();
    });
    style.addEventListener('change', () => { syncStyleCards(); persist(); updateReview(); });
    direction.addEventListener('input', () => {
        root.querySelector('#create-v2-direction-status').hidden = true;
        syncDirectionChips(); updateReview(); persist();
    });
    root.querySelector('#create-v2-direction-chips').addEventListener('click', event => {
        const button = event.target.closest('[data-sound-chip]'); if (!button) return;
        const term = button.dataset.soundChip;
        if (direction.value.split(',').map(normalizeDirectionTerm).includes(normalizeDirectionTerm(term))) return;
        const existing = direction.value.trim().replace(/[,\s]+$/u, '');
        const candidate = existing ? `${existing}, ${term}` : term;
        if (candidate.length > direction.maxLength) { root.querySelector('#create-v2-direction-status').hidden = false; return; }
        direction.value = candidate;
        direction.dispatchEvent(new Event('input', {bubbles: true}));
    });
    wizard.querySelectorAll('[name="voice"]').forEach(input => {
        input.addEventListener('change', () => go(5));
        input.closest('label').addEventListener('click', () => queueMicrotask(() => { if (currentStep === 4 && input.checked) go(5); }));
    });
    lengthInputs.forEach(input => input.addEventListener('click', () => {
        lengths[selectedLanguage()] = input.value;
        persist();
    }));
    lengthInputs.forEach(input => input.addEventListener('change', () => {
        lengths[selectedLanguage()] = input.value; updateLength(); persist();
        if (selectedLanguage() === 'ps') capture('pashto_option_selected', {language: 'ps', pashto_option: {30: 'dev_clip_30', 60: 'dev_pro_60', 180: 'dev_pro_180'}[input.value]});
    }));
    chooseLonger.addEventListener('click', () => {
        const longer = lengthInputs.find(input => input.value === chooseLonger.dataset.length);
        if (longer && !longer.disabled) {
            longer.click();
            longer.closest('label').scrollIntoView({block: 'nearest'});
        }
    });
    root.querySelector('#create-v2-shorten-lyrics').addEventListener('click', () => {
        go(2);
        lyrics.focus({preventScroll: true});
    });
    lyrics.addEventListener('input', () => { decision.value = ''; updateLyrics(); evaluateMismatch(); persist(); });
    root.querySelector('#create-v2-switch').addEventListener('click', () => {
        capture('mismatch_switched', {detected_script: mismatch.dataset.detected, selected_language: selectedLanguage()});
        decision.value = 'switched'; mismatch.hidden = true; search.value = ''; search.dispatchEvent(new Event('input')); go(1);
    });
    root.querySelector('#create-v2-continue').addEventListener('click', () => {
        const detected = evaluateMismatch(false); if (!detected) return;
        capture('mismatch_continued', {detected_script: detected.script, selected_language: selectedLanguage()}); decision.value = 'continued'; mismatch.hidden = true; persist();
    });
    root.querySelector('#create-v2-next').addEventListener('click', () => { if (currentStep !== 2 || validateLyrics()) go(currentStep + 1); });
    root.querySelector('#create-v2-prev').addEventListener('click', () => go(currentStep - 1));
    root.querySelector('#create-v2-top-back').addEventListener('click', () => { if (bedMode) setMode(false); else if (currentStep > 1) go(currentStep - 1); else window.location.assign(root.dataset.exitUrl); });
    root.querySelectorAll('[data-step-target]').forEach(button => button.addEventListener('click', () => go(button.dataset.stepTarget)));
    root.querySelectorAll('[data-edit-step]').forEach(button => button.addEventListener('click', () => go(button.dataset.editStep)));
    root.querySelector('#create-v2-open-bed').addEventListener('click', () => setMode(true));
    root.querySelector('#create-v2-close-bed').addEventListener('click', () => setMode(false));
    form.addEventListener('input', persist); form.addEventListener('change', persist);
    function closeDialog() { dialog.hidden = true; dialogTrigger?.focus(); }
    root.querySelector('#create-v2-credit-cancel').addEventListener('click', closeDialog);
    dialog.addEventListener('click', event => { if (event.target === dialog) closeDialog(); });
    dialog.addEventListener('keydown', event => {
        if (event.key === 'Escape') { event.preventDefault(); closeDialog(); }
        if (event.key === 'Tab') {
            const focusable = [...dialog.querySelectorAll('a, button')];
            if (event.shiftKey && document.activeElement === focusable[0]) { event.preventDefault(); focusable.at(-1).focus(); }
            else if (!event.shiftKey && document.activeElement === focusable.at(-1)) { event.preventDefault(); focusable[0].focus(); }
        }
    });
    root.addEventListener('submit', event => {
        if (event.target !== form) return;
        if (writing || submitting || (!bedMode && !validateLyrics())) { event.preventDefault(); event.stopImmediatePropagation(); return; }
        if (!bedMode && currentStep !== 6) { event.preventDefault(); event.stopImmediatePropagation(); go(Math.min(6, currentStep + 1)); return; }
        if (!form.checkValidity()) {
            event.preventDefault(); event.stopImmediatePropagation(); if (!bedMode) { go(6); root.querySelector('#create-v2-more-options').open = true; }
            const invalid = form.querySelector(':invalid');
            let details = invalid?.closest('details');
            while (details) { details.open = true; details = details.parentElement.closest('details'); }
            invalid?.focus(); return;
        }
        if (!quoteReady) {
            event.preventDefault(); event.stopImmediatePropagation();
            if (quoteRefreshing) return;
            quoteRefreshing = true;
            const oldCost = Number(form.dataset.actionCost), trigger = event.submitter;
            const message = root.querySelector('[data-pricing-message]');
            fetch(root.dataset.pricingUrl, {credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},signal:AbortSignal.timeout(10000)})
                .then(response => {if (!response.ok) throw new Error('pricing'); return response.json();})
                .then(data => {
                    [30,60,180].forEach(seconds => { costs[seconds] = data.prices['credit_cost_song_'+seconds];
                        const input = form.querySelector('[name=song_length][value="'+seconds+'"]');
                        input?.closest('label')?.querySelector('.create-v2__option-cost')?.replaceChildren(document.createTextNode(costs[seconds]+' credits'));
                    });
                    form.dataset.bedCost=data.prices.credit_cost_bed;form.dataset.spendableBalance=data.spendable;updateCost();
                    root.querySelector('#create-v2-bed-submit').textContent=root.dataset.bedPriceTemplate.replace('__CREDITS__',data.prices.credit_cost_bed);
                    root.querySelector('#create-v2-credit-balance').textContent=data.spendable+' credits';
                    quoteRefreshing=false;
                    if(Number(form.dataset.actionCost)>oldCost) {message.textContent=root.dataset.priceChanged;message.hidden=false;return;}
                    message.hidden=true;quoteReady=true;form.requestSubmit(trigger);
                }).catch(() => {quoteRefreshing=false;message.textContent=root.dataset.priceUnavailable;message.hidden=false;});
            return;
        }
        quoteReady=false;
        const cost = Number(form.dataset.actionCost);
        if (Number(form.dataset.spendableBalance) < cost) {
            event.preventDefault(); event.stopImmediatePropagation();
            root.querySelector('#create-v2-credit-required').textContent = `${cost} credits`; dialogTrigger = event.submitter; dialog.hidden = false; dialog.querySelector('[role="dialog"]').focus(); return;
        }
        if (bedMode) { finishSubmission(); event.stopImmediatePropagation(); }
    }, true);
    function finishSubmission() {
        write(draftKey + '.pending', state());
        try { sessionStorage.removeItem(draftKey); } catch { /* Optional storage. */ }
        submitting = true; form.setAttribute('aria-busy', 'true');
        const button = bedMode ? root.querySelector('#create-v2-bed-submit') : submit;
        button.disabled = true;
        if (bedMode) button.textContent = 'Creating…';
        else { button.querySelector('[data-submit-text]').textContent = 'Creating…'; button.querySelector('[data-spinner]').removeAttribute('hidden'); }
    }
    form.addEventListener('submit', event => { if (!event.defaultPrevented) finishSubmission(); });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        submitting = false; form.removeAttribute('aria-busy'); submit.disabled = false; submit.querySelector('[data-submit-text]').textContent = root.dataset.createSong; submit.querySelector('[data-spinner]').setAttribute('hidden', '');
        root.querySelector('#create-v2-bed-submit').disabled = false;
        root.querySelector('#create-v2-bed-submit').textContent = bedSubmitText;
    });
    updateStyles(); updateLyrics(); evaluateMismatch(false); setMode(bedMode); go(currentStep, false);
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        const root = document.querySelector('#create-v2');
        if (root) initCreateV2(root);
    });
}
