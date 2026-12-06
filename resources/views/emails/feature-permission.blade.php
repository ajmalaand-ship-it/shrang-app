@extends('emails.layouts.transactional')

@section('content')
    <h1>{{ __('copy.feature_subject') }}</h1>
    @include('emails.feature-permission-copy')
@endsection
