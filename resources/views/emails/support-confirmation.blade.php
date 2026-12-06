@extends('emails.layouts.transactional')

@section('content')
<p>{{ __('copy.support_message', ['name' => $ticket->name, 'subject' => $ticket->subject]) }}</p>
@endsection
