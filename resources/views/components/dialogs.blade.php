<dialog id="sh-action-dialog" data-labels="{{ json_encode([
    'copy_manually' => __('ui.dialog_messages.copy_manually'),
    'copy' => __('ui.dialog_messages.copy_link'),
    'confirm' => __('ui.components_labels.confirm_action'),
    'close' => __('ui.common.close'),
    'cancel' => __('ui.common.cancel'),
], JSON_THROW_ON_ERROR) }}" class="sh-action-dialog" aria-labelledby="sh-action-title" aria-describedby="sh-action-message">
    <h2 id="sh-action-title" class="sh-heading">{{ __('ui.components_labels.confirm_action') }}</h2>
    <p id="sh-action-message" class="sh-action-dialog__message"></p>
    <div id="sh-copy-field" hidden>
        <label class="sh-label" for="sh-copy-link">{{ __('ui.components_labels.copy_this_link') }}</label>
        <input id="sh-copy-link" class="sh-input" type="text" readonly dir="ltr">
        <button id="sh-copy-select" class="sh-btn sh-btn--ghost" type="button">{{ __('ui.components_labels.select_link') }}</button>
    </div>
    <div class="studio-dialog__actions">
        <button id="sh-action-cancel" class="sh-btn sh-btn--ghost" type="button">{{ __('ui.common.cancel') }}</button>
        <button id="sh-action-confirm" class="sh-btn sh-btn--danger" type="button">{{ __('ui.components_labels.confirm') }}</button>
    </div>
</dialog>
<script src="{{ asset('js/shrang-ui.js') }}?v={{ filemtime(public_path('js/shrang-ui.js')) }}" defer></script>
