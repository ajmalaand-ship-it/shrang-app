<style>
@font-face{font-family:Vazirmatn;src:url('/fonts/reels/Vazirmatn.ttf')}
#lab-trial [hidden]{display:none}
#lab-trial textarea{height:auto;line-height:1.8;resize:vertical}
#lab-trial .poem{font:22px/2 Vazirmatn,sans-serif}
#lab-trial button,#trials button{min-height:44px;white-space:normal}
#lab-trial .lab-toggle input{width:42px;height:24px;appearance:none;border-radius:16px;background:radial-gradient(circle at 12px 50%,white 8px,transparent 9px) #555;cursor:pointer;flex-shrink:0}
#lab-trial .lab-toggle input:checked{background:radial-gradient(circle at 30px 50%,white 8px,transparent 9px) #da5a13}
#lab-trial .lab-toggle input:disabled{opacity:.4}
#trials article,#trials form,#lab-trial>*{min-width:0}
#trials textarea{height:auto}
#trials .pair{border-inline-start:3px solid #ff8534;padding-inline-start:12px}
#trials audio{display:block}
</style>
<form class="lab-stack" id="lab-trial" action="{{ route('admin.lab-trial.make') }}" method="post">
    @csrf
    <div id="source-fields" class="lab-stack">
        <label>{{ __('music_lab.poem') }}
            <textarea class="sh-input poem" name="poem" rows="5" required maxlength="12000" dir="auto"></textarea>
        </label>
        <div class="lab-grid">
            <label>{{ __('music_lab.language') }}
                <select class="sh-input" name="language">
                    @foreach($languages as $code => $name)
                        <option value="{{ $code }}">{{ $name['english'] }}</option>
                    @endforeach
                </select>
            </label>
            <label>{{ __('trial.style') }}<select class="sh-input" name="style"></select></label>
            <label>{{ __('music_lab.voice') }}
                <select class="sh-input" name="voice">
                    @foreach($voices as $voice)
                        <option value="{{ $voice }}">{{ __('ui.voices.options.'.$voice.'.0') }}</option>
                    @endforeach
                </select>
            </label>
            <label>{{ __('music_lab.length') }}
                <select class="sh-input" name="seconds">
                    @foreach($models as $seconds => $_)
                        <option value="{{ $seconds }}" @selected($seconds === 60)>{{ match($seconds) {
                            180 => __('trial.three'), 300 => __('music_lab.five'), default => __('music_lab.seconds',['count'=>$seconds])
                        } }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        @foreach(['marks','system'] as $key)
            <div>
                <label class="lab-toggle"><input type="checkbox" role="switch" name="{{ $key }}">{{ __('trial.'.$key) }}</label>
                <small hidden id="{{ $key }}-off">{{ __('trial.unavailable') }}</small>
            </div>
        @endforeach
    </div>
    <button type="button" id="prepare" class="sh-btn sh-btn--primary">{{ __('trial.prepare') }}</button>
    <p role="alert" id="lab-error"></p>
    <div hidden id="prepared" class="lab-stack">
        <input type="hidden" name="ticket">
        <label><span id="old-review">{{ __('trial.sing') }}</span><textarea class="sh-input poem" rows="9" name="words" dir="rtl" required disabled></textarea></label>
        <label id="four-review" hidden>New singer (Lyria 4)<textarea class="sh-input poem" rows="9" name="four_words" dir="rtl" disabled></textarea></label>
        <label>{{ __('trial.instructions') }}<textarea class="sh-input" rows="6" name="music" dir="ltr" required disabled></textarea></label>
        <div>
            <p>{{ __('trial.left') }} · <span id="left"></span></p>
            <p>{{ __('trial.repeated') }} · <span id="repeated"></span></p>
        </div>
        <button type="button" class="sh-btn" id="restore">{{ __('trial.reset') }}</button>
        <label>{{ __('trial.model') }}
            <select class="sh-input" name="choice"></select>
            <small>{{ __('trial.limits') }}</small>
        </label>
        <button class="sh-btn sh-btn--primary" id="generate" disabled>{{ __('trial.make') }} · <span dir="ltr"></span></button>
    </div>
</form>
<div id="trials" class="lab-stack">
@foreach($trials as $pair)
    <div class="lab-stack {{ count($pair) > 1 ? 'pair' : '' }}">
        @foreach($pair->sortBy(fn ($song) => $song->trial()['model']) as $song)
            @php($data = $song->trial())
            <article id="song-{{ $song->id }}" class="lab-stack" data-state="{{ $song->status }}">
                <h3>{{ $languages[$song->language]['english'] }} · {{ __('music_lab.seconds',['count'=>$song->seconds]) }} · {{ $data['actual'] ?? $data['model'] }}</h3>
                <small>{{ $song->created_at->format('M j, H:i') }}
                    @foreach(['marks','system'] as $key)
                        · {{ __('trial.'.$key) }} {{ __('trial.'.($data['input'][$key] ? 'on' : 'off')) }}
                    @endforeach
                </small>
                @if($song->status === 'pending')
                    <p role="status">{{ __('music_lab.creating') }}</p>
                @elseif($song->status === 'ready')
                    <audio controls preload="none" src="{{ route('admin.music-lab.audio',$song) }}"></audio>
                    <strong dir="ltr">{{ gmdate('i:s',$song->measured_seconds) }} · USD ${{ $data['cost'] }}</strong>
                    <form class="lab-stack" method="post" action="{{ route('admin.lab-trial.save',$song) }}">
                        @csrf
                        <div class="lab-grid">
                            @foreach(['words','sound'] as $key)
                                <label>{{ __('trial.'.$key) }}
                                    <select name="{{ $key }}" required class="sh-input">
                                        <option value="">—</option>
                                        @foreach(range(1,5) as $score)
                                            <option @selected(($data['ratings'][$key] ?? null) == $score)>{{ $score }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endforeach
                        </div>
                        <label>{{ __('pop.note') }}<textarea class="sh-input" rows="2" name="note" maxlength="2000" dir="auto">{{ $data['ratings']['note'] ?? '' }}</textarea></label>
                        <button class="sh-btn sh-btn--primary">{{ __('pop.save') }}</button>
                    </form>
                @else
                    <p>{{ ($data['reason'] ?? '') === 'audio' ? __('music_lab.failure.audio') : __('trial.'.($data['reason'] ?? 'timeout')) }}</p>
                @endif
                <a class="sh-btn" href="{{ route('admin.music-lab.index',['again'=>$song->id]) }}#lab-trial">{{ __('trial.again') }}</a>
                <details><summary>{{ __('music_lab.show') }}</summary><pre dir="auto">{{ $data['sent'] }}</pre></details>
                @if($song->status !== 'pending')
                    <form method="post" action="{{ route('admin.lab-trial.delete',$song) }}" data-delete>
                        @csrf
                        @method('DELETE')
                        <button class="sh-btn">{{ __('trial.delete') }}</button>
                    </form>
                @endif
            </article>
        @endforeach
    </div>
@endforeach
</div>
<script>
(() => {
    const el = id => document.getElementById(id);
    const form = el('lab-trial'), fields = form.elements;
    const styles = @js($styles), prices = @js($prices), models = @js($models);
    const names = {'lyria-3.5':'Lyria 3.5','lyria-4':'Lyria 4',both:@js(__('trial.both'))};
    const reuse = @js($reuse);
    let current, revision = 0;
    const price = () => el('generate').querySelector('span').textContent = '$' + prices[fields.choice.value];
    function choices() {
        const previous = fields.choice.value;
        fields.choice.replaceChildren(...models[fields.seconds.value].map(key => new Option(names[key], key)));
        if (models[fields.seconds.value].includes(previous)) fields.choice.value = previous;
        price();
    }
    function language() {
        const code = fields.language.value;
        fields.namedItem('style').replaceChildren(...Object.entries(styles[code]).map(([key,text]) => new Option(text,key)));
        for (const key of ['marks','system']) {
            const enabled = ['ps','fa_af'].includes(code) || (key === 'marks' && code === 'fa_ir');
            if (!enabled) fields[key].checked = false;
            fields[key].disabled = !enabled;
            el(key+'-off').hidden = enabled;
        }
    }
    function show(data) {
        current = data;
        for (const key of ['words','music','ticket']) {
            fields[key].value = data[key];
            fields[key].disabled = false;
        }
        for (const key of ['left','repeated']) el(key).textContent = data[key].join(', ') || '—';
        fields.words.dir = ['ps','fa_af','fa_ir','ar','ur'].includes(fields.language.value) ? 'rtl' : 'ltr';
        fields.four_words.value = data.fourWords ?? data.words;
        fields.four_words.disabled = fields.four_words.value === data.words;
        showSingers();
        el('prepared').hidden = false;
        el('generate').disabled = false;
    }
    fields.language.addEventListener('change', language);
    fields.seconds.addEventListener('change', choices);
    function showSingers() {
        const split = !fields.four_words.disabled;
        el('old-review').textContent = split ? 'Old singer' : @js(__('trial.sing'));
        el('four-review').hidden = !split || fields.choice.value === 'lyria-3.5';
        fields.words.closest('label').hidden = split && fields.choice.value === 'lyria-4';
        fields.words.required = !fields.words.closest('label').hidden;
        fields.four_words.required = !el('four-review').hidden;
    }
    fields.choice.addEventListener('change', () => { price(); showSingers(); });
    el('source-fields').addEventListener('input', () => {
        revision++;
        fields.ticket.value = '';
        el('prepared').hidden = fields.words.disabled = fields.music.disabled = el('generate').disabled = true;
    });
    el('prepare').onclick = async () => {
        if (!fields.poem.reportValidity()) return;
        const start = revision;
        const body = new URLSearchParams(new FormData(form));
        body.set('poem',fields.poem.value);
        for (const key of ['marks','system']) body.set(key,fields[key].checked ? '1' : '0');
        el('prepare').disabled = el('generate').disabled = true;
        el('lab-error').textContent = '';
        try {
            const response = await fetch(@js(route('admin.lab-trial.prepare')), {method:'POST',body,headers:{Accept:'application/json'}});
            if (!response.ok) throw Error();
            const result = await response.json();
            if (start === revision) {
                show(result);
                el('prepared').scrollIntoView();
            }
        } catch {
            el('lab-error').textContent = @js(__('music_lab.voice_marks'));
        } finally { el('prepare').disabled = false; }
    };
    el('restore').onclick = () => show(current);
    form.onsubmit = async event => {
        event.preventDefault();
        if (!fields.ticket.value || el('generate').disabled) return;
        el('generate').disabled = true;
        // Send the textarea strings directly, including LF and outer whitespace.
        const body = new URLSearchParams();
        for (const key of ['_token','ticket','words','music','choice']) body.set(key,fields[key].value);
        if (!el('four-review').hidden) {
            body.set('four_words',fields.four_words.value);
            if (fields.choice.value === 'lyria-4') body.set('words',fields.four_words.value);
        }
        try {
            const response = await fetch(form.action, {method:'POST',body,headers:{Accept:'application/json'}});
            if (!response.ok || !response.redirected) throw Error();
            location.replace(@js(route('admin.music-lab.index'))+'?recent='+Date.now()+'#trials');
        } catch {
            el('lab-error').textContent = @js(__('music_lab.delay'));
            el('generate').disabled = false;
        }
    };
    el('trials').addEventListener('submit', event => {
        if (event.target.matches('[data-delete]') && !confirm(@js(__('trial.delete'))+'?')) event.preventDefault();
    });
    if (reuse) {
        fields.language.value = reuse.input.language;
        fields.poem.value = reuse.input.poem;
        fields.seconds.value = reuse.input.seconds;
        fields.voice.value = reuse.input.voice;
    }
    language();
    choices();
    if (reuse) {
        fields.namedItem('style').value = reuse.input.style;
        for (const key of ['marks','system']) fields[key].checked = reuse.input[key];
        fields.choice.value = reuse.choice;
        price();
        show(reuse);
    }
    async function refresh() {
        const pending = document.querySelectorAll('#trials [data-state=pending]');
        if (!pending.length) return;
        try {
            const response = await fetch(@js(route('admin.music-lab.index')), {cache:'no-store'});
            if (!response.ok || response.redirected) return;
            const doc = new DOMParser().parseFromString(await response.text(),'text/html');
            pending.forEach(item => {
                const updated = doc.getElementById(item.id);
                if (updated && updated.dataset.state !== 'pending') item.replaceWith(updated);
            });
        } finally { setTimeout(refresh, 8000); }
    }
    setTimeout(refresh, 8000);
})();
</script>
