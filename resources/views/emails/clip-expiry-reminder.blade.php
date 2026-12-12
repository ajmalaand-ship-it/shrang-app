@extends('emails.layouts.transactional', ['actionUrl' => \App\Services\InterfaceLinks::route('dashboard'), 'actionText' => __('pages.mail.expiry_button')])

@section('content')
<p style="margin:0 0 16px;line-height:1.65;">{{ __('pages.mail.expiry_intro', ['name' => $name, 'date' => $date]) }}</p>
<ul style="margin:0 0 18px;padding-left:22px;line-height:1.75;">
@foreach($titles as $title)
<li>{{ $title }}</li>
@endforeach
</ul>
<p style="margin:0 0 16px;line-height:1.65;">{{ __('pages.mail.expiry_download') }}</p>
<p style="margin:0 0 16px;line-height:1.65;">{{ \App\Services\ArabicCount::label('pages.mail.expiry_message', ['keepDays' => $keepDays]) }}</p>
@endsection
