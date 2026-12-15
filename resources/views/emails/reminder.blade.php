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
<p data-reminder-links style="margin:8px 0 0;text-align:center;font-size:12px;line-height:1.5;color:#b9aaa0;white-space:nowrap">
    <a style="color:#b9aaa0;text-decoration:underline" @if($stop) href="{{ $stop }}" @else aria-disabled="true" @endif>{{ __('reminders.stop') }}</a>
    ·
    <a style="color:#b9aaa0;text-decoration:underline" @if($unsubscribe) href="{{ $unsubscribe }}" @else aria-disabled="true" @endif>{{ __('reminders.footer_settings') }}</a>
</p>
@endsection
