@extends('layouts.admin')
@section('title', __('reminders.email'))
@section('content')
@php($types = \App\Services\Reminders::TYPES)
@php($events = \App\Services\Reminders::EVENTS)
<div class="sh-card" style="padding:1.5rem;overflow:auto">
<h1>{{ __('reminders.email') }}</h1>
@if(session('reminder_status'))<p role="status">{{ __('reminders.'.session('reminder_status')) }}</p>@endif
@foreach($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
<table style="width:100%;text-align:start">
<thead><tr><th>{{ __('reminders.email') }}</th>@foreach($events as $event)<th>{{ __('reminders.'.$event) }}</th>@endforeach</tr></thead>
<tbody>@foreach($types as $type)
<tr><th>{{ __('reminders.'.$type.'.0') }}</th>@foreach($events as $event)<td style="text-align:center">{{ $stats->get($type)?->$event ?? 0 }}</td>@endforeach</tr>
@endforeach</tbody></table>
<nav style="display:flex;flex-wrap:wrap;gap:1rem;margin:1.5rem 0">
@foreach(config('interface.locales') as $code=>$info)
<a href="{{ route('admin.email',['language'=>$code]) }}" @if($lang===$code)aria-current="page" style="font-weight:bold;text-decoration:underline"@endif>{{ $info['name'] }}</a>
@endforeach</nav>
<form method="post" action="{{ route('admin.email.save') }}">
@csrf
<input type="hidden" name="language" value="{{ $lang }}">
<fieldset style="margin:1rem 0;padding:1rem;border:1px solid #999;border-radius:12px">
    <label><input type="checkbox" name="sending_enabled" value="1" @checked($settings->sending_enabled) @disabled(!$tested && !$settings->sending_enabled)> {{ __('reminders.global') }}</label>
    @if(!$tested && !$settings->sending_enabled)<p>{{ __('reminders.test_first') }}</p>@endif
    <button type="submit" class="sh-btn sh-btn--primary">{{ __('reminders.save') }}</button>
</fieldset>
<label>{{ __('reminders.cap') }} <input required type="number" name="cap" min="0" max="100000" value="{{ old('cap',$settings->cap) }}"></label>
<label>{{ __('reminders.address') }} <input name="address" maxlength="255" value="{{ old('address',$settings->address) }}"></label>
@foreach($types as $type)
<fieldset style="margin:1rem 0;padding:1rem;border:1px solid #999;border-radius:12px">
<legend><label><input type="checkbox" name="enabled[]" value="{{ $type }}" @checked(in_array($type, old('enabled',$settings->enabled)))> {{ __('reminders.'.$type.'.0') }}</label></legend>
@foreach($settings->texts[$lang][$type] ?? __('reminders.'.$type, [], $lang) as $i=>$text)
<label style="display:block;margin-bottom:.6rem">{{ __('reminders.'.['subject','body','button'][$i]) }}
<textarea style="display:block;width:100%;padding:.4rem" required rows="{{ $i===1?3:1 }}" lang="{{ $lang }}" dir="{{ config("interface.locales.$lang.direction") }}" name="texts[{{ $type }}][{{ $i }}]">{{ old("texts.$type.$i",$text) }}</textarea></label>
@endforeach
<button class="sh-btn" name="preview" value="{{ $type }}">{{ __('reminders.preview') }}</button>
</fieldset>
@endforeach
<button class="sh-btn sh-btn--primary">{{ __('reminders.save') }}</button>
</form></div>
@endsection
