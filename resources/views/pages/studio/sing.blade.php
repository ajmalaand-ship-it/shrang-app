@extends('layouts.app')
@section('title', __('sing.title'))
@section('head_extra')
<meta name="robots" content="noindex">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;600;700&display=swap">
<style>
#sing{max-width:30rem;margin:auto;padding:16px 16px 100px;font:18px/1.55 Vazirmatn,sans-serif}
#sing h1{font-size:1.45rem;margin-block:1rem}
#sing img{width:64px;border-radius:14px;float:inline-end}
#sing :is(button,audio,input[type=range]){width:100%;min-height:48px;margin:8px 0;white-space:normal}
#sing [hidden]{display:none}
#sing label{display:block;margin-block:14px}
#sing input{accent-color:var(--sh-orange)}
#words{position:relative;height:40dvh;overflow:auto;text-align:center;scrollbar-width:none}
#words::-webkit-scrollbar{display:none}
#words p{margin:.65em 0;overflow-wrap:anywhere;color:#999}
#words .active{color:white;font-weight:700}
#sing output{display:block;text-align:center;font-size:2rem}
</style>
@endsection
@section('content')
<div id="sing">
<a href="{{ route('studio.show',$clip) }}">{{ __('workspace.back') }}</a>
@if($cover)<img alt="" src="{{ $cover->delivery_url }}">@endif
<h1>{{ __('sing.title') }}</h1>
@if($backing)
<div id="recorder" data-listen="{{ __('sing.listen') }}" data-url="{{ $backing->delivery_url }}" data-track="{{ $backing->id }}" data-error="{{ __('sing.error') }}" data-denied="{{ __('sing.denied') }}">
<section id="prepare">
<p>{{ __('sing.phones') }}</p><p>{{ __('sing.permission') }}</p>
@unless($ready)
<p id="timing" role="status" data-failed="{{ __('sing.unavailable') }}">{{ __('sing.wait') }}</p>
@endunless
<button class="shrang-btn sh-btn sh-btn--primary" id="record" @disabled(!$ready)>{{ $mixes->isEmpty() ? __('sing.record') : __('sing.again') }}</button>
@foreach($mixes as $mix)
<p>{{ __('sing.private') }} · {{ $mix->created_at->format('Y-m-d H:i') }}</p>
<audio controls preload="none" src="{{ route('studio.sing',[$clip,'mix'=>$mix->id]) }}"></audio>
@endforeach
</section>
<section hidden id="perform">
<output aria-live="polite"></output>
<div id="words" dir="{{ \App\Services\Reels\LyricTiming::direction($clip->language) }}">
@foreach($lines as $line)
@php($ranges = $times->get($line['id'], collect())->map(fn($cue) => [$cue['start'],$cue['end']])->all())
<p data-start="{{ $ranges[0][0] ?? '' }}" data-end="{{ $ranges[0][1] ?? '' }}" data-ranges="{{ json_encode($ranges) }}">{{ $line['text'] }}</p>
@endforeach
</div>
<button class="shrang-btn sh-btn sh-btn--primary" id="stop">{{ __('sing.stop') }}</button>
</section>
<section hidden id="listen">
<button class="shrang-btn sh-btn sh-btn--primary" id="play">{{ __('sing.listen') }}</button>
<label>{{ __('sing.volume') }}<input id="gain" type="range" min="0" max="200" value="100"></label>
<label><input type="checkbox" id="echo"> {{ __('sing.echo') }}</label>
<label>{{ __('sing.delay') }}<input dir="ltr" type="range" id="shift" min="-600" max="600" step="5" value="0"></label>
<button class="shrang-btn sh-btn sh-btn--primary" id="save">{{ __('sing.save') }}</button>
</section>
<button class="shrang-btn sh-btn sh-btn--ghost" hidden id="again">{{ __('sing.again') }}</button>
<p role="alert"></p>
</div>
<script src="{{ asset('js/sing.js') }}?v={{ filemtime(public_path('js/sing.js')) }}" defer></script>
@else
@foreach($mixes as $mix)
<p>{{ __('sing.private') }}</p><audio controls preload="none" src="{{ route('studio.sing',[$clip,'mix'=>$mix->id]) }}"></audio>
@endforeach
@if($canMake)
<p>{{ __('sing.return') }}</p>
<form method="post" action="{{ route('studio.audio.regenerate',$clip) }}">
@csrf
<input type="hidden" name="submission_token" value="{{ Str::uuid() }}">
<input type="hidden" name="song_change" value="instrumental">
<input type="hidden" name="audio" value="{{ $audio->id }}">
<input type="hidden" name="quoted_cost" value="{{ $tools['price'] }}">
<button class="shrang-btn sh-btn sh-btn--primary">{{ __('changes.instrumental') }} · {{ \App\Services\ArabicCount::label('ui.pricing_live.credits',['credits'=>$tools['price']]) }}</button>
</form>
@endif
@endif
</div>
@endsection
