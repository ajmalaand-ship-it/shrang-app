@if($number = $clip->ai_metadata['version_number'] ?? null)
    <span class="sh-badge song-version">{{ __('song_edit.version',['number'=>\App\Services\InterfaceFormat::number($number)]) }}</span>
@endif
