@extends('emails.layouts.transactional')

@section('content')
    <h1 style="margin:0 0 18px;font-size:26px;color:#211914;">Verify your email</h1>
    <p style="margin:0;line-height:1.65;">Hello,</p>
    <p style="margin:12px 0 0;line-height:1.65;">Please verify your email address to finish setting up your Shrang account.</p>
@endsection

@section('after_action')
    <p style="margin:0;line-height:1.65;color:#5b4b42;">This link expires in one hour. If you did not create this account, you can ignore this email.</p>
@endsection
