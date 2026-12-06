@extends('emails.layouts.transactional')

@section('content')
    <p>Hi {{ $name }}, some of your creations on Shrang will be deleted on {{ $date }}:</p>
    <ul>
        @foreach($titles as $title)
            <li>{{ $title }}</li>
        @endforeach
    </ul>
    <p>Download them from My Clips to keep them.</p>
    <p><a href="{{ route('dashboard') }}" style="display:inline-block;padding:10px 14px;background:#a64016;color:#fff;text-decoration:none;border-radius:5px;">Open My Clips</a></p>
    <p>Shrang keeps files for {{ $keepDays }} days after creation. Questions? Reply to this email or write to support@shrang.com.</p>
@endsection
