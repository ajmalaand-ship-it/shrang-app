@php
    use App\Support\ListeningTrial;
    $t = __('listening', [], 'ps');
    $answer = $answers[$step] ?? [];
    $digits = fn ($number) => strtr($number, ['۰','۱','۲','۳','۴','۵']);
@endphp
<!doctype html>
<html lang="ps" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>{{ $t['title'] }}</title>
<link rel="stylesheet" href="{{ asset('css/shrang.css') }}">
<style>
body{background:#171410;color:#fff;margin:0}
main{margin:auto;padding:16px;max-width:620px;font:18px/1.95 "Noto Naskh Arabic",Tahoma,sans-serif}
h1,h2,p{margin:.45rem 0;line-height:1.85}h1,small{color:#ffc18a;font-size:18px}h2{font-size:23px}
article{background:#241f1a;border:1px solid #615041;border-radius:16px;margin:12px 0;padding:12px}
nav,.actions{display:flex;gap:8px;align-items:center}
button,a,textarea,summary{box-sizing:border-box;color:inherit;font:inherit;border-radius:12px}
button,a,summary{padding:7px;flex:1;text-align:center;background:#302a24;border:1px solid #95816f;cursor:pointer;min-height:50px}
.actions button:last-child{flex:1.4}
#next,button[aria-pressed=true]{background:#ff973c;color:#211506;font-weight:bold}
.actions button[data-audio]{background:#522f1d;border-color:#ff973c;color:#ffce98;font-weight:bold}.actions button[data-audio][aria-pressed=true]{background:#ffe3cb;color:#231509}
button[data-word]{background:transparent;border:none;min-height:36px;padding:1px 2px;line-height:2}
button[data-word][aria-pressed=true]{color:#ff8585;background:#542327;text-decoration:underline}
main>button,textarea{width:100%;margin-bottom:8px}
textarea{background:#28231e;border:1px solid #998472;padding:10px}
nav{position:sticky;bottom:0;background:#171410;padding:8px 0 max(8px,env(safe-area-inset-bottom))}
output{display:block;min-height:32px;color:#ffcc95}
details p{white-space:pre-wrap;overflow-wrap:anywhere}
</style>
</head>
<body>
<main>
<h1>{{ $t['title'] }}</h1>
@if($step === 5)
    <h2>{{ $t['done'] }}</h2>
    <details>
        <summary>{{ $t['details'] }}</summary>
        @foreach(ListeningTrial::ORDER as $q => $methods)
            @foreach($methods as $i => $method)
                <article><bdi dir="ltr">{{ $q }}.{{ $i+1 }} · {{ $method }} · {{ $q === 2 ? 'Sulafat' : 'Orus' }}</bdi>
                    <p>{{ $tracks[$q][$i]?->source }}</p>
                </article>
            @endforeach
        @endforeach
    </details>
    <nav><a href="?q=4">{{ $t['back'] }}</a><a href="{{ route('admin.music-lab.index') }}">{{ $t['finish'] }}</a></nav>
@else
    <small>{{ $digits($step) }} / ۴</small>
    <h2>{{ $t[$step <= 2 ? 'natural' : ($step === 3 ? 'news' : 'long')] }}</h2>
    @if($step <= 2)
        <p>{{ $t['help'] }}</p><p>{{ $t['mark'] }}</p>
    @elseif($step === 3)
        <p>{{ $t['notice'] }}</p>
    @endif
    <audio preload="none"></audio>
    @foreach($tracks[$step] as $i => $track)
        <article>
            <div class="actions">
                <strong>{{ $digits($i+1) }}</strong>
                @if($track)
                    <button data-audio="{{ route('admin.music-lab.audio', $track) }}">{{ $t['play'] }}</button>
                @else
                    <span>{{ $t['error'] }}</span>
                @endif
                @if($step <= 2)<button data-choice="{{ $i+1 }}">{{ $t['pick'] }}</button>@endif
            </div>
            @if($step <= 2)
                <p>@foreach(explode(' ', ListeningTrial::TEXT) as $j => $word)<button data-word="{{ $i }}-{{ $j }}">{{ $word }}</button> @endforeach</p>
            @elseif($step === 3)
                <p>{{ ListeningTrial::NEWS[$i] }}</p>
            @endif
        </article>
    @endforeach
    @if($step <= 2)
        <button data-choice="5">{{ $t['none'] }}</button>
    @else
        @foreach($t[$step === 3 ? 'choices' : 'yesno'] as $i => $choice)
            <button data-choice="{{ $i+1 }}">{{ $choice }}</button>
        @endforeach
    @endif
    @if($step === 4)
        <label>{{ $t['note'] }}<textarea maxlength="500">{{ $answer['note'] ?? '' }}</textarea></label>
    @endif
    <output aria-live="polite"></output>
    <button hidden id="retry">{{ $t['retry'] }}</button>
    <nav>
        <a href="{{ $step === 1 ? route('admin.music-lab.index') : '?q='.($step-1) }}">{{ $t['back'] }}</a>
        <button id="next">{{ $t[$step === 4 ? 'finish' : 'next'] }}</button>
    </nav>
    <script>
    const step = @js($step), answer = @js($answer ?: (object) []), t = @js($t);
    const audio = document.querySelector('audio'), statusLine = document.querySelector('output');
    const retry = document.querySelector('#retry'), wrong = new Set(answer.wrong || []);
    let active, dirty = false, saving, go;
    function stop() {
        audio.pause();
        if(active){ active.textContent = t.play; active.setAttribute('aria-pressed','false'); }
        active = null;
    }
    audio.onended = stop;
    document.querySelectorAll('[data-audio]').forEach(btn => btn.onclick = () => {
        const pause = active === btn;
        stop();
        if(pause) return;
        active = btn;
        if(audio.src !== btn.dataset.audio) audio.src = btn.dataset.audio;
        btn.setAttribute('aria-pressed','true');
        btn.textContent = t.stop;
        audio.play().catch(() => {if(active === btn){ stop(); statusLine.textContent = t.error; }});
    });
    function paint(){
        document.querySelectorAll('[data-word]').forEach(b => b.setAttribute('aria-pressed',String(wrong.has(b.dataset.word))));
        document.querySelectorAll('[data-choice]').forEach(b => b.setAttribute('aria-pressed',String(answer.choice === Number(b.dataset.choice))));
    }
    function save(){
        dirty = true;
        paint();
        if(saving) return;
        retry.hidden = true;
        statusLine.textContent = '';
        saving = true;
        flush();
    }
    async function flush(){
        try {
            while(dirty){
                dirty = false;
                const response = await fetch(@js(route('admin.listen.save')),{
                    method:'POST',keepalive:true,headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':@js(csrf_token())},
                    body:JSON.stringify({...answer,question:step,wrong:[...wrong]})
                });
                if(response.status !== 204) throw Error();
            }
            statusLine.textContent = t.saved;
            saving = false;
            if(go) location.href = go;
        } catch {
            saving = false;
            dirty = true;
            retry.hidden = false;
            retry.scrollIntoView({block:'center'});
        }
    }
    retry.onclick = save;
    document.querySelectorAll('[data-word]').forEach(b => b.onclick = () => {
        const key = b.dataset.word;
        if(wrong.has(key)) wrong.delete(key); else wrong.add(key);
        save();
    });
    document.querySelectorAll('[data-choice]').forEach(b => b.onclick = () => { answer.choice = Number(b.dataset.choice); save(); });
    const note = document.querySelector('textarea');
    if(note) note.oninput = () => { answer.note = note.value; save(); };
    function move(url){
        if(!saving && !dirty) location.href = url;
        else {go = url; if(!saving) save();}
    }
    document.querySelector('nav a').onclick = event => {event.preventDefault();move(event.currentTarget.href);};
    document.querySelector('#next').onclick = () => {
        if(!answer.choice){statusLine.textContent = t.choose;return;}
        move('?q='+(step+1));
    };
    paint();
    </script>
@endif
</main>
</body>
</html>
