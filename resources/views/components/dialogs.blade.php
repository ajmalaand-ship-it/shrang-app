<dialog id="sh-action-dialog" class="sh-action-dialog" aria-labelledby="sh-action-title" aria-describedby="sh-action-message">
    <h2 id="sh-action-title" class="sh-heading">Confirm action</h2>
    <p id="sh-action-message" class="sh-action-dialog__message"></p>
    <div id="sh-copy-field" hidden>
        <label class="sh-label" for="sh-copy-link">Copy this link:</label>
        <input id="sh-copy-link" class="sh-input" type="text" readonly dir="ltr">
        <button id="sh-copy-select" class="sh-btn sh-btn--ghost" type="button">Select link</button>
    </div>
    <div class="studio-dialog__actions">
        <button id="sh-action-cancel" class="sh-btn sh-btn--ghost" type="button">Cancel</button>
        <button id="sh-action-confirm" class="sh-btn sh-btn--danger" type="button">Confirm</button>
    </div>
</dialog>
<script src="{{ asset('js/shrang-ui.js') }}?v={{ filemtime(public_path('js/shrang-ui.js')) }}" defer></script>
