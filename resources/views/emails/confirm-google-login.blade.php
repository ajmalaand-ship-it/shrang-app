@extends('emails.layouts.transactional')
@section('content')
<h1>Confirm your Shrang account</h1>
<p>Use this code to confirm Google Login for your Shrang account:</p>
<p style="font-size:28px;font-weight:bold;letter-spacing:5px">{{ $confirmationCode }}</p>
<p>The confirmation expires 10 minutes after the original request. A new code replaces any previous code.</p>
<p>If you did not request Google Login, ignore this email.</p>
@endsection
