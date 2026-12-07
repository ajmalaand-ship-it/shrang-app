@extends('emails.layouts.transactional')

@section('content')
<h1 style="margin:0 0 18px;font-size:26px;color:#211914;">{{ __('pages.mail.google_code') }}</h1>
<p style="margin:0 0 16px;font-size:28px;font-weight:bold;letter-spacing:5px">{{ $confirmationCode }}</p>
<p style="margin:0 0 16px;line-height:1.65;">{{ __('pages.mail.google_expiry') }}</p>
@endsection
