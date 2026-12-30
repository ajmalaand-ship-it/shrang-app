@extends('layouts.admin')
@section('title', 'Settings — Admin')
@section('admin-content-class', 'settings-content')
@push('head')
    @include('pages.admin.settings.style')
@endpush
@section('content')
@php
    use App\Services\AdminSettingsService;
    use App\Services\Reels\ReelTemplates;
    use App\Services\LegalSettings;
    use App\Models\CreditGift;

    $groups = __('admin_settings.groups');
    $groups['reels'][0] = __('artwork.section');
    $help = __('admin_settings.help');
    $service = app(AdminSettingsService::class);
    $rows = array_fill_keys(array_keys($groups), []);
    foreach ($pricingSettings as $key => $price) {
        $group = match ($key) {
            'free_tier_bonus' => 'signup',
            'reel_daily_limit' => 'reels',
            default => 'prices',
        };
        $rows[$group][$key] = [$price['label'], $help[$key] ?? $help['price'], $price['value'], 'number',
            $group === 'reels' ? 'reels/day' : 'credits'];
    }
    foreach (\App\Services\SignupBonusService::LIMITS as $key => $default) {
        $rows['signup'][$key] = [$key === 'signup_bonus_ip_limit' ? 'Bonus grants per IP' : 'Owner alert minimum',
            $help[$key], $service->get($key, $default), 'number', 'grants/24 h'];
    }
    $rows['songs'][\App\Services\StudioAccess::KEY] = [__('workspace.switch'), __('workspace.hint'), $service->get(\App\Services\StudioAccess::KEY, false), 'buttons'];
    $rows['songs'][AdminSettingsService::INDEX_NOW] = [__('admin_settings.indexnow'), __('admin_settings.indexnow_help'), $service->get(AdminSettingsService::INDEX_NOW, true), 'switch'];
    $rows['gifts'][CreditGift::EVERYONE] = [__('admin_payments.gift_everyone'), $help['gift'], $service->get(CreditGift::EVERYONE, false), 'switch'];
    $rows['legal'][LegalSettings::LIVE] = ['New legal pages live', $help['legal'], app(LegalSettings::class)->enabled(), 'switch'];
    $rows['email']['owner_alert_email'] = ['Owner Alert Email', $help['owner'], $ownerAlertEmail, 'email'];
    // Only song access, bulk grants and email delivery need the red warning.
    $carefulKeys = [
        'credit_cost_song_30', 'credit_cost_song_60', 'credit_cost_song_180', 'credit_cost_song_240', 'credit_cost_song_300',
        'free_tier_bonus', 'signup_bonus_ip_limit', 'lyrics_max_chars', 'owner_alert_email',
    ];
    foreach (\App\Services\Reels\ReelScenes::PRICES as $style => $_) {
        $rows['reels'][$style.'_everyone'] = [__('scenes.'.$style), '', $service->get($style.'_everyone', false), 'buttons'];
        $rows['reels'][$style.'_price'] = [__('scenes.'.$style), __('ui.studio_text_labels.cost'), \App\Services\Reels\ReelScenes::price($style,false), 'number', __('ui.studio_text_labels.credits'), 1];
    }
    foreach (\App\Services\Reels\ReelScenes::PREVIEW_PRICES as $style => $_) {
        $rows['reels']['preview_'.$style.'_price'] = [__('scenes.'.$style).' · '.__('steps.admins'), __('ui.studio_text_labels.cost'), \App\Services\Reels\ReelScenes::price($style,true), 'number', __('ui.studio_text_labels.credits'), 1];
    }
    $rows['reels'][ReelTemplates::AUDIENCE] = [__('ui.reel_template_labels.switch'), __('steps.admins').' / '.__('steps.everyone'), $service->get(ReelTemplates::AUDIENCE, false), 'audience'];
    foreach (array_keys(ReelTemplates::LYRICS) as $i => $template) {
        $rows['reels'][ReelTemplates::setting($template)] = [ReelTemplates::LYRICS[$template], $help['template'], $lyricReelTemplates[$i], 'switch'];
    }
    foreach ($settings as $setting) {
        $key = $setting->key;
        $info = __('admin_settings.general.'.$key);
        $type = match ($key) {
            'upload_video_enabled' => 'switch',
            'upload_video_formats' => 'formats',
            default => 'number',
        };
        if ($key === 'lyrics_max_chars') continue;
        $rows['reels'][$key] = [$info[0], $info[1], $setting->value, $type, $info[2] ?? '', 1];
    }
@endphp
<div id="settings-desk" data-success="{{ session()->has('success') ? 1 : 0 }}">
    <header>
        <h1 class="sh-heading">Admin Settings</h1>
        <div class="finder">
            <input type="search" class="sh-input" id="find-setting" autocomplete="off" aria-label="{{ __('admin_settings.search') }}" placeholder="{{ __('admin_settings.search') }}">
            <div id="matches" hidden></div>
        </div>
    </header>
    @php $opened = \App\Services\StudioAccess::open(); @endphp
    <form action="{{ route('admin.settings.update') }}" method="post" class="sh-card">
        @csrf
        <input type="hidden" name="key" value="{{ \App\Services\StudioAccess::ALL }}">
        <h2>{{ __('changes.open') }} · {{ $opened ? __('steps.everyone') : __('songs.off') }}</h2>
        @unless($opened)
            <label><input type="checkbox" required name="confirm_open" value="1"> {{ __('changes.confirm') }}</label>
        @endunless
        <button class="sh-btn" name="value" value="{{ (int)!$opened }}" aria-pressed="{{ (int)$opened ? 'true':'false' }}">{{ $opened ? __('songs.off') : __('steps.everyone') }}</button>
    </form>
    @if(session('success'))<p class="sh-notice">{{ session('success') }}</p>@endif
    @if(session('file_expiry_error'))<p class="sh-notice sh-notice--danger">{{ session('file_expiry_error') }}</p>@endif
    @if($errors->any())<p class="sh-notice sh-notice--danger">{{ $errors->first() }}</p>@endif
    <div class="settings-layout">
        <nav aria-label="Setting groups">
            @foreach($groups as $slug => [$name, $description, $icon])
                <button type="button" data-group="{{ $slug }}">
                    <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="{{ $icon }}"/></svg>
                    <span>{{ $name }}<small>{{ $description }}</small></span>
                </button>
            @endforeach
        </nav>
        <select id="group-picker" class="sh-input" aria-label="Setting group">
            @foreach($groups as $slug => [$name])
                <option value="{{ $slug }}">{{ $name }}</option>
            @endforeach
        </select>
        @foreach($groups as $slug => [$name])
            <section class="sh-card" id="group-{{ $slug }}" data-panel="{{ $slug }}" @if(!$loop->first) hidden @endif>
                <h2>{{ $name }}</h2>
                @if($slug === 'reels')
                    <a class="sh-btn sh-btn--ghost" href="{{ route('admin.artwork') }}">{{ __('artwork.samples') }}</a>
                @endif
                @if($slug === "songs")<a class="sh-btn sh-btn--ghost" href="{{ route('admin.song-controls') }}">{{ __('songs.moved') }}</a>
@endif
                @foreach([false,true] as $risk)
                    @php
                        $fields = array_filter($rows[$slug], fn ($key) => in_array($key, $carefulKeys, true) === $risk, ARRAY_FILTER_USE_KEY);
                    @endphp
                    @continue(!$fields)
                    <div @class(['careful' => $risk])>
                        @if($risk)<strong>{{ __('admin_settings.careful') }}</strong>@endif
                        @foreach($fields as $key => $row)
                            @php
                                [$label, $hint, $value, $type] = $row;
                                $id = isset($pricingSettings[$key]) ? 'pricing-'.$key : $key;
                            @endphp
                            <form method="POST" action="{{ route('admin.settings.update') }}" @if($type !== "buttons") data-edit @endif @if($slug === 'prices') data-confirm-change @endif>
                                @csrf
                                <input type="hidden" name="key" value="{{ $key }}">
                                <div class="setting">
                                    <div><label for="{{ $id }}">{{ $label }}</label><small id="hint-{{ $id }}">{{ $hint }}</small></div>
                                    @if($type === 'buttons')
                                        <div role="group" aria-label="{{ $label }}">
                                            @foreach([0 => __('scenes.only'), 1 => __('steps.everyone')] as $choice => $caption)
                                                <button type="submit" name="value" value="{{ $choice }}" class="sh-btn sh-btn--{{ (int)$value === $choice ? 'primary' : 'ghost' }}" aria-pressed="{{ (int)$value === $choice ? 'true' : 'false' }}">{{ $caption }}</button>
                                            @endforeach
                                        </div>
                                    @elseif($type === 'audience')
                                        <select id="{{ $id }}" name="value" class="sh-input">
                                            <option value="0" @selected(!$value)>{{ __('steps.admins') }}</option>
                                            <option value="1" @selected($value)>{{ __('steps.everyone') }}</option>
                                        </select>
                                    @elseif($type === 'switch')
                                        <input type="hidden" name="value" value="0">
                                        <input id="{{ $id }}" type="checkbox" role="switch" name="value" value="1" aria-describedby="hint-{{ $id }}" @checked(filter_var($value, FILTER_VALIDATE_BOOLEAN))>
                                    @elseif($type === 'formats')
                                        <div role="group" aria-label="{{ $label }}">
                                            @foreach($uploadFormats as $format)
                                                <label><input @if($loop->first) id="{{ $id }}" @endif type="checkbox" name="value[]" value="{{ $format }}" @checked(in_array($format, array_map('trim', explode(',', $value)), true))> {{ strtoupper($format) }}</label>
                                            @endforeach
                                        </div>
                                    @elseif($type === 'email')
                                        <input id="{{ $id }}" type="email" class="sh-input" name="value" maxlength="254" required value="{{ $value }}" aria-describedby="hint-{{ $id }}">
                                    @else
                                        <div class="measure">
                                            <input id="{{ $id }}" class="sh-input" type="number" name="value" required min="{{ $row[5] ?? 0 }}" @unless(isset($row[5])) max="1000000" @endunless value="{{ $value }}" aria-describedby="hint-{{ $id }}">
                                            {{ $row[4] }}
                                        </div>
                                    @endif
                                </div>
                            </form>
                        @endforeach
                        @if($slug === 'email' && $risk)
                            <p>Email verification is currently <b>{{ $verificationSettings[\App\Services\EmailVerificationPolicy::MASTER] ? 'ACTIVE' : 'INACTIVE' }}</b>.</p>
                            <form method="POST" action="{{ route('admin.settings.email-verification.update') }}" data-edit>
                                @csrf
                                @foreach(__('admin_settings.verification') as $key => [$label, $hint])
                                    <div class="setting">
                                        <div><label for="{{ $key }}">{{ $label }}</label><small id="hint-{{ $key }}">{{ $hint }}</small></div>
                                        <input type="hidden" name="{{ $key }}" value="0">
                                        <input type="checkbox" role="switch" id="{{ $key }}" name="{{ $key }}" value="1" aria-describedby="hint-{{ $key }}" @checked($verificationSettings[$key])>
                                    </div>
                                @endforeach
                            </form>
                        @endif
                    </div>
                @endforeach
                @if($slug === 'expiry')
                    <form method="POST" action="{{ route('admin.settings.publication') }}" class="sh-card sh-card__body">
                        @csrf
                        <input type="hidden" name="enabled" value="0">
                        <label class="sh-label">
                            <input type="checkbox" name="enabled" value="1" role="switch" onchange="this.form.requestSubmit()"
                                   @checked(app(\App\Services\AdminSongPublication::class)->enabled())>
                            {{ __('publication.switch') }}
                        </label>
                    </form>
                    @include('pages.admin.settings.file-expiry')
                @endif
                <form class="save-group">
                    <span role="status"></span>
                    <button class="sh-btn sh-btn--primary" type="submit" disabled>{{ __('admin_settings.save') }}</button>
                </form>
            </section>
        @endforeach
    </div>
</div>
<template id="settings-confirm">
    <form hidden onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, this.dataset.confirmMessage);"></form>
</template>
@include('pages.admin.settings.script')
@endsection
