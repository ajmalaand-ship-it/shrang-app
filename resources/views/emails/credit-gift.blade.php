@extends('emails.layouts.transactional')

@section('content')
<p>{{ __('gifts.received', ['name' => $gift->displaySender(), 'count' => $gift->order->purchased_credits]) }}</p>
@if(filled($gift->message))
    <p style="white-space:pre-line;" dir="auto">{{ $gift->message }}</p>
@endif
<p>{{ __('gifts.email_usage') }}</p>
<p><a style="display:inline-block;background:#e86f2a;border-radius:8px;padding:13px 22px;color:#fff;text-decoration:none;font-weight:700;" href="{{ $giftLink }}">{{ __('gifts.open') }}</a></p>
@endsection
