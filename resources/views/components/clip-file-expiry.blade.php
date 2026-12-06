@props(['clip', 'retention', 'download' => null])
@if($retention[0]['enabled'])
    @if($clip->files_expired_at)
        <p class="sh-text-muted">Expired — files deleted</p>
    @elseif($clip->file_expiry_started_at)
        <p class="sh-text-muted">File expiry in progress</p>
    @elseif($retention[1]->contains($clip->id))
        <p class="sh-text-muted">Files kept while featured</p>
    @elseif($date = app(\App\Services\FileRetention::class)->availableUntil($clip, ...$retention))
        <p class="sh-text-muted" style="font-size:0.875rem;">Available until {{ $date->format('M j, Y') }}</p>
        @php $days = max(0, (int) ceil(now()->diffInDays($date, false))); @endphp
        @if($days <= (int) $retention[0]['reminder_days'])
            <p style="font-size:0.875rem;color:var(--sh-amber, #b87516);">
                {{ $days === 0 ? 'Deletion due today' : 'Deleted in '.$days.' '.Str::plural('day', $days) }}
                @if($download) · <a href="{{ $download }}" download>Download</a>@endif
            </p>
        @endif
    @endif
@endif
