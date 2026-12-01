@extends('emails.layouts.transactional')

@section('content')
    <h1 style="margin:0 0 18px;font-size:26px;color:#211914;">Welcome to Shrang, {{ $name }}!</h1>
    <p style="margin:0 0 16px;line-height:1.65;">@if($credits > 0)Your account is ready. You have <strong>{{ $credits }} free credits</strong> to start creating music from your words.@elseif($verificationBonusMessage){{ $verificationBonusMessage }}@else Your account is ready. Welcome to Shrang.@endif</p>
    <p style="margin:0 0 8px;line-height:1.65;"><strong>What you can do:</strong></p>
    <ul style="margin:0 0 18px;padding-left:22px;line-height:1.75;">
        <li>Turn poetry or lyrics into an original song</li>
        <li>Generate background music for your content</li>
        <li>Create shareable reels for social media</li>
    </ul>
    <p style="margin:0;line-height:1.65;">Shrang supports {{ implode(', ', $generationLanguageNames) }}.</p>
@endsection

@section('after_action')
    <p style="margin:0;line-height:1.65;">If you have any questions, reply to this email and we will help you.</p>
@endsection
