@extends('emails.layouts.transactional')

@section('content')
<p data-purchase="1" style="font-size:18px;line-height:1.6">{{ $fields[1] }}</p>
@if($first)
<p data-purchase="2">{{ $fields[2] }}</p>
@endif
<h2 data-purchase="3" style="font-size:19px">{{ $fields[3] }}</h2>
<ul style="line-height:1.8;padding-inline-start:22px">
@foreach($links as $url => $label)
<li><a style="color:#a64016" href="{{ $url }}">{{ $label }}</a></li>
@endforeach
</ul>
@endsection

@section('after_action')
<h2 data-purchase="5" style="font-size:19px">{{ $fields[5] }}</h2>
<p style="line-height:1.6"><span data-purchase="6">{{ $fields[6] }}</span>
<a dir="ltr" href="mailto:support@shrang.com">support@shrang.com</a></p>
<p><a href="{{ $support }}">{{ __('ui.nav.support') }}</a></p>
@if($receipt)
<p><a href="{{ $receipt }}">{{ $fields[7] }}</a></p>
@endif
@endsection
