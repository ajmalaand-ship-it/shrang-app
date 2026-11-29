const scriptCount = (text, expression) => (text.match(expression) || []).length;

export function detectLyricsLanguage(text, config) {
    const latin = scriptCount(text, /\p{Script=Latin}/gu);
    const devanagari = scriptCount(text, /\p{Script=Devanagari}/gu);
    const arabic = scriptCount(text, /\p{Script=Arabic}/gu);
    const total = latin + devanagari + arabic;
    const minimum = config.minimumLetters ?? 3;
    const dominance = config.dominance ?? 0.7;
    if (total < minimum) return null;
    if (devanagari >= minimum && devanagari / total >= dominance) return result('hi', config);
    if (latin >= minimum && latin / total >= dominance) return result('en', config);
    if (arabic < minimum || arabic / total < dominance) return null;
    for (const language of ['ps', 'ur', 'ar', 'fa']) {
        if ([...config.hints[language]].some(letter => text.includes(letter))) return result(language, config);
    }
    return null;
}

export function isMismatch(detected, selected, config) {
    if (!detected) return false;
    if (detected.language === 'fa') return !config.persianFamily.includes(selected);
    return detected.language !== selected;
}

function result(language, config) {
    return { language, label: config.labels[language] };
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
        const detected = detectLyricsLanguage(lyrics.value, config);
        const selected = selectedLanguage();
        const pair = detected ? `${detected.language}:${selected}` : null;
        if (!isMismatch(detected, selected, config) || acknowledgedPair === pair) {
            mismatch.hidden = true;
            return null;
        }
        mismatchText.textContent = root.dataset.mismatchTemplate.replace('__DETECTED__', detected.label).replace('__SELECTED__', selectedLabel());
        switchButton.textContent = root.dataset.switchTemplate.replace('__LANGUAGE__', detected.label);
        continueButton.textContent = root.dataset.continueTemplate.replace('__LANGUAGE__', selectedLabel());
        mismatch.hidden = false;
        mismatch.dataset.detected = detected.language;
        if (track && warnedPair !== pair) {
            warnedPair = pair;
            capture('language_mismatch_warning_shown', {detected_language: detected.language, selected_language: selected});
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
        const detected = mismatch.dataset.detected;
        const target = detected === 'fa' ? 'fa_af' : detected;
        const input = form.querySelector(`input[name="language"][value="${target}"]`);
        if (input) { capture('mismatch_switched', {detected_language: detected, selected_language: selectedLanguage()}); input.checked = true; input.dispatchEvent(new Event('change', {bubbles: true})); }
    });
    continueButton.addEventListener('click', () => {
        const state = evaluateMismatch(false); if (!state) return;
        acknowledgedPair = state.pair; decision.value = 'continued'; mismatch.hidden = true;
        capture('mismatch_continued', {detected_language: state.detected.language, selected_language: state.selected});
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
