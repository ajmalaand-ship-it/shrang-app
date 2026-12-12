@extends('emails.layouts.transactional', ['actionUrl' => $giftLink, 'actionText' => __('gifts.open')])

@section('content')
<p>{{ __('reminders.gift_intro') }}</p>
<p>{{ __('gifts.received', ['name' => $gift->displaySender(), 'count' => $gift->order->purchased_credits]) }}</p>
@if(filled($gift->message))
    <p style="white-space:pre-line;" dir="auto">{{ $gift->message }}</p>
@endif
<p>{{ __('gifts.email_usage') }}</p>
@endsection
