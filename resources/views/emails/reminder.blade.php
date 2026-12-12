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
<p><a style="color:#e99a6c" href="{{ $stop }}">{{ __('reminders.stop') }}</a> ·
<a style="color:#e99a6c" href="{{ $unsubscribe }}">{{ __('reminders.preferences') }}</a></p>
@if($address)<p>{{ $address }}</p>@endif
@endsection
