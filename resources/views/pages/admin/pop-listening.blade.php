@extends('layouts.admin')
@section('title', __('pop.title'))
@section('content')
<form class="pop-listening" method="post" action="{{ route('admin.pop.save') }}">
    @csrf
    <h1>{{ __('pop.title') }}</h1>
    @if ($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
    @foreach ([1,2,3] as $i)
        <section>
            <h2>{{ __('pop.song', ['n'=>$i]) }} @isset($models[$i]) · {{ $models[$i] }} @endisset</h2>
            <audio controls preload="none" src="{{ route('admin.pop.audio', $i) }}"></audio>
            @foreach (['sound','words'] as $key)
                <fieldset>
                    <legend>{{ __('pop.'.$key) }}</legend>
                    @foreach (range(1,5) as $score)
                        <label><input required type="radio" name="scores[{{ $i }}][{{ $key }}]" value="{{ $score }}"
                            @checked(old("scores.$i.$key", $scores[$i][$key] ?? null) == $score)> {{ $score }}</label>
                    @endforeach
                </fieldset>
            @endforeach
            <label>{{ __('pop.note') }}
                <textarea dir="auto" rows="2" maxlength="1000" name="scores[{{ $i }}][note]">{{ old("scores.$i.note", $scores[$i]['note'] ?? '') }}</textarea>
            </label>
        </section>
    @endforeach
    <button class="sh-btn sh-btn--primary">{{ __('pop.save') }}</button>
</form>
<style>
.pop-listening{max-width:36rem;margin:auto}
.pop-listening section{border-bottom:1px solid #888;padding-block:1rem;margin-bottom:1rem}
.pop-listening audio,.pop-listening textarea{display:block;width:100%;box-sizing:border-box}
.pop-listening fieldset{min-width:0;margin:.8rem 0;padding:0;border:none;display:flex}
.pop-listening fieldset label{flex:1;display:flex;justify-content:center;gap:4px;align-items:center;min-height:44px;cursor:pointer}
.pop-listening input{accent-color:#ff8534}
</style>
<script>
const popPlayers = document.querySelectorAll('.pop-listening audio');
popPlayers.forEach(player => player.addEventListener('play', () => {
    popPlayers.forEach(other => { if (other !== player) other.pause(); });
}));
</script>
@endsection
