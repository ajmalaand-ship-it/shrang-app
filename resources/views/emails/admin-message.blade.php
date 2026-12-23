@extends('emails.layouts.transactional')
@section('content')
<div dir="auto" style="text-align:start;overflow-wrap:anywhere">{!! nl2br(e($body)) !!}</div>
@endsection
