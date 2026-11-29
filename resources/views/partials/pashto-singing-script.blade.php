@if(app(\App\Services\AdminSettingsService::class)->pashtoPreparationEnabled())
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
        var languageControls = form.querySelectorAll('[name="language"]');
        var replace = panel.querySelector('[data-replace-draft]');
        var replaceLabel = panel.querySelector('[data-replace-label]');
        var bypass = panel.querySelector('[data-original-bypass]');
        var review = panel.querySelector('[data-review]');
        var revision = 0, busy = false, submitted = false;
        var validOriginal = null, validSinging = null;
        var savedMode = mode.value === 'manual' ? 'manual' : 'automatic';
        var isPashto = function () {
            if (!language) return true;
            var selected = language.type === 'radio' ? form.querySelector('[name="language"]:checked') : language;
            return selected && selected.value === 'ps';
        };
        function sync() {
            mode.disabled = !isPashto(); singing.disabled = !isPashto();
            replaceLabel.hidden = !singing.value;
            singing.required = isPashto() && mode.value === 'manual';
            if (bypass.checked) status.textContent = 'Original bypass is enabled. Turn it off in Advanced options to improve pronunciation automatically.';
        }
        function setMode(value) { mode.value = value; mode.dispatchEvent(new Event('change', {bubbles:true})); sync(); }
        singing.addEventListener('input', function () {
            revision++; replace.checked = false; bypass.checked = false;
            savedMode = 'manual'; setMode('manual');
            status.textContent = 'Your edited Singing Version will be used exactly as entered.';
        });
        original.addEventListener('input', function () {
            revision++;
            if (mode.value === 'automatic') status.textContent = 'The complete updated poem will be prepared when you generate or prepare a preview.';
        });
        languageControls.forEach(function (control) { control.addEventListener('change', function () { revision++; sync(); }); });
        bypass.addEventListener('change', function () {
            revision++;
            if (bypass.checked) { savedMode = mode.value === 'manual' ? 'manual' : 'automatic'; setMode('original'); }
            else { setMode(savedMode); status.textContent = mode.value === 'manual' ? 'Your manual Singing Version is kept.' : 'Automatic Pashto pronunciation is enabled.'; }
        });
        async function preparePreview() {
            if (busy || !original.value.trim() || !isPashto() || bypass.checked) return false;
            if (mode.value === 'automatic' && validOriginal === original.value && validSinging === singing.value) return true;
            if (singing.value && mode.value === 'manual' && !replace.checked) {
                review.open = true;
                status.textContent = 'Enable Replace current Singing Version to explicitly replace your manual corrections.';
                replace.focus(); return false;
            }
            var startRevision = revision, source = original.value, previousDraft = singing.value, previousMode = mode.value;
            busy = true; build.disabled = true; panel.setAttribute('aria-busy', 'true');
            status.textContent = 'Preparing every line of the poem…';
            try {
                var response = await fetch(@json(route('create.pronunciation-preview')), {
                    method:'POST', headers:{'Content-Type':'application/json','X-CSRF-TOKEN':@json(csrf_token()),'Accept':'application/json'},
                    body:JSON.stringify({lyrics:source,language:'ps'})
                });
                if (!response.ok) throw new Error('unavailable');
                var data = await response.json();
                if (typeof data.singing_version !== 'string') throw new Error('invalid');
                if (revision !== startRevision || original.value !== source || singing.value !== previousDraft || mode.value !== previousMode || !isPashto() || bypass.checked) {
                    status.textContent = 'Your input changed during preparation. Your edits were kept; generate or preview again when ready.';
                    return false;
                }
                singing.value = data.singing_version; replace.checked = false;
                validOriginal = source; validSinging = data.singing_version; savedMode = 'automatic'; setMode('automatic');
                status.textContent = 'The complete Singing Version is ready. Review is optional; your original stays unchanged.';
                return true;
            } catch (_) {
                status.textContent = 'Preparation unavailable. No song was submitted. Your text is unchanged; you can edit a Singing Version or use the Advanced original bypass.';
                review.open = true; return false;
            } finally { busy = false; build.disabled = false; panel.removeAttribute('aria-busy'); }
        }
        build.addEventListener('click', function () { preparePreview(); });
        form.addEventListener('submit', async function (event) {
            if (!isPashto()) return;
            if (submitted || busy) { event.preventDefault(); event.stopImmediatePropagation(); return; }
            var cost = Number(form.dataset.actionCost || form.dataset.regenerationCost || 0);
            var balance = Number(form.dataset.spendableBalance || 0);
            if (cost > 0 && balance < cost) return; // Existing credit dialog owns this case; no preparation request.
            if (mode.value !== 'automatic' || (validOriginal === original.value && validSinging === singing.value)) { submitted = true; return; }
            event.preventDefault(); event.stopImmediatePropagation();
            var submitter = event.submitter;
            if (await preparePreview()) form.requestSubmit(submitter || undefined);
        }, true);
        sync();
        if (!bypass.checked) status.textContent = mode.value === 'manual' ? 'Your previous manual Singing Version is kept. No automatic rebuild will overwrite it.' : 'Automatic pronunciation is enabled. Generate normally, or prepare a preview to review first.';
    });
});
</script>

@endif
