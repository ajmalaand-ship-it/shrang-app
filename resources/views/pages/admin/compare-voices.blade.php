@extends('layouts.admin')
@section('title', __('comparison.title'))
@push('head')
<style>
#compare {max-width:62rem;margin:auto;container-type:inline-size}
#compare p {font-size:1.18rem;line-height:2;max-width:46rem}
#compare label {display:flex;align-items:center;gap:.6rem;min-height:44px}
#compare article {display:grid;grid-template-columns:1fr auto 1.35fr 1fr;align-items:center;gap:.45rem;padding:.65rem 0;border-bottom:1px solid #8887}
#compare [hidden] {display:none}
#compare .ratings {display:flex;gap:.3rem}
#compare button {color:inherit;background:transparent;border:1px solid #888;border-radius:.55rem;min-height:44px;flex:1;cursor:pointer;padding:.4rem}
#compare button[aria-pressed=true] {background:#ff962e;color:#17110b;border-color:#ff962e}
#compare input.sh-input {width:100%;min-width:0;box-sizing:border-box}
#compare input::placeholder {color:#cfc6bf;opacity:1}
#compare [data-play] {min-width:4.5rem}
#compare output {font-size:.85rem}
#compare audio {display:none}
@container (width < 46rem) {
 #compare article {grid-template-columns:1fr auto}
 #compare .ratings,#compare .memo {grid-column:1/-1}
}
#compare mark {color:#ffca80;background:#47311c;border-radius:.2rem}
#compare mark[dir="ltr"] {display:inline-block;white-space:nowrap;font-family:Arial,sans-serif}
#compare .reading {line-height:2.35;font-size:1.35rem}
#compare .players {display:flex;gap:.35rem;flex-wrap:wrap}
#compare [data-play][aria-pressed=true] {color:#211204}
#pronunciation {scroll-margin-top:5rem}
@container (width < 24rem) {
 #compare .test-row {grid-template-columns:1fr}
}
</style>
@endpush
@section('content')
<div id="compare" data-url="{{ route('admin.music-lab.compare.save') }}" data-saved="{{ __('narration.saved') }}">
    <a href="{{ route('admin.music-lab.index') }}">{{ __('admin_nav.music_lab') }}</a>
    <h1>{{ __('comparison.title') }}</h1>
    @if($passages)
        <a class="sh-btn" href="#pronunciation">{{ __('comparison.test') }}</a>
    @endif
    <p dir="rtl" lang="ps">{{ $text }}</p>
    <label><input type="checkbox" id="shortlist"> {{ __('comparison.filter') }}</label>
    <audio preload="none"></audio>
    @php($number = 0)
    @foreach($groups as $gender => $voices)
        @php($test = isset($passages[$gender]))
        @if($test && $gender === array_key_first($passages))
            <h2 id="pronunciation">{{ __('comparison.test') }}</h2>
        @endif
        <section>
            @if($test)
                <h3><bdi>{{ $gender }}</bdi> · {{ __('comparison.'.$gender) }}</h3>
                @if(in_array($gender, ['D', 'E'], true))
                    <div>{{ __('comparison.style') }} · <bdi lang="en" dir="ltr">{{ \App\Http\Controllers\Admin\PronunciationComparison::SHORT_STYLE }}</bdi></div>
                @endif
                <p class="reading" lang="ps" dir="rtl">{!! $passages[$gender] !!}</p>
            @else
                <h2>{{ __('narration.'.$gender) }}</h2>
            @endif
            @foreach($voices as $voice)
                @php(['song' => $song, 'review' => $review] = $rows[$voice])
                @php($name = $test ? substr($voice, 2) : $voice)
                <article @class(['test-row' => $test]) data-voice="{{ $voice }}" aria-label="{{ $voice }}">
                    <div><strong><bdi>{{ $test ? $name : ++$number.'. '.$name }}</bdi></strong>
                        @unless($test)<br>{{ __('narration.'.$gender) }}@endunless
                    </div>
                    <div class="players">
                        @foreach(($test ? ['before' => $rows[$name]['song'], 'play' => $song] : ['play' => $song]) as $kind => $recording)
                            @php($label = $kind === 'before' ? __('comparison.before') : __('ui.common.play'))
                            @if($recording?->status === 'ready')
                                <button type="button" data-play="{{ route('admin.music-lab.audio', $recording) }}"
                                    data-stop="{{ __('ui.common.pause') }}" data-start="{{ $label }}"
                                    title="{{ $voice }}">{{ $label }}</button>
                            @else
                                <small>{{ __('comparison.unavailable') }}</small>
                            @endif
                        @endforeach
                    </div>
                    <div class="ratings">
                        @foreach($ratings as $rating)
                            <button type="button" data-rating="{{ $rating }}" aria-pressed="{{ ($review['rating'] ?? '') === $rating ? 'true' : 'false' }}">{{ __('comparison.'.$rating) }}</button>
                        @endforeach
                    </div>
                    <div class="memo">
                        <input class="sh-input" dir="auto" maxlength="300" aria-label="{{ __('comparison.note') }} · {{ $voice }}" placeholder="{{ __('comparison.note') }}" value="{{ $review['note'] ?? '' }}">
                        <output></output>
                        <button type="button" hidden data-retry>{{ __('comparison.retry') }}</button>
                    </div>
                </article>
            @endforeach
        </section>
    @endforeach
</div>
<script src="{{ asset('js/compare-voices.js') }}?v=2" defer></script>
@endsection
