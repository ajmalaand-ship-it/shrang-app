@extends('emails.layouts.transactional')

@section('content')
    <p>Thanks, {{ $ticket->name }}. We received your message about "{{ $ticket->subject }}" and usually reply within 1–2 days. You can reply to this email to add details.</p>
@endsection
