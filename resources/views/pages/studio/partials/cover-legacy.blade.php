<form method="POST" action="{{ route('studio.cover.upload', $clip) }}" enctype="multipart/form-data" class="studio-cover-upload-form--empty">
    @csrf
    <label for="cover_file" class="sh-label">{{ __('ui.studio.cover_tab_upload') }}</label>
    <input type="file" name="cover_file" id="cover_file" accept=".jpg,.jpeg,.png,.webp" class="sh-input" required>
    <button type="submit" class="sh-btn sh-btn--ghost sh-btn--sm">{{ __('ui.studio.upload_cover_btn') }}</button>
    @error('cover_file') <p class="sh-field-error">{{ $message }}</p> @enderror
</form>
