@extends('layouts.admin')
@section('title', __('artwork.samples'))
@section('content')
    <main style="max-width:1200px;margin-inline:auto;min-width:0">
        <h1>{{ __('artwork.samples') }}</h1>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,250px),1fr));gap:1rem;align-items:start">
        @php $languages = ['ps','ps','fa_af','es']; @endphp
        @foreach($examples as $index=>$instruction)
            <article class="sh-card" style="min-width:0;padding:0.75rem">
                <h2 style="font-size:1rem">{{ __('artwork.poems.'.$index) }} · {{ __('ui.progress.languages.'.$languages[$index]) }}</h2>
                <div style="overflow:hidden;aspect-ratio:1;border-radius:12px">
                <img width="1024" height="1024" loading="lazy" style="display:block;width:100%;height:auto;"
                     src="{{ route('admin.artwork.image',$index) }}" alt="{{ __('artwork.poems.'.$index) }}">
                </div>
                <details>
                    <summary style="padding-block:1rem;cursor:pointer">{{ __('artwork.instruction') }}</summary>
                    <p lang="en" dir="ltr" style="overflow-wrap:anywhere;text-align:start;line-height:1.65">{{ $instruction }}</p>
                </details>
            </article>
        @endforeach
        </div>
    </main>
@endsection
