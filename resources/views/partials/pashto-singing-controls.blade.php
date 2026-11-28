<div class="sh-field" id="{{ $panelId }}" data-pashto-preparation>
    <label class="sh-label">Automatic Pashto pronunciation</label>
    <input type="hidden" id="{{ $modeId }}" name="pronunciation_mode" value="{{ $selectedMode }}">
    <p class="sh-text-muted">Generating prepares Pashto pronunciation automatically first. Your original lyrics stay unchanged. You can review or correct the Singing Version below.</p>
    <p class="sh-text-muted">A new preparation may incur an AI provider cost. Preparation does not deduct song credits. Valid unchanged versions are reused. No request is made while typing.</p>
    <p class="sh-text-muted" role="status" aria-live="polite" data-preparation-status></p>
    <details data-review @if($selectedMode === 'manual') open @endif>
        <summary>Review or edit Singing Version (optional)</summary>
        <label class="sh-label" for="{{ $singingId }}">Pashto Singing Version</label>
        <textarea id="{{ $singingId }}" name="singing_version" class="sh-textarea sh-textarea--rtl" dir="rtl" rows="5" maxlength="{{ $maximumLyrics }}">{{ $selectedSinging }}</textarea>
        <button type="button" class="sh-btn sh-btn--ghost" data-prepare>Prepare preview</button>
        <label class="sh-check-label" data-replace-label hidden><input type="checkbox" data-replace-draft> Replace current Singing Version</label>
    </details>
    <details data-pronunciation-advanced>
        <summary>Advanced pronunciation options</summary>
        <label class="sh-check-label"><input type="checkbox" data-original-bypass @checked($selectedMode === 'original')> Use original lyrics without pronunciation preparation</label>
        <p class="sh-text-muted">This bypass preserves the original spelling for comparison or when you prefer it. Pronunciation improvement is skipped. Existing recordings are kept.</p>
    </details>
</div>
