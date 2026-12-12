<!doctype html>
<html lang="{{ $lang }}" dir="{{ $profile['direction'] }}">
<body style="background:#f8f7f4;color:#242126;font:17px/1.6 Arial,sans-serif;padding:20px">
<div style="max-width:520px;margin:auto;background:white;padding:28px;border-radius:16px" dir="{{ $profile['direction'] }}">
<strong style="color:#b74408;font-size:24px">{{ $profile['brand'] }}</strong>
<h1 style="font-size:22px">{{ $title }}</h1>
<p style="white-space:pre-line">{{ $body }}</p>
<a style="display:inline-block;padding:10px 24px;border-radius:24px;background:#b74408;color:white;text-decoration:none" href="{{ $action }}">{{ $button }}</a>
<p style="font-size:14px"><a href="{{ $stop }}">{{ __('reminders.stop', [], $lang) }}</a><br>
<a href="{{ $unsubscribe }}">{{ __('reminders.preferences', [], $lang) }}</a></p>
@if($address)<p>{{ $address }}</p>@endif
</div></body></html>
