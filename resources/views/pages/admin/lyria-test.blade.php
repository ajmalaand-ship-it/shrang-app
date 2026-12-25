@extends('layouts.admin')
@section('title', __('lyria-test.title'))
@section('content')
<form class="lyria-test" method="post" action="{{ route('admin.lyria-test.save') }}">
    @csrf
    <h1>{{ __('lyria-test.title') }}</h1>
    @if ($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
    @foreach (range(1, 8) as $i)
        <section>
            <h2 id="track-{{ $i }}">{{ $i }}. {{ __("lyria-test.$i") }} @isset($models[$i]) · {{ $models[$i] }} @endisset</h2>
            <p>{{ __('lyria-test.listen'.min($i, 7)) }}</p>
            <audio aria-labelledby="track-{{ $i }}" controls preload="none" src="{{ route('admin.lyria-test.audio', $i) }}"></audio>
            @if ($i === 2)
                <button type="button" class="sh-btn sh-btn--primary">{{ __('lyria-test.changed') }}</button>
                <audio aria-labelledby="track-1" controls preload="none" src="{{ route('admin.lyria-test.audio', 1) }}"></audio>
                <button type="button" class="sh-btn">{{ __('lyria-test.original') }}</button>
            @endif
            <fieldset>
                <legend>{{ __('lyria-test.rating') }}</legend>
                @foreach (range(1, 5) as $rating)
                    <label>
                        <input type="radio" name="scores[{{ $i }}][rating]" value="{{ $rating }}" required
                            @checked(old("scores.$i.rating", $scores[$i]['rating'] ?? null) == $rating)>
                        {{ $rating }}
                    </label>
                @endforeach
            </fieldset>
            <label>{{ __('pop.note') }}
                <textarea rows="2" maxlength="1000" name="scores[{{ $i }}][note]">{{ old("scores.$i.note", $scores[$i]['note'] ?? '') }}</textarea>
            </label>
        </section>
    @endforeach
    <button class="sh-btn sh-btn--primary" type="submit">{{ __('pop.save') }}</button>
</form>
<style>
.lyria-test button{min-height:44px;margin-block:.75rem;white-space:normal}
.lyria-test{max-width:36rem;margin:auto}
.lyria-test section{border-bottom:1px solid #888;padding-block:1rem;margin-bottom:1rem}
.lyria-test audio,.lyria-test textarea{display:block;width:100%;box-sizing:border-box}
.lyria-test fieldset{min-width:0;margin:.8rem 0;padding:0;border:none;display:flex}
.lyria-test fieldset label{flex:1;display:flex;justify-content:center;gap:4px;align-items:center;min-height:44px;cursor:pointer}
.lyria-test input{accent-color:#ff8534}
</style>
<script>
(() => {
    const players = document.querySelectorAll('.lyria-test audio');
    players.forEach(player => player.addEventListener('play', () => {
        players.forEach(other => { if (other !== player) other.pause(); });
    }));
    document.querySelectorAll('.lyria-test button[type=button]').forEach(button => {
        const player = button.previousElementSibling;
        const stop = () => { if (player.currentTime >= 108.5) player.pause(); };
        player.addEventListener('pause', () => player.removeEventListener('timeupdate', stop));
        button.addEventListener('click', () => {
            player.currentTime = 91;
            player.addEventListener('timeupdate', stop);
            player.play();
        });
    });
})();
</script>
@endsection
