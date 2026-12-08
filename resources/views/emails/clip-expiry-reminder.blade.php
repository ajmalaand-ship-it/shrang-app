@extends('emails.layouts.transactional')

@section('content')
<p style="margin:0 0 16px;line-height:1.65;">{{ __('pages.mail.expiry_intro', ['name' => $name, 'date' => $date]) }}</p>
<ul style="margin:0 0 18px;padding-left:22px;line-height:1.75;">
@foreach($titles as $title)
<li>{{ $title }}</li>
@endforeach
</ul>
<p style="margin:0 0 16px;line-height:1.65;">{{ __('pages.mail.expiry_download') }}</p>
<p style="margin:0 0 16px;line-height:1.65;"><a href="{{ route('dashboard') }}" style="display:inline-block;padding:10px 14px;background:#a64016;color:#fff;text-decoration:none;border-radius:5px;">{{ __('pages.mail.expiry_button') }}</a></p>
<p style="margin:0 0 16px;line-height:1.65;">{{ \App\Services\ArabicCount::label('pages.mail.expiry_message', ['keepDays' => $keepDays]) }}</p>
@endsection
