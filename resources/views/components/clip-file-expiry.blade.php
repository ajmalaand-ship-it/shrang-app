@props(['clip', 'retention', 'download' => null])
@if($retention[0]['enabled'])
    @if($clip->files_expired_at)
        <p class="sh-text-muted">{{ __('ui.components_labels.expired_files_deleted') }}</p>
    @elseif($clip->file_expiry_started_at)
        <p class="sh-text-muted">{{ __('ui.components_labels.file_expiry_in_progress') }}</p>
    @elseif($retention[1]->contains($clip->id))
        <p class="sh-text-muted">{{ __('ui.components_labels.files_kept_while_featured') }}</p>
    @elseif($date = app(\App\Services\FileRetention::class)->availableUntil($clip, ...$retention))
        @php $formattedDate = \App\Services\InterfaceFormat::date($date, 'M j, Y'); @endphp
        <p class="sh-text-muted" style="font-size:0.875rem;">{{ in_array(app()->getLocale(), ['ur', 'ar'], true) ? __('retention.available_until', ['date' => $formattedDate]) : __('ui.components_labels.available_until').' '.$formattedDate }}</p>
        @php $days = max(0, (int) ceil(now()->diffInDays($date, false))); @endphp
        @if($days <= (int) $retention[0]['reminder_days'])
            <p style="font-size:0.875rem;color:var(--sh-amber, #b87516);">
                {{ $days === 0 ? __('ui.file_expiry.today') : \App\Services\ArabicCount::choice('ui.file_expiry.remaining', $days) }}
                @if($download) · <a href="{{ $download }}" download>{{ __('ui.common.download') }}</a>@endif
            </p>
        @endif
    @endif
@endif
