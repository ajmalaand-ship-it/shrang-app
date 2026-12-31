@extends('layouts.app')
@section('title', __('preview.listen'))
@section('head_extra')
<link rel="stylesheet" href="{{ asset('css/studio.css') }}?v={{ filemtime(public_path('css/studio.css')) }}">
<script src="{{ asset('js/song-studio.js') }}?v={{ filemtime(public_path('js/song-studio.js')) }}" defer></script>
@endsection
@section('content')
<main class="version-choice studio-wrap song-studio" data-song-page data-private>
    <h1>{{ __('preview.listen') }}</h1>
    @foreach($review['rows'] as $row)
        <section>
            <h2>{{ $loop->iteration }} · {{ __($row['title']) }} @if(isset($row['mode'])) · {{ __($row['mode']) }} @endif</h2>
            @if(isset($row['note']))<p>{{ __($row['note']) }}</p>@endif
            <div class="versions">
            @foreach($row['players'] ?? ['old','new'] as $key)
                @php
                    $slot=$row[$key];
                    $recording=(object)['id'=>$loop->parent->iteration.'-'.$key,
                        'duration_seconds'=>$review['tracks'][$slot]['duration'],
                        'delivery_url'=>route('owner.listen',[$package,$slot])];
                @endphp
                <section class="sh-card sh-card__body">
                    <h3>{{ __($row['labels'][$key] ?? 'song_edit.'.$key) }}</h3>
                    @include('pages.studio.partials.version-player')
                </section>
            @endforeach
            </div>
            @if(isset($row['request']))<p dir="ltr" lang="en">{{ $row['request'] }}</p>@endif
        </section>
    @endforeach
    @foreach($review['examples'] as $language=>$example)
        <h2>{{ __('changes.lines') }} · {{ __('ui.progress.languages.'.$language) }}</h2>
        <p style="white-space:pre-wrap;overflow-wrap:anywhere" dir="auto">{{ $example }}</p>
    @endforeach
</main>
@endsection
