<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-pashto-preparation]').forEach(function (panel) {
        var form = panel.closest('form');
        var original = form.querySelector('[name="lyrics"]');
        var singing = panel.querySelector('[name="singing_version"]');
        var mode = panel.querySelector('[name="pronunciation_mode"]');
        var build = panel.querySelector('[data-prepare]');
        var status = panel.querySelector('[data-preparation-status]');
        var language = form.querySelector('[name="language"]');
        var replace = panel.querySelector('[data-replace-draft]');
        var replaceLabel = panel.querySelector('[data-replace-label]');
        replaceLabel.hidden = !singing.value;
        var revision = 0;
        var busy = false;
        var validOriginal = null;
        var validSinging = null;
        var setMode = function (value) { mode.value = value; mode.dispatchEvent(new Event('change', {bubbles:true})); };
        singing.addEventListener('input', function () {
            revision++; replace.checked = false; replaceLabel.hidden = !singing.value;
            setMode('manual');
            status.textContent = 'Your edited Singing Version will be used exactly as entered.';
        });
        original.addEventListener('input', function () {
            revision++;
            if (mode.value === 'automatic') status.textContent = 'Original lyrics changed. Prepare and review again, or choose Original or Manual.';
        });
        build.addEventListener('click', async function () {
            if (busy || !original.value.trim() || (language && language.value !== 'ps')) return;
            if (singing.value && (mode.value === 'manual' || singing.value !== validSinging) && !replace.checked) {
                status.textContent = 'To replace your current draft, enable Replace current Singing Version and prepare again.';
                replaceLabel.hidden = false; replace.focus(); return;
            }
            var startRevision = revision;
            var source = original.value;
            var previousDraft = singing.value;
            var previousMode = mode.value;
            busy = true; build.disabled = true; panel.setAttribute('aria-busy', 'true');
            status.textContent = 'Preparing pronunciation for review…';
            try {
                var response = await fetch(@json(route('create.pronunciation-preview')), {
                    method:'POST', headers:{'Content-Type':'application/json','X-CSRF-TOKEN':@json(csrf_token()),'Accept':'application/json'},
                    body:JSON.stringify({lyrics:source,language:'ps'})
                });
                if (!response.ok) throw new Error('unavailable');
                var data = await response.json();
                if (typeof data.singing_version !== 'string') throw new Error('invalid');
                if (revision !== startRevision || original.value !== source || singing.value !== previousDraft || mode.value !== previousMode || (language && language.value !== 'ps')) {
                    status.textContent = 'Your input changed while preparing. Your edits were kept; prepare again when ready.';
                    return;
                }
                singing.value = data.singing_version; replace.checked = false; replaceLabel.hidden = !singing.value;
                validOriginal = source; validSinging = data.singing_version; setMode('automatic');
                status.textContent = 'Prepared. Review and correct the Singing Version before generating.';
            } catch (_) {
                status.textContent = 'Preparation unavailable. Your text is unchanged. Choose Original or edit a Singing Version to continue.';
            } finally {
                busy = false; build.disabled = false; panel.removeAttribute('aria-busy');
            }
        });
        form.addEventListener('submit', function (event) {
            if ((!language || language.value === 'ps') && mode.value === 'automatic' && (busy || validOriginal !== original.value || validSinging !== singing.value)) {
                event.preventDefault(); event.stopImmediatePropagation();
                status.textContent = 'Prepare and review the Singing Version for these lyrics, or choose Original or Manual.';
                build.focus();
            }
        }, true);
    });
});
</script>
