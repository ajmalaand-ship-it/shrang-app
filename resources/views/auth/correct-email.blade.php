@empty($hideWarning)
<div class="sh-notice sh-notice--danger" role="alert">{{ __('reminders.undeliverable') }}</div>
@endempty
<div class="sh-field" style="margin-block:1rem">
    <label class="sh-label" for="corrected_email">{{ __('reminders.corrected_email') }}</label>
    <input class="sh-input" id="corrected_email" type="email" dir="ltr" name="corrected_email" autocomplete="email"
           maxlength="255" value="{{ old('corrected_email', auth()->user()?->email) }}" required>
    @error('corrected_email')<span class="sh-field-error">{{ $message }}</span>@enderror
</div>
