<div data-poem-language class="sh-notice" role="status" hidden
     data-url="{{ route('create.lyrics.language') }}" data-line="{{ __('poem_language.line') }}" data-ask="{{ __('poem_language.ask') }}">
    <span></span>
    <button type="button" class="sh-btn sh-btn--ghost sh-btn--sm">{{ __('ui.create_v2.lyrics_language_change') }}</button>
    <select class="sh-input" hidden aria-label="{{ __('poem_language.language') }}">
        <option value="">{{ __('poem_language.ask') }}</option>
        @foreach(app(\App\Services\LanguageService::class)->generationLanguages() as $code=>$name)
            <option value="{{ $code }}">{{ $name['english'] }}</option>
        @endforeach
    </select>
    <input type="hidden" name="language_choice" disabled>
    <input type="hidden" name="language_from" disabled>
</div>
<script>
(() => {
    const panel = document.currentScript.previousElementSibling;
    const change = panel.querySelector('button'), select = panel.querySelector('select');
    const choice = panel.querySelector('[name=language_choice]'), from = panel.querySelector('[name=language_from]');
    const home = panel.parentNode, anchor = panel.nextSibling;
    panel.setup = (lyrics, current, apply) => {
        let checked, pending, resume;
        panel.resetDecision = () => {
            checked = pending = resume = null;
            choice.disabled = from.disabled = panel.hidden = select.hidden = true;
        };
        lyrics.addEventListener('input', panel.resetDecision);
        change.onclick = () => {
            select.hidden = false;
            select.focus();
        };
        select.onchange = () => {
            if (!select.value) return;
            choice.value = select.value;
            choice.disabled = false;
            apply(choice.value);
            panel.hidden = true;
            const next = resume;
            resume = null;
            next?.();
        };
        panel.ready = () => checked === lyrics.value && !resume;
        panel.check = async next => {
            const text = lyrics.value, language = current();
            if (checked === text) return resume ? select.focus() : next();
            if (pending === text) return;
            panel.resetDecision();
            pending = text;
            let result;
            try {
                const response = await fetch(panel.dataset.url, {
                    method:'POST', headers:{'Content-Type':'application/json', Accept:'application/json',
                        'X-CSRF-TOKEN':lyrics.form.querySelector('[name=_token]').value},
                    body:JSON.stringify({lyrics:text, language}), signal:AbortSignal.timeout(6000)
                });
                if (response.ok) result = await response.json();
            } catch { /* Submission checks the same words again. */ }
            if (pending !== text || lyrics.value !== text || current() !== language) return;
            pending = null;
            checked = text;
            if (!result) return next();
            if (!result.ask && result.language === language) return next();
            from.value = language;
            from.disabled = false;
            panel.hidden = false;
            change.hidden = result.ask;
            select.hidden = !result.ask;
            for (const option of select.options) option.hidden = result.ask ? !['','fa_af','fa_ir'].includes(option.value) : !option.value;
            select.value = result.ask ? '' : result.language;
            panel.querySelector('span').textContent = result.ask ? panel.dataset.ask :
                panel.dataset.line.replaceAll(':language', select.selectedOptions[0].text);
            if (result.ask) {
                lyrics.after(panel);
                resume = next;
                select.focus();
                return;
            }
            home.insertBefore(panel, anchor);
            apply(result.language);
            next();
        };
    };
    const legacy = document.querySelector('#song-lyrics');
    if (legacy) {
        const language = document.querySelector('#song-language');
        panel.setup(legacy, () => language.value, code => {
            language.value = code;
            language.dispatchEvent(new Event('change', {bubbles:true}));
        });
        language.addEventListener('change', event => {
            if (event.isTrusted) panel.resetDecision();
        });
        legacy.addEventListener('change', () => panel.check(() => {}));
        legacy.form.addEventListener('submit', event => {
            if (!legacy.value.trim() || panel.ready()) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            panel.check(() => {});
        }, true);
    }
})();
</script>
