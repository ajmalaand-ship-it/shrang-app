{{-- COVER IMAGE --}}
<div class="sh-card studio-cover-card studio-cover-card--v2" id="studio-cover-options">
    <div class="sh-card__header studio-section-header">
        <span class="studio-section-title">
            <svg class="studio-section-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="17" height="17"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
            {{ __('ui.studio.cover_heading') }}
        </span>
        <span class="studio-section-status studio-section-status--{{ $coverState }}" data-cover-options-status>
            {{ $assetStatusLabels['cover'] }}
            @if($coverJob && in_array($coverJob->status, ['pending', 'running']))<a href="{{ route('progress.show', $coverJob) }}">{{ __('ui.progress.view') }}</a>@endif
        </span>
    </div>

    <div class="sh-card__body">

        @if($coverAsset)
        <div class="studio-cover-current-panel">
            <div class="studio-cover-thumb">
                <img src="{{ $coverAsset->delivery_url }}" alt="{{ $displayTitle }}">
            </div>
            <div class="studio-cover-current-info">
                <div class="studio-cover-current-title">{{ __('ui.studio.current_cover_image') }}</div>
                <p class="studio-cover-current-help">{{ __('ui.studio.cover_current_short_help') }}</p>
                <div class="studio-cover-actions-row">
                    <form method="POST" action="{{ route('studio.cover.upload', $clip) }}" enctype="multipart/form-data" class="studio-cover-quick-replace">
                        @csrf
                        <input type="file" name="cover_file" id="cover_file_replace" accept=".jpg,.jpeg,.png,.webp" class="studio-cover-upload-input js-cover-replace">
                        <label for="cover_file_replace" class="sh-btn sh-btn--ghost sh-btn--sm studio-cover-replace-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="15" height="15"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                            {{ __('ui.studio.replace_cover_btn') }}
                        </label>
                        <span class="studio-cover-upload-name" id="cover-replace-name"></span>
                        <button type="submit" class="sh-btn sh-btn--primary sh-btn--sm studio-cover-replace-submit">{{ __('ui.studio.upload_cover_btn') }}</button>
                    </form>
                    <form method="POST" action="{{ route('studio.cover.delete', $clip) }}" class="studio-cover-delete-form" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, '{{ __('ui.studio.delete_cover_confirm') }}');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="studio-cover-delete-text">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="14" height="14"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                            {{ __('ui.studio.delete_cover_btn') }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <div class="studio-cover-divider"></div>
        @endif

        {{-- Tabs --}}
        <div class="studio-cover-tabs" role="tablist">
            <button type="button" class="studio-cover-tab" data-cover-tab="upload">{{ __('ui.studio.cover_tab_upload') }}</button>
            <button type="button" class="studio-cover-tab is-active" data-cover-tab="ai">{{ __('ui.studio.cover_tab_ai') }}</button>
        </div>

        {{-- Upload Image tab --}}
        <div class="studio-cover-tabpane" data-cover-pane="upload" hidden>
            <form method="POST" action="{{ route('studio.cover.upload', $clip) }}" enctype="multipart/form-data" class="studio-cover-upload-form--empty">
                @csrf
                <input type="file" name="cover_file" id="cover_file" accept=".jpg,.jpeg,.png,.webp" class="studio-cover-upload-input js-cover-input" data-name-target="cover-file-name">
                <label for="cover_file" class="studio-video-upload-zone">
                    <span class="studio-video-upload-icon">↑</span>
                    <span class="studio-video-upload-title">{{ __('ui.studio.cover_drop_title') }}</span>
                    <span class="studio-video-upload-sub" id="cover-file-name">{{ __('ui.studio.cover_format_hint') }}</span>
                </label>
                <button type="submit" class="sh-btn sh-btn--primary sh-btn--sm studio-cover-upload-submit" disabled>
                    {{ __('ui.studio.upload_cover_btn') }}
                </button>
                @error("cover_file")
                    <p class="sh-field-error studio-cover-error">{{ $message }}</p>
                @enderror
            </form>
        </div>

        {{-- Generate With AI tab --}}
        @php($progressCover = session('progress_cover', []))
        <div class="studio-cover-tabpane" data-cover-pane="ai">
            <button type="button" class="sh-btn sh-btn--ghost" data-new-cover @if($automaticPending || $freeRetry) hidden @endif @disabled($songCoverState['active'])>{{ __('ui.covers.new_cover') }}</button>
        </div>

    </div>
</div>
