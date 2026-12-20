@props(['clip'])
@if($clip->files_expired_at)
    <p class="sh-text-muted">{{ __('ui.components_labels.expired_files_deleted') }}</p>
@elseif($clip->file_expiry_started_at)
    <p class="sh-text-muted">{{ __('ui.components_labels.file_expiry_in_progress') }}</p>
@endif
