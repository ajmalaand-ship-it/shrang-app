@extends('layouts.admin')
@section('title', __('reminders.email'))
@push('head')
<style>
@font-face{font-family:Vazirmatn;src:url('/css/email/vazirmatn.woff2') format('woff2');font-weight:100 900}
.email-admin {max-width:1200px;margin:auto;display:grid;gap:20px;grid-template-columns:minmax(0,1fr)}
.email-admin :is(h1,h2,h3,p){margin:0}
.email-admin .sh-card{min-width:0;overflow:hidden}
.email-admin .sh-card__body{padding:18px}
.email-admin .sh-card__header,.email-row{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px}
.email-admin .sh-card__header{padding:16px 18px;border-bottom:1px solid #ffffff1a}
.email-admin .sh-input{width:100%;box-sizing:border-box;margin-top:6px;font:inherit;line-height:1.55}
.email-admin textarea{resize:vertical;min-height:54px}
.email-admin [dir=rtl]{font-family:Vazirmatn,Tahoma,sans-serif;line-height:2}
.email-admin .email-fields{display:grid;gap:14px;align-content:start;min-width:0}
.email-admin .email-setting{display:grid;grid-template-columns:minmax(130px,1fr) minmax(0,3fr);gap:15px}
.email-admin .email-tabs{display:flex;flex-wrap:wrap;gap:6px}
.email-admin .email-tabs a,.email-admin .email-mode{display:inline-flex;align-items:center;padding:8px 12px;border:1px solid #ffffff30;background:transparent;border-radius:20px;color:inherit;cursor:pointer;text-decoration:none}
.email-admin [aria-current=page],.email-admin .email-mode[aria-pressed=true]{background:#f48944;color:#24160e;border-color:transparent}
.email-admin .email-switch{position:relative;appearance:none;flex:none;width:44px;height:25px;background:#66615e;border:1px solid #ffffff30;border-radius:20px;cursor:pointer}
.email-switch:before{content:'';position:absolute;top:3px;left:3px;background:white;border-radius:50%;width:17px;height:17px}
.email-admin .email-switch:checked{background:#d65c16}
.email-switch:checked:before{left:22px}
.email-switch:disabled{opacity:.5;cursor:default}
.email-admin .email-grid{display:grid;grid-template-columns:minmax(300px,4fr) minmax(0,6fr);gap:20px;align-items:start}
.email-admin .email-preview{min-width:0;display:grid;grid-template-columns:minmax(0,1fr);gap:10px}
.email-preview iframe{border:0;border-radius:12px;width:100%;height:630px;margin:auto;background:#171310}
.email-preview iframe.phone{max-width:375px}
.email-admin .email-muted{font-size:14px;line-height:1.5;color:#cec3ba}
.email-admin .email-status{color:#ffad75;font-weight:600}
.email-admin .sh-btn{white-space:normal}
.email-admin details summary{cursor:pointer;list-style:none}
.email-admin details summary:after{content:'+';color:#ffad75;font-size:20px}
.email-admin details[open] summary:after{content:'−'}
@media(max-width:1120px){.email-admin .email-grid{grid-template-columns:minmax(0,1fr)}}
@media(max-width:600px){.email-admin .email-setting{grid-template-columns:minmax(0,1fr)}.email-admin .sh-card__body{padding:12px}.email-preview iframe{height:530px}}
</style>
@endpush
@section('content')
@php($types = \App\Services\Reminders::TYPES)
@php($events = \App\Services\Reminders::EVENTS)
<form class="email-admin" method="post" action="{{ route('admin.email.save') }}">
@csrf
<input type="hidden" name="language" value="{{ $lang }}">
<div class="email-row"><h1 class="sh-heading">{{ __('reminders.email') }}</h1>
<p class="email-status">{{ __('email_admin.'.($settings->sending_enabled?'on':'paused')) }}</p></div>
@if(session('reminder_status'))<p role="status">{{ __('reminders.'.session('reminder_status')) }}</p>@endif
@if(is_string(request()->query('test')) && \Illuminate\Support\Str::isUuid(request()->query('test')))
<p role="status" id="email-result" data-status="{{ route('admin.email.result',request()->query('test')) }}">{{ __('email_admin.sending') }}</p>
@endif
@foreach($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
<section class="sh-card">
<div class="sh-card__header">
<label class="email-row"><input class="email-switch" role="switch" type="checkbox" name="sending_enabled" value="1" @checked($settings->sending_enabled) @disabled(!$tested && !$settings->sending_enabled)> {{ __('reminders.global') }}</label>
<button type="submit" class="sh-btn sh-btn--primary">{{ __('reminders.save') }}</button>
</div>
<div class="sh-card__body email-fields">
@if(!$tested && !$settings->sending_enabled)<p class="email-muted" id="email-test-help">{{ __('reminders.test_first') }}</p>@endif
<div class="email-setting">
<label>{{ __('reminders.cap') }}<input class="sh-input" required type="number" name="cap" min="0" max="100000" value="{{ old('cap',$settings->cap) }}"></label>
<label>{{ __('reminders.address') }}<input class="sh-input" name="address" maxlength="255" value="{{ old('address',$settings->address) }}"></label>
</div></div></section>
<section class="sh-card"><h2 class="sh-card__header">{{ __('email_admin.stats') }}</h2>
<div class="sh-card__body" style="overflow:auto">
<table class="admin-page__table">
<thead><tr><th>{{ __('reminders.email') }}</th>@foreach($events as $event)<th>{{ __('reminders.'.$event) }}</th>@endforeach</tr></thead>
<tbody>@foreach($types as $type)
<tr><th>{{ __('email_admin.'.$type) }}</th>@foreach($events as $event)<td>{{ $stats->get($type)?->$event ?? 0 }}</td>@endforeach</tr>
@endforeach</tbody></table>
</div></section>
<nav class="email-tabs" aria-label="{{ __('email_admin.language') }}">
@foreach(config('interface.locales') as $code=>$info)
<a href="{{ route('admin.email',['language'=>$code]) }}" lang="{{ $code }}" @if($lang===$code)aria-current="page"@endif>{{ $info['name'] }}</a>
@endforeach</nav>
<h2>{{ __('email_admin.reminders') }}</h2>
<p class="email-muted">{{ __('email_admin.hint') }} {{ __('email_admin.sample') }}</p>
@foreach($examples as $type=>$sample)
@php($editable=in_array($type,$types,true))
@if($type==='welcome')<h2>{{ __('email_admin.account') }}</h2>@endif
<section class="sh-card" data-email="{{ $type }}">
@if($editable)
<div class="sh-card__header"><h3>{{ __('email_admin.'.$type) }}</h3>
<input class="email-switch" role="switch" aria-label="{{ __('email_admin.'.$type) }}" type="checkbox" name="enabled[]" value="{{ $type }}" @checked(in_array($type,old('enabled',$settings->enabled)))></div>
@else
<details><summary class="sh-card__header">{{ __('email_admin.'.$type) }}</summary>
@endif
<div class="sh-card__body email-grid">
<div class="email-fields">
@if($editable)
@foreach(\App\Services\EmailExamples::fields($settings,$type,$lang) as $i=>$text)
<label>{{ __('reminders.'.['subject','body','button'][$i]) }}
<textarea class="sh-input" data-field="{{ $i }}" required maxlength="{{ [150,1500,60][$i] }}" rows="{{ $i===1?8:2 }}" lang="{{ $lang }}" dir="{{ config("interface.locales.$lang.direction") }}" name="texts[{{ $type }}][{{ $i }}]">{{ old("texts.$type.$i",$text) }}</textarea></label>
@endforeach
@else
<p class="email-muted">{{ __('reminders.subject') }}</p>
<strong dir="auto">{{ $sample['title'] }}</strong>
@endif
<div class="email-row">
@if($editable)<button class="sh-btn" type="submit">{{ __('reminders.save') }}</button>@endif
<button class="sh-btn sh-btn--primary" type="submit" name="preview" value="{{ $type }}">{{ $editable?__('reminders.preview'):__('email_admin.test') }}</button>
</div></div>
<div class="email-preview">
<div class="email-row"><strong>{{ __('email_admin.preview') }}</strong>
<div>@foreach(['desktop','phone'] as $mode)
<button class="email-mode" type="button" data-mode="{{ $mode }}" aria-pressed="{{ $mode==='desktop'?'true':'false' }}">{{ __('email_admin.'.$mode) }}</button>
@endforeach</div></div>
<iframe title="{{ __('email_admin.'.$type) }}" sandbox="allow-same-origin" srcdoc="{{ $sample['html'] }}"></iframe>
</div></div>
@if(!$editable)</details>@endif
</section>
@endforeach
</form>
<script>
(() => {
    const name = {{ Js::from(auth()->user()->name ?: __('reminders.anonymous', [], $lang)) }};
    document.querySelectorAll('[data-email]').forEach(card => {
        const frame = card.querySelector('iframe');
        const update = () => {
            card.querySelectorAll('[data-field]').forEach(field => {
                const node = frame.contentDocument?.querySelector(['[data-mail-title]', '[data-mail-body]', '[data-mail-button]'][field.dataset.field]);
                if(node) node.textContent = field.value.replace(/\{(name|credits)\}/g, (_, key) => key === 'name' ? name : '20');
            });
        };
        const resize = () => {
            const space = frame.parentElement.clientWidth;
            if(!space) return;
            const phone = frame.classList.contains('phone');
            const zoom = phone ? 1 : Math.min(1, space/620);
            frame.style.zoom = zoom;
            frame.style.width = phone ? '100%' : Math.max(620,space)+'px';
            frame.style.height = phone ? '630px' : Math.min(1050,630/zoom)+'px';
        };
        new ResizeObserver(resize).observe(frame.parentElement);
        frame.addEventListener('load', () => {
            frame.contentDocument.addEventListener('click', event => event.preventDefault());
            update();
        });
        card.addEventListener('input', update);
        card.querySelectorAll('[data-mode]').forEach(button => button.addEventListener('click', () => {
            frame.classList.toggle('phone', button.dataset.mode === 'phone');
            resize();
            card.querySelectorAll('[data-mode]').forEach(item => item.setAttribute('aria-pressed', String(item === button)));
        }));
    });
    const result=document.querySelector('#email-result');
    if(!result) return;
    let attempts=0;
    async function check(){
        try {
            const response=await fetch(result.dataset.status,{headers:{Accept:'application/json'},cache:'no-store'});
            if(!response.ok) throw Error();
            const data=await response.json();
            result.textContent=data.message;
            if(!data.pending) {
                if(data.ok) {
                    document.getElementById('email-test-help')?.remove();
                    const toggle=document.querySelector('[name=sending_enabled]');
                    if(toggle.disabled) toggle.disabled=false;
                }
                return;
            }
        } catch {}
        if(++attempts<60) setTimeout(check,2000);
        else result.textContent={{ Js::from(__('email_admin.timeout')) }};
    }
    check();
})();
</script>
@endsection
