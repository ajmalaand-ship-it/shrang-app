@extends('emails.layouts.transactional')

@section('content')
    <h1 style="margin:0 0 18px;font-size:26px;color:#211914;">Reset your password</h1>
    <p style="margin:0;line-height:1.65;">Hello,</p>
    <p style="margin:12px 0 0;line-height:1.65;">We received a request to reset the password for your Shrang account.</p>
@endsection

@section('after_action')
    <p style="margin:0;line-height:1.65;color:#5b4b42;">This password reset link expires in {{ $expireMinutes }} minutes. If you did not request a password reset, you can ignore this email.</p>
@endsection
