@extends('emails.layouts.transactional', ['subjectLine' => $title, 'actionUrl' => $action, 'actionText' => $button])
@section('content')
<h1 data-mail-title style="margin:0 0 18px;font-size:25px;color:#211914">{{ $title }}</h1>
<p data-mail-body style="white-space:pre-line;line-height:1.85">{{ $body }}</p>
@endsection
@section('after_action')
@if(($type ?? null) === 'verify_reminder')
<p>{{ __('pages.mail.verify_expiry') }}</p>
@endif
@endsection
@section('footer')
<p style="margin:18px 0 0;font-size:16px;line-height:1.6">
<a style="display:inline-block;padding:10px 18px;background:#fff1e7;color:#783110;border-radius:8px;font-weight:bold;text-decoration:underline" @if($stop) href="{{ $stop }}" @else aria-disabled="true" @endif>{{ __('reminders.stop') }}</a><br>
<a style="display:inline-block;padding:10px;color:#ffbf94;text-decoration:underline" @if($unsubscribe) href="{{ $unsubscribe }}" @else aria-disabled="true" @endif>{{ __('reminders.preferences') }}</a></p>
@endsection
