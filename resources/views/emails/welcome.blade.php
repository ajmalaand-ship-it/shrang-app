@extends('emails.layouts.transactional')

@section('content')
<h1 style="margin:0 0 18px;font-size:26px;color:#211914;">{{ __('pages.mail.welcome_greeting', ['name' => $name]) }}</h1>
@if($credits > 0)
<p style="margin:0 0 16px;line-height:1.65;">{{ \App\Services\ArabicCount::label('pages.mail.welcome_credits', ['credits' => $credits]) }}</p>
@elseif($verificationBonus !== null)
<p style="margin:0 0 16px;line-height:1.65;">{{ \App\Services\ArabicCount::label('pages.mail.welcome_pending', ['bonus' => $verificationBonus]) }}</p>
@endif
<p style="margin:0 0 16px;line-height:1.65;">{{ __('pages.mail.welcome_intro') }}</p>
<ul style="margin:0 0 18px;padding-left:22px;line-height:1.75;">
<li>{{ __('pages.mail.welcome_song') }}</li>
<li>{{ __('pages.mail.welcome_writer') }}</li>
<li>{{ __('pages.mail.welcome_background') }}</li>
<li>{{ __('pages.mail.welcome_reels') }}</li>
</ul>
<p style="margin:0 0 16px;line-height:1.65;">{{ \App\Services\ArabicCount::label('pages.mail.welcome_languages', ['count' => $languageCount]) }}</p>
@endsection

@section('after_action')
<p style="margin:0 0 16px;line-height:1.65;">{{ __('pages.mail.welcome_reply') }}</p>
@endsection
