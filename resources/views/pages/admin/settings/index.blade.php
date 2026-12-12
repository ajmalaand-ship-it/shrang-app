@extends("layouts.admin")
@section("title", "Settings — Admin")
@section("content")
<div class="sh-page-wrap admin-page">
    <header class="sh-section">
        <h1 class="sh-heading">Admin Settings</h1>
    </header>
    <div class="sh-card" style="margin-bottom:1.5rem;">
        <div class="sh-card__body">
            <form method="POST" action="{{ route('admin.settings.update') }}">
                @csrf
                <input type="hidden" name="key" value="{{ \App\Services\LegalSettings::LIVE }}">
                <input type="hidden" name="value" value="0">
                <label>
                    <input type="checkbox" role="switch" name="value" value="1" @checked(app(\App\Services\LegalSettings::class)->enabled())>
                    New legal pages live
                </label>
                <button type="submit" class="sh-btn sh-btn--primary">Save</button>
            </form>
        </div>
    </div>
    <div class="sh-card" style="margin-bottom:1.5rem;">
        <form class="sh-card__body" method="POST" action="{{ route('admin.settings.update') }}">
            @csrf
            <input type="hidden" name="key" value="{{ \App\Services\AdminSettingsService::FREE_FULL_SONGS }}">
            <input type="hidden" name="value" value="0">
            <label>
                <input type="checkbox" role="switch" name="value" value="1"
                       @checked(app(\App\Services\AdminSettingsService::class)->get(\App\Services\AdminSettingsService::FREE_FULL_SONGS, false))>
                {{ __('checkout.free_full') }}
            </label>
            <button type="submit" class="sh-btn sh-btn--primary">{{ __('admin_payments.save') }}</button>
        </form>
    </div>
    <div class="sh-card" style="margin-bottom:1.5rem;">
        <form class="sh-card__body" method="POST" action="{{ route('admin.settings.update') }}">
            @csrf
            <input type="hidden" name="key" value="{{ \App\Models\CreditGift::EVERYONE }}">
            <input type="hidden" name="value" value="0">
            <label>
                <input type="checkbox" role="switch" name="value" value="1"
                       @checked(app(\App\Services\AdminSettingsService::class)->get(\App\Models\CreditGift::EVERYONE, false))>
                {{ __('admin_payments.gift_everyone') }}
            </label>
            <button type="submit" class="sh-btn sh-btn--primary">{{ __('admin_payments.save') }}</button>
        </form>
    </div>
    @include('pages.admin.settings.file-expiry')
    @if (session("success"))
        <div class="sh-notice sh-notice--success">{{ session("success") }}</div>
    @endif
    <div class="sh-card" style="margin-bottom:1.5rem;">
        <div class="sh-card__body">
            <form method="POST" action="{{ route('admin.settings.update') }}">
                @csrf
                <input type="hidden" name="key" value="owner_alert_email">
                <label class="sh-label" for="owner-alert-email">Owner Alert Email</label>
                <p class="sh-text">Important service and backup problems will be sent here.</p>
                <input id="owner-alert-email" type="email" name="value" required maxlength="254" class="sh-input"
                       value="{{ $ownerAlertEmail }}" style="max-width:420px;">
                <button type="submit" class="sh-btn sh-btn--primary">Save</button>
                @if ($errors->has('value'))<p class="sh-notice">{{ $errors->first('value') }}</p>@endif
            </form>
        </div>
    </div>
    <div class="sh-card" style="margin-bottom:1.5rem;">
        <div class="sh-card__body">
            <h2 class="sh-heading" style="font-size:1.25rem;">Email Verification</h2>
            <p class="sh-text" style="margin:0.5rem 0 0;">
                Email verification is currently <strong>{{ $verificationSettings[\App\Services\EmailVerificationPolicy::MASTER] ? 'ACTIVE' : 'INACTIVE' }}</strong>.
                These controls affect account access and cost-bearing generation.
            </p>
            <form method="POST" action="{{ route('admin.settings.email-verification.update') }}"
                  onsubmit="return !!window.ShrangDialog && confirmChangedSettings(this, 'Change email verification policy? This can change protected access, generation access, and whether existing unverified users can sign in to verify.');">
                @csrf
                @foreach ([
                    \App\Services\EmailVerificationPolicy::MASTER => ['Email Verification', 'Master switch for verification enforcement. Turning it OFF stops the verification access policy; turning it ON applies the dependent controls below.'],
                    \App\Services\EmailVerificationPolicy::RESTRICT => ['Restrict Unverified Users', 'When verification is active, unverified users can use only verification and logout.'],
                    \App\Services\EmailVerificationPolicy::GENERATION => ['Require Verification for AI Generation', 'Blocks Song, Bed, Cover, Reel, and regeneration before any job, credit reservation, or provider dispatch.'],
                    \App\Services\EmailVerificationPolicy::EXISTING_LOGIN => ['Allow Existing Unverified Users to Sign In for Verification', 'When ON, older unverified users can still sign in and reach the restricted verification page. Turning it OFF can prevent that sign-in path.'],
                ] as $key => [$label, $description])
                    <div style="display:grid;grid-template-columns:minmax(260px,1fr) 140px;gap:1rem;align-items:center;margin-top:1rem;">
                        <div>
                            <div class="sh-label">{{ $label }}</div>
                            <p class="sh-text" style="margin:0.25rem 0 0;">{{ $description }}</p>
                        </div>
                        <select name="{{ $key }}" class="sh-input" aria-label="{{ $label }}" data-original="{{ $verificationSettings[$key] ? '1' : '0' }}">
                            <option value="1" @selected($verificationSettings[$key])>ON</option>
                            <option value="0" @selected(! $verificationSettings[$key])>OFF</option>
                        </select>
                    </div>
                @endforeach
                <button type="submit" class="sh-btn sh-btn--primary" style="margin-top:1.5rem;">Save Email Verification</button>
            </form>
        </div>
    </div>

    <section class="sh-card"><div class="sh-card__body">
        <h2>Signup bonus protection</h2>
        <p>Extra signups still work without a bonus. Limits apply when verified accounts claim their bonus.</p>
        @foreach(['signup_bonus_ip_limit' => ['Bonus grants per IP · rolling 24 hours', 3], 'signup_bonus_alert_floor' => ['Owner alert minimum · grants in 24 hours', 50]] as $key => [$label, $default])
        <form method="POST" action="{{ route('admin.settings.update') }}" style="margin:16px 0">
            @csrf
            <input type="hidden" name="key" value="{{ $key }}">
            <label class="sh-label" for="{{ $key }}">{{ $label }}</label>
            <input class="sh-input" id="{{ $key }}" type="number" name="value" min="0" max="1000000" required value="{{ app(\App\Services\AdminSettingsService::class)->get($key, $default) }}">
            <button type="submit" class="sh-btn sh-btn--primary">Save</button>
        </form>
        @endforeach
        <p>After seven days, alerts use the greater of the minimum and three times the previous seven complete days' daily average.</p>
    </div></section>

    <section class="sh-card" aria-labelledby="pricing-settings-title"><div class="sh-card__body">
        <h2 id="pricing-settings-title">{{ __('ui.pricing_live.heading') }}</h2>
        @foreach($pricingSettings as $key=>$priceSetting)
        <form method="POST" action="{{ route('admin.settings.update') }}" style="margin:16px 0" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, @js(__('ui.pricing_live.confirm')));">
            @csrf<input type="hidden" name="key" value="{{ $key }}">
            <label class="sh-label" for="pricing-{{ $key }}">{{ $priceSetting['label'] }}</label>
            <input id="pricing-{{ $key }}" class="sh-input" style="max-width:180px" name="value" type="number" min="0" max="1000000" required value="{{ $priceSetting['value'] }}">
            <button class="sh-btn sh-btn--primary sh-btn--sm" type="submit">{{ __('ui.covers.save') }}</button>
        </form>
        @endforeach
    </div></section>
    <div class="sh-card">
        <div class="sh-card__body">
            <h2 class="sh-heading-sm">Lyric reel templates</h2>
            @foreach(\App\Services\Reels\ReelTemplates::LYRICS as $template => $label)
            <form method="POST" action="{{ route('admin.settings.update') }}">
                @csrf
                <input type="hidden" name="key" value="{{ \App\Services\Reels\ReelTemplates::setting($template) }}">
                <label for="reel-template-{{ $template }}">{{ $label }}</label>
                <select id="reel-template-{{ $template }}" name="value" class="sh-input" aria-label="{{ $label }} template">
                    <option value="0" @selected(! $lyricReelTemplates[$loop->index])>OFF</option>
                    <option value="1" @selected($lyricReelTemplates[$loop->index])>ON — show in Studio</option>
                </select>
                <button type="submit" class="sh-btn sh-btn--sm sh-btn--primary">Save</button>
            </form>
            @endforeach
        </div>
    </div>
    <div class="sh-card">
        <div class="sh-card__body">
            <h2 class="sh-heading-sm">Create Song v2</h2>
            <p class="sh-text-muted">OFF keeps the existing Create page for normal users. Admins always see v2 for review.</p>
            <form method="POST" action="{{ route('admin.settings.update') }}">
                @csrf
                <input type="hidden" name="key" value="{{ \App\Services\AdminSettingsService::CREATE_V2_KEY }}">
                <select name="value" class="sh-input" aria-label="Create Song v2">
                    <option value="0" @selected(!($createV2Enabled ?? false))>OFF — existing page</option>
                    <option value="1" @selected($createV2Enabled ?? false)>ON — new language-first page</option>
                </select>
                <button type="submit" class="sh-btn sh-btn--sm sh-btn--primary">Save</button>
            </form>
        </div>
    </div>
    <div class="sh-card">
        <div class="sh-card__body">
            @php
                $settingUi = [
                    'lyrics_max_chars' => ['unit' => 'characters', 'min' => 1, 'confirmation' => null],
                    'upload_video_max_mb' => ['unit' => 'MB', 'min' => 1, 'confirmation' => 'Change the uploaded-video size limit? This changes the maximum accepted file size for future uploads.'],
                ];
            @endphp
            <table class="admin-page__table">
                <thead>
                    <tr><th>Group</th><th>Key</th><th>Label</th><th>Value</th><th></th></tr>
                </thead>
                <tbody>
                    @foreach ($settings as $setting)
                        @php
                            $ui = $settingUi[$setting->key] ?? null;
                            $selectedFormats = $setting->key === 'upload_video_formats'
                                ? array_values(array_filter(array_map('trim', explode(',', (string) $setting->value))))
                                : [];
                            $confirmation = match ($setting->key) {
                                'upload_video_enabled' => 'Change video upload availability? This changes whether owners can upload video for future Reels.',
                                'upload_video_formats' => 'Change supported uploaded-video formats? Future uploads will accept only the selected formats.',
                                default => $ui['confirmation'] ?? null,
                            };
                        @endphp
                        <tr>
                            <td><span class="sh-badge">{{ $setting->group }}</span></td>
                            <td><code>{{ $setting->key }}</code></td>
                            <td>{{ $setting->label }}</td>
                            <td>
                                <form method="POST" action="{{ route("admin.settings.update") }}" style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap;"
                                      @if($confirmation) data-confirm-message="{{ $confirmation }}" onsubmit="return !!window.ShrangDialog && confirmChangedSettings(this, this.dataset.confirmMessage);" @endif>
                                    @csrf
                                    <input type="hidden" name="key" value="{{ $setting->key }}">
                                    @if ($ui)
                                        <input type="number" name="value" class="sh-input" value="{{ $setting->value }}"
                                               min="{{ $ui['min'] }}" step="1" inputmode="numeric" data-original="{{ $setting->value }}" style="max-width:160px;">
                                        <span class="sh-text">{{ $ui['unit'] }}</span>
                                    @elseif ($setting->key === 'upload_video_enabled')
                                        <select name="value" class="sh-input" data-original="{{ filter_var($setting->value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0' }}" style="max-width:160px;">
                                            <option value="1" @selected(filter_var($setting->value, FILTER_VALIDATE_BOOLEAN))>ON</option>
                                            <option value="0" @selected(! filter_var($setting->value, FILTER_VALIDATE_BOOLEAN))>OFF</option>
                                        </select>
                                    @elseif ($setting->key === 'upload_video_formats')
                                        @foreach ($uploadFormats as $format)
                                            <label class="sh-text" style="display:inline-flex;align-items:center;gap:0.35rem;">
                                                <input type="checkbox" name="value[]" value="{{ $format }}"
                                                       data-original="{{ in_array($format, $selectedFormats, true) ? '1' : '0' }}"
                                                       @checked(in_array($format, $selectedFormats, true))>
                                                {{ strtoupper($format) }}
                                            </label>
                                        @endforeach
                                    @else
                                        <span class="sh-text">This setting is not editable here.</span>
                                    @endif
                                    <button type="submit" class="sh-btn sh-btn--sm sh-btn--primary">Save</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
<script>
function confirmChangedSettings(form, message) {
    const controls = Array.from(form.querySelectorAll('[data-original]'));
    const changed = controls.some((control) => {
        const current = control.type === 'checkbox' ? (control.checked ? '1' : '0') : control.value;
        return current !== control.dataset.original;
    });

    return !changed || ShrangDialog.confirmForm(form, message);
}
</script>
@endsection
