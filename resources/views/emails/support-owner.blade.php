@extends('emails.layouts.transactional')

@section('content')
    <h1>{{ $ticket->subject }}</h1>
    <p>{{ $ticket->name }} · {{ $ticket->email }}</p>
    <p style="white-space:pre-wrap;">{{ $ticket->message }}</p>
    @if($ticket->song_link)<p>Song link · {{ $ticket->song_link }}</p>@endif
    @if($ticket->account_context)
        <p>User {{ $ticket->user_id }} · {{ $ticket->account_context['plan'] }} · {{ $ticket->account_context['credits'] }} available credits</p>
    @endif
    <p><a href="{{ route('admin.support.messages.show', $ticket) }}">Open message in Admin</a></p>
@endsection
