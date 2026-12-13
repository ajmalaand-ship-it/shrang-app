@php
    $fileRetention = app(\App\Services\FileRetention::class);
    $expiryOptions = $fileRetention->options();
    $expiryState = $fileRetention->state();
@endphp
<form method="POST" action="{{ route('admin.settings.file-expiry.update') }}" data-edit data-confirm-change>
    @csrf
    <div class="careful">
        <strong>{{ __('admin_settings.careful') }}</strong>
        <div class="setting">
            <div><label for="expiry-enabled">File expiry active</label><small>Automatically delete eligible files at the end of the retention period.</small></div>
            <input type="hidden" name="enabled" value="0">
            <input id="expiry-enabled" type="checkbox" role="switch" name="enabled" value="1" @checked($expiryOptions['enabled'])>
        </div>
    </div>
    @foreach(['keep_days' => ['Keep days', 'How long to keep eligible files.'], 'reminder_days' => ['Reminder days', 'How far ahead to send a reminder. Use fewer days than the retention period.']] as $key => [$label, $hint])
        <div class="setting">
            <div><label for="{{ $key }}">{{ $label }}</label><small>{{ $hint }}</small></div>
            <div class="measure">
                <input id="{{ $key }}" type="number" class="sh-input" name="{{ $key }}" min="{{ $key === 'keep_days' ? 2 : 1 }}" @if($key === 'keep_days') max="3650" @endif required value="{{ $expiryOptions[$key] }}">
                days
            </div>
        </div>
    @endforeach
</form>
<a href="{{ route('admin.settings.file-expiry.preview') }}" class="sh-btn sh-btn--ghost">{{ $expiryOptions['activated_at'] ? 'Next 7 days and exempt clips' : 'Preview first 7, 30 and 90 days' }}</a>
<a href="{{ route('admin.settings.file-expiry.preview', ['today' => 1]) }}" class="sh-btn sh-btn--ghost">Dry run now</a>
@if($expiryOptions['activated_at'])
    <p class="sh-text-muted">First activated {{ $expiryOptions['activated_at'] }} UTC.</p>
@endif
@if(isset($expiryState['ran_at']))
    <p class="sh-text-muted">Last run {{ $expiryState['ran_at'] }} UTC. {{ $expiryState['clips'] }} clips, {{ number_format($expiryState['bytes'] / 1e9, 3) }} GB deleted. {{ $expiryState['errors'] }} errors.</p>
@endif
@if($expiryState['stopped'] ?? false)
    <p class="sh-notice sh-notice--danger">File expiry stopped after repeated errors.</p>
    <form method="POST" action="{{ route('admin.settings.file-expiry.resume') }}">
        @csrf
        <button class="sh-btn sh-btn--ghost" type="submit">Resume after review</button>
    </form>
@endif
