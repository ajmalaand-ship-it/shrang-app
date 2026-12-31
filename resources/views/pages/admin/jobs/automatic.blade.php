@extends('layouts.admin')
@section('title', __('ui.music_style_labels.ps_automatic'))
@section('content')
<h2>Pashto poems</h2>
<p>24 saved poems and 6 examples. The reading uses the four initial styles. The examples come first.</p>
<details class="sh-card sh-card__body">
    <summary>Compare the exact requests</summary>
    <p>Offline examples with fixed voice, instrument order and pronunciation inputs. No music was requested.</p>
    @foreach($review['examples'] as $key=>$texts)
        <h3>{{ \App\Services\Pashto\Automatic::label($key) }}</h3>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(18rem,100%),1fr));gap:1rem">
            @foreach($texts as $text)
                <section style="min-width:0">
                    @if(count($texts)===2)<strong>{{ $loop->first?'Automatic':'Manual' }}</strong>@endif
                    <div dir="auto" style="font-family:var(--sh-font-rtl);white-space:pre-wrap;overflow-wrap:anywhere">{{ $text }}</div>
                </section>
            @endforeach
        </div>
    @endforeach
</details>
@foreach($review['rows'] as $choice)
    <article class="sh-card sh-card__body">
        <h3 dir="auto" style="font-family:var(--sh-font-rtl)">{{ $loop->iteration }}. {{ $choice['line'] }}</h3>
        @include('pages.studio.partials.automatic',['details'=>true])
    </article>
@endforeach
@endsection
