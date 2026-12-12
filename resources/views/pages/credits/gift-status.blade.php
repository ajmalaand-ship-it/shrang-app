@extends('layouts.app')
@section('title', __('gifts.title'))

@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow">
    <div class="sh-card">
        <div class="sh-card__body">
            @if($gift->status === null)
                <h1 class="sh-heading">{{ __('gifts.confirming') }}</h1>
                <p>{{ __('gifts.refresh') }}</p>
                <a class="sh-btn sh-btn--ghost" href="{{ route('gifts.show', $gift) }}">{{ __('gifts.check_status') }}</a>
            @elseif($unavailable)
                <h1 class="sh-heading">{{ __('checkout.unavailable') }}</h1>
            @elseif($gift->status === 'cancelled')
                <h1 class="sh-heading">{{ __('gifts.cancelled') }}</h1>
            @else
                <h1 class="sh-heading">{{ __('gifts.sent') }}</h1>
                <p>{{ __('gifts.next_step', ['email' => $gift->recipient_email]) }}</p>
            @endif
        </div>
    </div>
</div>
@endsection
