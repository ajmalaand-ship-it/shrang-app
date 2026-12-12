<!doctype html>
<html lang="{{ $lang }}" dir="{{ $profile['direction'] }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ __('reminders.preferences', [], $lang) }}</title></head>
<body style="max-width:32rem;margin:10vh auto;padding:1rem;font:18px/1.6 sans-serif">
<strong style="color:#b74408">{{ $profile['brand'] }}</strong>
<h1>{{ __('reminders.preferences', [], $lang) }}</h1>
@if($off)<p>{{ __('reminders.off', [], $lang) }}</p>
@else<form method="post"><button style="background:#b74408;color:white;border:0;border-radius:25px;padding:12px 22px;font:inherit">{{ __('reminders.stop', [], $lang) }}</button></form>@endif
</body></html>
