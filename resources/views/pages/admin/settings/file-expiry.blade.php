@php
    $fileRetention = app(\App\Services\FileRetention::class);
    $expiryOptions = $fileRetention->options();
    $expiryState = $fileRetention->state();
@endphp
<div class="sh-card" style="margin-bottom:1.5rem;">
    <div class="sh-card__body">
        <h2 class="sh-heading--sm">File expiry</h2>
        @if(session('file_expiry_error'))
            <p class="sh-notice sh-notice--danger">{{ session('file_expiry_error') }}</p>
        @endif
        <form method="POST" action="{{ route('admin.settings.file-expiry.update') }}">
            @csrf
            <input type="hidden" name="enabled" value="0">
            <label>
                <input type="checkbox" role="switch" name="enabled" value="1" @checked($expiryOptions['enabled'])>
                File expiry active
            </label>
            <div class="sh-field sh-field--row">
                <label class="sh-label">Keep days
                    <input type="number" class="sh-input" name="keep_days" min="2" max="3650" required value="{{ old('keep_days', $expiryOptions['keep_days']) }}">
                </label>
                <label class="sh-label">Reminder days
                    <input type="number" class="sh-input" name="reminder_days" min="1" required value="{{ old('reminder_days', $expiryOptions['reminder_days']) }}">
                </label>
            </div>
            @foreach(['keep_days', 'reminder_days'] as $key)
                @error($key)<p class="sh-field-error">{{ $message }}</p>@enderror
            @endforeach
            <button class="sh-btn sh-btn--primary" type="submit">Save</button>
            <a href="{{ route('admin.settings.file-expiry.preview') }}" class="sh-btn sh-btn--ghost">{{ $expiryOptions['activated_at'] ? 'Next 7 days and exempt clips' : 'Preview first 7, 30 and 90 days' }}</a>
            <a href="{{ route('admin.settings.file-expiry.preview', ['today' => 1]) }}" class="sh-btn sh-btn--ghost">Dry run now</a>
        </form>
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
    </div>
</div>
