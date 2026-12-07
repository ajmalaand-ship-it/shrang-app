@extends('emails.layouts.transactional')

@section('content')
<p>{{ __('pages.mail.support_message', ['name' => $ticket->name, 'subject' => $ticket->subject]) }}</p>
@endsection
