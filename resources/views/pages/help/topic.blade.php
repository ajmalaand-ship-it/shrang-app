@extends('pages.help.layout')
@section('title', $topic->title.' | Shrang')
@section('help_content')
<nav class="help-breadcrumb" aria-label="{{ __('help.breadcrumb') }}">
    <a href="{{ route('help.index') }}">{{ __('help.title') }}</a>
</nav>
<h1 class="sh-heading">{{ $topic->title }}</h1>
<p class="sh-text-muted">{{ $topic->short_text }}</p>
<section>
    @include('pages.help.list', ['items' => $articles])
</section>
@include('pages.help.contact')
@endsection
