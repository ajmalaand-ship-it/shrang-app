@extends('layouts.admin')
@section('title', __('reminders.email'))
@section('admin-content-class','email-content')
@push('head')
@include('pages.admin.email.style')
@endpush
@section('content')
@php
    $types = \App\Services\Reminders::TYPES;
    $accounts = array_keys(\App\Services\EmailExamples::ACCOUNT);
    $events = \App\Services\Reminders::EVENTS;
    $flags = ['en'=>'🇺🇸','ps'=>'🇦🇫','fa'=>'🇦🇫','fa-ir'=>'🇮🇷','ur'=>'🇵🇰','ar'=>'🇸🇦','hi'=>'🇮🇳','es'=>'🇪🇸','pt'=>'🇧🇷','fr'=>'🇫🇷','de'=>'🇩🇪','ja'=>'🇯🇵','ko'=>'🇰🇷'];
    $icons = [
        'verify_reminder'=>['#ffa363','M3 5h18v14H3z M3 6l9 7 9-7 M15 16l2 2 4-5'],
        'first_song'=>['#bf9aff','M9 17V5l12-3v12 M9 9l12-3 M9 17a3.5 3 0 1 1-7 0 3.5 3 0 1 1 7 0 M21 14a3.5 3 0 1 1-7 0 3.5 3 0 1 1 7 0'],
        'unfinished_purchase'=>['#f6ca69','M2 3h3l3 13h11l3-10H6 M11 20a1 1 0 1 1-2 0 1 1 0 1 1 2 0 M20 20a1 1 0 1 1-2 0 1 1 0 1 1 2 0'],
        'we_miss_you'=>['#f58ea9','M12 21L4 13C-2 6 6 0 12 6 18 0 26 6 20 13Z'],
        'welcome'=>['#72dac3','M12 2l3 7 7 3-7 3-3 7-3-7-7-3 7-3z M20 2v5 M17.5 4.5h5'],
        'verify-email'=>['#82baff','M12 2l8 3v6q0 7-8 11-8-4-8-11V5z M8 11l3 3 5-6'],
        'reset-password'=>['#ebaf77','M6 10V8a6 6 0 1 1 12 0v2 M4 10h16v11H4z M12 14v3'],
        'confirm-google-login'=>['#91d888','M3 5h18v14H3z M7 11v2 M12 11v2 M17 11v2'],
        'account-deleted'=>['#fc8989','M15 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0 M3 21v-2q0-5 8-5 M15 15l6 6 M21 15l-6 6'],
        'support-confirmation'=>['#67cfea','M3 4h18v13H9l-6 4z M7 9h10 M7 13h6'],
        'purchase-thanks'=>['#78ddae','M2 5h20v14H2z M2 10h20 M6 14h5'],
        'credit-gift'=>['#ff94dd','M2 8h20v5H2z M4 13v8h16v-8 M12 8v13 M12 8C1 9 5-3 12 8 19-3 23 9 12 8'],
        'support-owner'=>['#9fbccd','M3 18V9h17 M14 3l6 6-6 6'],
        'owner-alert'=>['#de977a','M3 17h18l-2-4V9a7 7 0 0 0-14 0v4z M10 21h4'],
    ];
@endphp
<form id="maildesk" method="post" action="{{ route('admin.email.save') }}">
    @csrf
    <input type="hidden" name="language" value="{{ $lang }}">
    <div class="em-overview">
        @php($ready = \App\Services\Reminders::senderReady())
        <section class="sh-card em-control {{ $ready && $settings->sending_enabled?'active':'' }}">
            <p>{{ __('email_admin.'.($ready ? 'ready' : 'not_ready')) }} <bdi>{{ config('mail.marketing.address') }}</bdi></p>
            <label class="em-line">
                <strong>{{ __('email_admin.'.($ready && $settings->sending_enabled?'on':'paused')) }}</strong>
                <input name="sending_enabled" aria-label="{{ __('reminders.global') }}" class="em-switch master" role="switch" type="checkbox" value="1" @checked($settings->sending_enabled) @disabled((!$tested || !$ready) && !$settings->sending_enabled)>
            </label>
            @if($ready && !$tested && !$settings->sending_enabled)<p id="email-test-help">{{ __('reminders.test_first') }}</p>@endif
            <div style="display:grid;gap:4px;font-size:14px">
                <span>{{ __('email_admin.last_week') }}</span>
                @foreach($reputation as $label => $metric)
                    <span style="color:{{ ['info'=>'inherit','green'=>'#82e3ae','amber'=>'#ffca68','red'=>'#ff8989'][$metric['color']] }}">
                        {{ __('email_admin.'.$label) }} <bdi dir="ltr">{{ $metric['value'] }}</bdi>
                    </span>
                @endforeach
            </div>
            <p>{{ __('email_admin.stop_rule') }}</p>
            <p>{{ __('email_admin.retired') }}</p>
            <p class="sh-text-muted">{{ __('email_admin.undeliverable') }} · <bdi dir="ltr">{{ $undeliverable }}</bdi></p>
            <div class="em-settings">
                <label>{{ __('reminders.cap') }}<input class="sh-input" required type="number" name="cap" aria-describedby="daily-limit-note" min="0" max="100000" value="{{ old('cap',$settings->cap) }}"></label>
                <label>{{ __('email_admin.address') }}<textarea class="sh-input" dir="ltr" name="address" rows="4" maxlength="255" style="height:auto;" title="{{ __('reminders.address') }}">{{ old('address', $settings->address) }}</textarea></label>
                <button class="sh-btn sh-btn--primary" type="submit">{{ __('reminders.save') }}</button>
            </div>
            <small id="daily-limit-note">{{ __('email_admin.shared_cap') }}</small>
        </section>
        <div class="em-stats">
            @foreach($summary as $metric=>$number)
                <div class="sh-card em-metric" @if(in_array($metric,['opened','clicked'])) title="{{ __('email_admin.'.($number==='—'?'none':'rate')) }}" @endif>
                    <span>{{ __('email_admin.'.$metric) }}</span><strong>{{ $number }}</strong>
                    <small>{{ __('email_admin.'.($metric==='today'?'utc':'last_week')) }}</small>
                </div>
            @endforeach
        </div>
    </div>
    @if(session('reminder_status'))<p role="status" class="sh-notice sh-notice--success">{{ __('reminders.'.session('reminder_status')) }}</p>@endif
    @foreach($errors->all() as $error)<p role="alert" class="sh-notice sh-notice--danger">{{ $error }}</p>@endforeach
    <details class="sh-card" style="padding:1rem">
        <summary>{{ __('email_admin.reminders') }} · {{ __('email_admin.numbers') }}</summary>
        @foreach($runs as $kind=>$run)
            <p><strong>{{ __('email_admin.'.$kind) }}</strong><br>
            {{ __('email_admin.last') }} {{ $run['last'] ?? '—' }} · {{ __('email_admin.eligible') }} {{ $run['eligible'] ?? '—' }} · {{ __('email_admin.today') }} {{ $stats->get($kind)?->today ?? 0 }} · {{ __('email_admin.sent24') }} {{ $run['sent'] }}<br>
            {{ __('email_admin.skipped') }} {{ array_sum($run['skipped']) }}
            @foreach($run['skipped'] as $reason=>$n)
                · {{ __('email_admin.reasons.'.$reason) }} {{ $n }}
            @endforeach</p>
        @endforeach
    </details>
    <p id="em-dirty" role="status" hidden>{{ __('email_admin.dirty') }}</p>
    <div class="em-workspace">
        <button type="button" class="em-mobile sh-btn" id="em-choose" aria-expanded="false" aria-controls="em-list">{{ __('email_admin.choose') }} ▾</button>
        <nav class="sh-card em-list" id="em-list" aria-label="{{ __('email_admin.choose') }}">
            @foreach(['reminders'=>$types,'account'=>$accounts,'internal'=>['support-owner','owner-alert']] as $group=>$items)
                @if($group==='internal')<details><summary>{{ __('email_admin.internal') }} (2)</summary>
                @else<h2>{{ __('email_admin.'.$group) }} <span>{{ count($items) }}</span></h2>@endif
                @foreach($items as $type)
                    @php($internal=$group==='internal')
                    @php($status=$group==='reminders'?(in_array($type,old('enabled',$settings->enabled))?'on_label':'off_label'):'always')
                    @if($internal)<div class="em-row" style="--accent:{{ $icons[$type][0] }}">
                    @else<button class="em-row" type="button" data-select="{{ $type }}" style="--accent:{{ $icons[$type][0] }}" aria-current="{{ $type==='verify_reminder'?'true':'false' }}">@endif
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icons[$type][1] }}"/></svg>
                        <span class="em-desc"><strong>{{ __('email_admin.'.$type) }}</strong><small>{{ __('email_admin.when.'.$type) }}</small></span>
                        @unless($internal)<span class="em-pill {{ $status }}">{{ __('email_admin.'.$status) }}</span>@endunless
                    @if($internal)</div>@else</button>@endif
                @endforeach
                @if($group==='internal')</details>@endif
            @endforeach
        </nav>
        <section class="sh-card em-detail">
            <header class="em-line">
                <div class="em-title"><h2 id="em-title">{{ __('email_admin.verify_reminder') }}</h2><span id="em-pill"></span>
                    @foreach($types as $type)
                        <input class="em-switch" data-toggle="{{ $type }}" aria-label="{{ __('email_admin.'.$type) }}" type="checkbox" role="switch" name="enabled[]" value="{{ $type }}" @disabled($type==='verify_reminder') @checked($type!=='verify_reminder' && in_array($type,old('enabled',$settings->enabled))) @if(!$loop->first) hidden @endif>
                    @endforeach
                    <label class="em-line" id="em-away-limit" hidden>{{ __('email_admin.max_per_day') }}
                        <input class="sh-input" style="width:5rem;padding:5px 8px" type="number" required min="0"
                            max="{{ \App\Services\Reminders::MAX_MISS_YOU }}" name="we_miss_you_cap" value="{{ old('we_miss_you_cap', $settings->we_miss_you_cap) }}">
                    </label>
                </div>
                <button class="sh-btn sh-btn--primary" type="submit" name="preview" id="em-test" disabled value="verify_reminder">{{ __('email_admin.test') }}</button>
            </header>
            @if(is_string(request()->query('test')) && \Illuminate\Support\Str::isUuid(request()->query('test')))
                <p role="status" id="email-result" data-status="{{ route('admin.email.result',request()->query('test')) }}">{{ __('email_admin.sending') }}</p>
            @endif
            <div class="em-line em-tools">
                <div class="em-tabs">
                    @foreach(['edit','preview','numbers'] as $tab)
                        <button type="button" data-tab="{{ $tab }}" aria-pressed="{{ $loop->first?'true':'false' }}" aria-controls="em-{{ $tab }}">{{ __('email_admin.'.$tab) }}</button>
                    @endforeach
                </div>
                <select class="sh-input" id="em-language" aria-label="{{ __('email_admin.language') }}">
                    @foreach(config('interface.locales') as $code=>$info)
                    <option value="{{ $code }}" @selected($lang===$code)>{{ $flags[$code] ?? '' }} {{ $info['name'] }}</option>
                    @endforeach
                </select>
            </div>
            <div id="em-edit" data-panel="edit">
                @foreach($types as $type)
                <div class="em-fields" data-editor="{{ $type }}" @if(!$loop->first)hidden @endif>
                    @foreach(\App\Services\EmailExamples::fields($settings,$type,$lang) as $i=>$text)
                    <label>{{ __('reminders.'.['subject','body','button'][$i]) }}
                        <textarea class="sh-input" data-field="{{ $i }}" required maxlength="{{ [150,1500,60][$i] }}" rows="{{ $i===1?8:1 }}" lang="{{ $lang }}" dir="{{ config("interface.locales.$lang.direction") }}" name="texts[{{ $type }}][{{ $i }}]">{{ old("texts.$type.$i",$text) }}</textarea>
                    </label>
                    @endforeach
                </div>
                @endforeach
                <div class="em-fields" data-editor="purchase-thanks" hidden>
                    @foreach(\App\Services\PurchaseThanks::fields($settings, $lang) as $i => $text)
                        <label>{{ __("email_admin.purchase_fields.$i") }}
                            <textarea class="sh-input" data-field="{{ $i }}" required maxlength="{{ $i === 0 ? 150 : 500 }}" rows="2" lang="{{ $lang }}" dir="{{ config("interface.locales.$lang.direction") }}" name="purchase[{{ $i }}]">{{ old("purchase.$i", $text) }}</textarea>
                        </label>
                    @endforeach
                </div>
                <div id="em-actions" class="em-line"><p>{{ __('email_admin.hint') }}</p><button class="sh-btn sh-btn--primary">{{ __('reminders.save') }}</button></div>
                <div id="em-readonly" hidden>
                    <strong>{{ __('email_admin.readonly') }}</strong>
                    <label>{{ __('reminders.subject') }}<input class="sh-input" id="em-subject" readonly dir="auto"></label>
                    <label>{{ __('reminders.body') }}<textarea class="sh-input" id="em-body" readonly rows="10" dir="auto"></textarea></label>
                </div>
            </div>
            <div id="em-preview" data-panel="preview" hidden>
                <div class="em-line"><p>{{ __('email_admin.sample') }}</p><div class="em-segments">
                    @foreach(['desktop','phone'] as $mode)<button type="button" data-mode="{{ $mode }}" aria-pressed="{{ $loop->first?'true':'false' }}">{{ __('email_admin.'.$mode) }}</button>@endforeach
                </div></div>
                <div id="em-frame-box"><iframe title="{{ __('email_admin.preview') }}" sandbox="allow-same-origin"></iframe></div>
            </div>
            <div id="em-numbers" data-panel="numbers" hidden>
                <div class="em-segments" aria-label="{{ __('email_admin.range') }}">
                    @foreach([7,30,'all'] as $range)<button type="button" data-days="{{ $range }}" aria-pressed="{{ $loop->first?'true':'false' }}">{{ $range==='all'?__('email_admin.all'):__('email_admin.days',['days'=>$range]) }}</button>@endforeach
                </div>
                <div class="em-counts">
                    @foreach($events as $event)<div class="em-metric"><span>{{ __('reminders.'.$event) }}</span><strong data-count="{{ $event }}"></strong></div>@endforeach
                </div>
                <p id="em-explanation"></p>
            </div>
        </section>
    </div>
</form>
@include('pages.admin.email.script')
@endsection
