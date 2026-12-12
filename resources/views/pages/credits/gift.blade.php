@extends('layouts.app')
@section('title', __('gifts.title'))

@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow">
    <h1 class="sh-heading">{{ __('gifts.title') }}</h1>
    <div class="sh-card">
        <div class="sh-card__body">
            <p>{{ $package->displayName() }} · {{ __('gifts.pack_credits', ['count' => \App\Services\InterfaceFormat::number($package->credits)]) }} · {{ \App\Services\InterfaceFormat::price($package->price_cents, $package->currency) }}</p>
            <form method="POST" action="{{ route('gifts.store', $package) }}" class="sh-stack">
                @csrf
                @foreach(['recipient_email' => 'email', 'sender_name' => 'text'] as $field => $type)
                    <div class="sh-form-group">
                        <label class="sh-label" for="{{ $field }}">{{ __('gifts.'.$field) }}</label>
                        <input class="sh-input" id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" dir="auto"
                            maxlength="{{ $type === 'email' ? 200 : 100 }}" @required($type === 'email')
                            value="{{ old($field, $field === 'sender_name' ? auth()->user()->name : $receiver) }}">
                        @error($field)<p class="sh-field-error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <div class="sh-form-group">
                    <label class="sh-label" for="gift-message">{{ __('gifts.message') }}</label>
                    <textarea class="sh-input" id="gift-message" name="message" rows="3" maxlength="200" dir="auto">{{ old('message') }}</textarea>
                    @error('message')<p class="sh-field-error">{{ $message }}</p>@enderror
                </div>
                <div class="sh-form-group">
                    <label class="sh-label" for="gift-locale">{{ __('gifts.locale') }}</label>
                    <select class="sh-input" id="gift-locale" name="locale">
                        @foreach(config('interface.locales') as $code => $profile)
                            <option value="{{ $code }}" @selected(old('locale', app()->getLocale()) === $code)>{{ $profile['name'] }}</option>
                        @endforeach
                    </select>
                    @error('locale')<p class="sh-field-error">{{ $message }}</p>@enderror
                </div>
                @error('gift')<p class="sh-field-error" role="alert">{{ $message }}</p>@enderror
                <button class="sh-btn sh-btn--primary" type="submit">{{ __('gifts.pay') }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
