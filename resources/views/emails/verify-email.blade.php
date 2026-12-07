@extends('emails.layouts.transactional')

@section('content')
<h1 style="margin:0 0 18px;font-size:26px;color:#211914;">{{ __('pages.mail.verify_heading') }}</h1>
<p style="margin:0 0 16px;line-height:1.65;">{{ __('pages.mail.verify_message') }}</p>
@endsection

@section('after_action')
<p style="margin:0 0 16px;line-height:1.65;">{{ __('pages.mail.verify_expiry') }}</p>
@endsection
