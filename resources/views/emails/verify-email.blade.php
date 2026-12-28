@extends('emails.layouts.transactional', ['confirmationOnly' => true])

@section('content')
<p style="margin:0 0 16px;line-height:1.65;">{{ __('confirmation.message') }}</p>
@endsection

@section('after_action')
<p style="margin:0 0 16px;line-height:1.65;">{{ __('confirmation.ignore') }}</p>
@endsection
