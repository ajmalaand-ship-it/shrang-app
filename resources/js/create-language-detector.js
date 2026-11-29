export function detectLyricsScript(text, config, selected = null) {
    const letters = text.match(/\p{L}/gu) || [];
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
    const form = root.querySelector('#create-v2-song-form');
    const lyrics = root.querySelector('#create-v2-lyrics');
    const style = root.querySelector('#create-v2-style');
    const mismatch = root.querySelector('#create-v2-mismatch');
    const mismatchText = root.querySelector('#create-v2-mismatch-text');
    const switchButton = root.querySelector('#create-v2-switch');
    const continueButton = root.querySelector('#create-v2-continue');
    const decision = root.querySelector('#create-v2-mismatch-decision');
    const pashto = root.querySelector('#create-v2-pashto');
    // Keep an explicit duration choice when this tab reloads/reopens Create.
    // Server-flashed input wins after validation; fresh forms still default to 30s.
    const modeStorageKey = 'shrang.createV2.pashtoMode';
    try {
        const savedMode = sessionStorage.getItem(modeStorageKey);
        if (!pashto.dataset.oldMode && ['dev_clip_30', 'dev_pro_60'].includes(savedMode)) {
            form.querySelector(`input[name="pashto_mode"][value="${savedMode}"]`).checked = true;
        }
    } catch { /* The native radios still work when browser storage is unavailable. */ }
    let acknowledgedPair = null;
    let warnedPair = null;

    const selectedLanguage = () => form.querySelector('input[name="language"]:checked')?.value || 'en';
    const selectedLabel = () => form.querySelector('input[name="language"]:checked')?.closest('label')?.querySelector('.create-v2__language-english')?.textContent.trim() || 'English';
    const capture = (event, properties = {}) => fetch(root.dataset.eventUrl, {
        method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '', 'Accept': 'application/json'},
        body: JSON.stringify({event, event_id: eventId(), ...properties}), keepalive: true,
    }).catch(() => {});

    function updateStyles() {
        const language = selectedLanguage();
        const previous = style.dataset.selected || style.value;
        style.replaceChildren();
        for (const [value, label] of Object.entries(styles[language] || {})) {
            const option = document.createElement('option');
            option.value = value; option.textContent = label; option.selected = value === previous;
            style.append(option);
        }
        style.dataset.selected = '';
        pashto.hidden = language !== 'ps';
        root.querySelectorAll('input[name="pashto_mode"]').forEach(input => { input.disabled = language !== 'ps'; });
        lyrics.dir = ['ps', 'fa_af', 'fa_ir', 'ur', 'ar'].includes(language) ? 'rtl' : 'ltr';
    }

    function evaluateMismatch(track = true) {
        const selected = selectedLanguage();
        const detected = detectLyricsScript(lyrics.value, config, selected);
        const pair = detected ? `${detected.script}:${selected}` : null;
        if (!isMismatch(detected, selected, config) || acknowledgedPair === pair) {
            mismatch.hidden = true;
            return null;
        }
        mismatchText.textContent = root.dataset.mismatchTemplate.replace('__DETECTED__', detected.label).replace('__SELECTED__', selectedLabel());
        switchButton.textContent = root.dataset.switchTemplate;
        continueButton.textContent = root.dataset.continueTemplate;
        mismatch.hidden = false;
        mismatch.dataset.detected = detected.script;
        if (track && warnedPair !== pair) {
            warnedPair = pair;
            capture('language_mismatch_warning_shown', {detected_script: detected.script, selected_language: selected});
        }
        return {detected, selected, pair};
    }

    form.querySelectorAll('input[name="language"]').forEach(input => input.addEventListener('change', () => {
        acknowledgedPair = null; decision.value = ''; updateStyles(); evaluateMismatch();
        capture('song_language_selected', {language: selectedLanguage()});
    }));
    root.querySelectorAll('input[name="pashto_mode"]').forEach(input => input.addEventListener('change', () => {
        if (input.checked) {
            try { sessionStorage.setItem(modeStorageKey, input.value); } catch { /* Optional tab memory. */ }
            capture('pashto_option_selected', {language: 'ps', pashto_option: input.value});
        }
    }));
    lyrics.addEventListener('input', () => {
        root.querySelector('#create-v2-lyrics-count').textContent = lyrics.value.length;
        acknowledgedPair = null; decision.value = ''; evaluateMismatch();
    });
    switchButton.addEventListener('click', () => {
        capture('mismatch_switched', {detected_script: mismatch.dataset.detected, selected_language: selectedLanguage()});
        decision.value = 'switched';
        mismatch.hidden = true;
        form.querySelector('.create-v2__language-section').scrollIntoView({behavior: 'smooth', block: 'center'});
        form.querySelector('input[name="language"]:checked')?.focus({preventScroll: true});
    });
    continueButton.addEventListener('click', () => {
        const state = evaluateMismatch(false); if (!state) return;
        acknowledgedPair = state.pair; decision.value = 'continued'; mismatch.hidden = true;
        capture('mismatch_continued', {detected_script: state.detected.script, selected_language: state.selected});
    });
    form.addEventListener('submit', event => {
        if (evaluateMismatch(false)) { event.preventDefault(); mismatch.scrollIntoView({behavior: 'smooth', block: 'center'}); return; }
        enforceCredits(event, form);
        if (!event.defaultPrevented) {
            try { sessionStorage.removeItem(modeStorageKey); } catch { /* Optional tab memory. */ }
        }
    });

    root.querySelectorAll('form[data-action-cost]').forEach(candidate => {
        if (candidate !== form) candidate.addEventListener('submit', event => enforceCredits(event, candidate));
    });
    function enforceCredits(event, candidate) {
        const required = Number(candidate.dataset.actionCost || 0);
        if (Number(candidate.dataset.spendableBalance || 0) >= required) return;
        event.preventDefault();
        root.querySelector('#create-v2-credit-required').textContent = `${required} credits`;
        root.querySelector('#create-v2-credit-backdrop').hidden = false;
    }
    root.querySelector('#create-v2-credit-cancel').addEventListener('click', () => { root.querySelector('#create-v2-credit-backdrop').hidden = true; });

    updateStyles();
    root.querySelector('#create-v2-lyrics-count').textContent = lyrics.value.length;
    evaluateMismatch(false);
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        const root = document.querySelector('#create-v2');
        if (root) initCreateV2(root);
    });
}
