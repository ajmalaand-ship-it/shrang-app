@extends('layouts.admin')
@section('title', __('artwork.samples'))
@section('content')
    <main style="max-width:790px;margin-inline:auto;min-width:0">
        <h1>{{ __('artwork.samples') }}</h1>
        @foreach($examples as $index=>$instruction)
            <article class="sh-card" style="margin-block:1.25rem">
                <h2>{{ __('artwork.themes.'.$index) }}</h2>
                <div style="overflow:hidden;aspect-ratio:1;border-radius:12px">
                <img width="1024" height="1024" loading="lazy" style="display:block;width:100%;height:auto;@if($index === 1) transform:scale(1.53);transform-origin:50% 0; @endif"
                     src="{{ route('admin.artwork.image',$index) }}" alt="{{ __('artwork.themes.'.$index) }}">
                </div>
                <details>
                    <summary style="padding-block:1rem;cursor:pointer">{{ __('artwork.instruction') }}</summary>
                    <p lang="en" dir="ltr" style="overflow-wrap:anywhere;text-align:start;line-height:1.65">{{ $instruction }}</p>
                </details>
            </article>
        @endforeach
    </main>
@endsection
