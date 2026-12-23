@extends('layouts.admin')
@section('title', __('admin_email.write'))
@section('content')
<div class="sh-card" style="max-width:42rem;min-width:0;overflow-wrap:anywhere">
    <div class="sh-card__body">
        <a href="{{ route('admin.users.show', $user) }}">{{ __('admin_email.back') }}</a>
        <h1>{{ __($token ?? null ? 'admin_email.preview' : 'admin_email.write') }}</h1>
        <p><bdi>{{ $user->email }}</bdi></p>
        @foreach($errors->all() as $error)
            <p role="alert">{{ $error }}</p>
        @endforeach
        @if($blocked)
            <p role="alert">{{ __('admin_email.blocked') }}</p>
        @else
            @isset($token)
                <h2 dir="auto">{{ $data['subject'] }}</h2>
                <div dir="auto" style="white-space:pre-wrap;text-align:start">{{ $data['body'] }}</div>
                <p>{{ empty($data['amount']) ? __('admin_email.none') : __('admin_email.grant', ['amount'=>$data['amount']]) }}</p>
                @if(!empty($data['reason']))<p dir="auto">{{ $data['reason'] }}</p>@endif
                <form method="post" action="{{ route('admin.users.send', $user) }}">
                    @csrf
                    <input type="hidden" name="preview" value="{{ $token }}">
                    <button class="sh-btn sh-btn--primary" type="submit">{{ __('admin_email.send') }}</button>
                </form>
                <details><summary>{{ __('admin_email.edit') }}</summary>
            @endisset
            <form method="post" action="{{ route('admin.users.preview', $user) }}" style="display:grid;grid-template-columns:minmax(0,1fr);gap:1rem">
                @csrf
                <label class="sh-field">{{ __('admin_email.subject') }}
                    <input class="sh-input" required dir="auto" maxlength="200" name="subject" value="{{ old('subject', $data['subject'] ?? '') }}">
                </label>
                <label class="sh-field">{{ __('admin_email.body') }}
                    <textarea class="sh-textarea" required dir="auto" rows="8" maxlength="10000" name="body" style="width:100%;text-align:start;line-height:1.9">{{ old('body', $data['body'] ?? '') }}</textarea>
                </label>
                <details @if(old('amount', $data['amount'] ?? null) || old('reason')) open @endif>
                    <summary>{{ __('admin_email.credits') }}</summary>
                    <label class="sh-field">{{ __('admin_email.amount') }}
                        <input class="sh-input" type="number" name="amount" min="1" max="10000" value="{{ old('amount', $data['amount'] ?? '') }}">
                    </label>
                    <label class="sh-field">{{ __('admin_email.reason') }}
                        <input class="sh-input" dir="auto" name="reason" maxlength="200" value="{{ old('reason', $data['reason'] ?? '') }}">
                    </label>
                </details>
                <button class="sh-btn sh-btn--primary" type="submit">{{ __('admin_email.preview') }}</button>
            </form>
            @isset($token)</details>@endisset
        @endif
    </div>
</div>
@endsection
