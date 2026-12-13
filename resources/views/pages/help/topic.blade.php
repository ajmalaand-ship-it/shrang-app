@extends('pages.help.layout')
@php $regionalHeading = \Illuminate\Support\Facades\Lang::get('seo.headings', fallback: false)[$topic->slug] ?? null; @endphp
@php $topicDescription = \Illuminate\Support\Facades\Lang::get('seo.topic_descriptions', fallback: false)[$topic->slug] ?? null; @endphp
@section('title', __('seo.title_formats.title_shrang_2', ['title' => $topic->title]))
@section('help_content')
<nav class="help-breadcrumb" aria-label="{{ __('ui.help.breadcrumb') }}">
    <a href="{{ \App\Services\InterfaceLinks::route('help.index') }}">{{ __('ui.help.title') }}</a>
</nav>
<h1 class="sh-heading">{{ $regionalHeading ?? $topic->title }}</h1>
<p class="sh-text-muted">{{ $topic->short_text }}</p>
<section>
    @include('pages.help.list', ['items' => $articles])
</section>
@include('pages.help.contact')
@endsection
