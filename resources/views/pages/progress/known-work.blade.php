<a class="sh-btn sh-btn--primary sh-btn--full" data-edit-words href="{{ route('progress.edit', $jobId) }}">{{ __('known_work.edit') }}</a>
@if(app(\App\Services\AdminSettingsService::class)->lyricsEnabled())
    <a class="sh-btn sh-btn--ghost sh-btn--full" data-write-words href="{{ route('progress.edit', ['generationJob' => $jobId, 'mode' => 'write']) }}">{{ __('known_work.write') }}</a>
@endif
