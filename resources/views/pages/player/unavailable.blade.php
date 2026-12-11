@extends('layouts.public')
@section('title', __('seo.title_formats.title_shrang', ['title' => __('ui.song_studio.old_link')]))
@section('head_extra')
<meta name="robots" content="noindex">
@endsection
@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow">
    <h1 class="sh-heading">{{ __('ui.song_studio.old_link') }}</h1>
    <a class="sh-btn sh-btn--primary" href="{{ \App\Services\InterfaceLinks::route('create') }}">{{ __('ui.song_studio.create_own') }}</a>
</div>
@endsection
