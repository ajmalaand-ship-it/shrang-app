@extends('emails.layouts.transactional')

@section('content')
<h1 style="margin:0 0 18px;font-size:26px;color:#211914;">{{ __('copy.welcome_greeting', ['name' => $name]) }}</h1>
@if($credits > 0)
<p style="margin:0 0 16px;line-height:1.65;">{{ __('copy.welcome_credits', ['credits' => $credits]) }}</p>
@elseif($verificationBonus !== null)
<p style="margin:0 0 16px;line-height:1.65;">{{ __('copy.welcome_pending', ['bonus' => $verificationBonus]) }}</p>
@endif
<p style="margin:0 0 16px;line-height:1.65;">{{ __('copy.welcome_intro') }}</p>
<ul style="margin:0 0 18px;padding-left:22px;line-height:1.75;">
<li>{{ __('copy.welcome_song') }}</li>
<li>{{ __('copy.welcome_writer') }}</li>
<li>{{ __('copy.welcome_background') }}</li>
<li>{{ __('copy.welcome_reels') }}</li>
</ul>
<p style="margin:0 0 16px;line-height:1.65;">{{ __('copy.welcome_languages', ['count' => $languageCount]) }}</p>
@endsection

@section('after_action')
<p style="margin:0 0 16px;line-height:1.65;">{{ __('copy.welcome_reply') }}</p>
@endsection
