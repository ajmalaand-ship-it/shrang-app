@extends('layouts.public')
@section('title', isset($label) ? $label.' · '.__('styles.title') : __('styles.title'))
@section('head_extra')
@if(isset($faq))
<script type="application/ld+json">{!! \Illuminate\Support\Js::encode($faq) !!}</script>
@endif
@endsection
@section('content')
<article class="sh-page-wrap" style="max-width:48rem;margin:2rem auto;padding:1rem;line-height:1.85">
    <h1 class="sh-heading">{{ $label ?? __('styles.title') }}</h1>
    @isset($catalog)
        <p>{{ __('styles.intro') }}</p>
        <ul style="display:grid;grid-template-columns:repeat(auto-fit,minmax(14rem,1fr));padding:0;list-style:none;gap:1rem">
            @foreach($catalog as $slug => $item)
                <li><a class="sh-card" style="display:block;padding:1rem;text-decoration:underline"
                       href="{{ \App\Services\InterfaceLinks::route('styles.show', $slug) }}">{{ $item['label'] }}</a></li>
            @endforeach
        </ul>
    @else
        @foreach($paragraphs as $paragraph)
            <p data-style-paragraph style="margin-block:1.2rem">{{ $paragraph }}</p>
        @endforeach
        <a class="sh-btn sh-btn--primary" style="white-space:normal;height:auto;padding:1rem"
           href="{{ \App\Services\InterfaceLinks::route('create', $create) }}">{{ __('styles.action') }}</a>
        @include('components.song-links', ['songs' => $examples, 'heading' => __('styles.examples')])
        @foreach($faq['mainEntity'] as $question)
            <h2 class="sh-heading--sm" style="margin-top:1.5rem">{{ $question['name'] }}</h2>
            <p>{{ $question['acceptedAnswer']['text'] }}</p>
        @endforeach
    @endisset
    <nav style="margin-block:2rem;display:flex;gap:1.25rem;flex-wrap:wrap;text-decoration:underline">
        @foreach(['styles.index' => 'styles.title', 'pricing' => 'ui.footer.pricing', 'help.index' => 'ui.help.title'] as $route => $text)
            <a href="{{ \App\Services\InterfaceLinks::route($route) }}">{{ __($text) }}</a>
        @endforeach
    </nav>
</article>
@endsection
