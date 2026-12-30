@if($editor)
    @php($state = $editor['state'])
    <section id="fix-line" class="sh-song-text sh-card" data-change-panel @unless(isset($state['status']) || $errors->has('words')) hidden @endunless>
        <button type="button" class="song-back" data-panel-back>@include('pages.studio.partials.icon', ['icon'=>'back']) {{ __('workspace.back') }}</button>
        <h2>{{ __('song_edit.fix') }}</h2>
        @if($priorReel)
            <p>{{ __('song_edit.reel') }}</p>
        @endif
        @if(($state['status'] ?? '') === 'working')
            <p role="status">{{ __('song_edit.wait') }}</p>
            <script>setTimeout(() => location.reload(), 8000)</script>
        @elseif($editor['new'])
            @foreach(['old'=>$audioAsset,'new'=>$editor['new']] as $key=>$version)
                <div style="display:grid;gap:.5rem;margin-block:1rem">
                    <strong>{{ __('song_edit.'.$key) }}</strong>
                    <audio preload="none" src="{{ $version->delivery_url }}"></audio>
                    <button type="button" class="sh-btn" data-from="{{ $state['start'] }}" data-to="{{ $state['end'] }}">▶ {{ __('song_edit.part') }}</button>
                    <button type="button" class="sh-btn" data-from="0">▶ {{ __('song_edit.whole_song') }}</button>
                </div>
            @endforeach
            <form method="post" action="{{ route('studio.line.keep',$clip) }}">
                @csrf
                <input type="hidden" name="audio" value="{{ $audioAsset->id }}">
                <input type="hidden" name="version" value="{{ $editor['new']->id }}">
                <button class="sh-btn sh-btn--primary" name="choice" value="new">{{ __('song_edit.keep_new') }}</button>
                <button class="sh-btn" name="choice" value="old">{{ __('song_edit.keep_old') }}</button>
            </form>
        @else
            @if(($state['status'] ?? '') === 'failed')<p role="alert">{{ __('song_edit.failed') }}</p>@endif
            @if($editor['lines'])
                    <form method="post" action="{{ route('studio.line.sing',$clip) }}">
                        @csrf
                        <input type="hidden" name="audio" value="{{ $audioAsset->id }}">
                        <input type="hidden" name="token" value="{{ Str::uuid() }}">
                        <input type="hidden" name="index">
                        <input type="hidden" name="last">
                        <div data-selection>
                        <p>{{ __('song_edit.tap') }}</p>
                        @foreach($editor['lines'] as $index=>$line)
                            <button type="button" dir="auto" data-group="{{ $line['group'] ?? $index }}" data-line="{{ $index }}">{{ $line['text'] }}</button>
                        @endforeach
                        <div class="line-actions">
                            <button type="button" class="sh-btn" data-stanza disabled>{{ __('song_edit.stanza') }}</button>
                            <button type="button" class="sh-btn sh-btn--primary" data-next disabled>{{ __('ui.common.next') }}</button>
                        </div>
                        </div>
                        <div hidden data-correction>
                            <label>{{ __('song_edit.correction') }}
                            <textarea class="sh-input" name="words" dir="auto" required maxlength="5000"></textarea></label>
                            <x-legal-acceptance />
                            <button class="sh-btn sh-btn--primary">{{ __('song_edit.sing') }} · {{ __('ui.pricing_live.free') }}</button>
                        </div>
                    </form>
            @endif
            @if(!auth()->user()->isAdmin() && $editor['history']->isNotEmpty())
                <details>
                    <summary class="sh-btn">{{ __('song_edit.history') }}</summary>
                    @foreach($editor['history'] as $take)
                        <form method="post" action="{{ route('studio.line.keep',$clip) }}">
                            @csrf
                            <input type="hidden" name="audio" value="{{ $audioAsset->id }}">
                            <input type="hidden" name="version" value="{{ $take->id }}">
                            <audio controls preload="none" style="width:100%" src="{{ $take->delivery_url }}"></audio>
                            <button class="sh-btn" name="choice" value="back">{{ __('song_edit.back') }}</button>
                        </form>
                    @endforeach
                </details>
            @endif
        @endif
    </section>
    <style>
        @font-face{font-family:Vazirmatn;src:url('/fonts/reels/Vazirmatn.ttf')}
        #fix-line{font-family:Vazirmatn,sans-serif;min-width:0}
        #fix-line :is(button,summary){white-space:normal;min-height:46px;margin-block:4px}
        #fix-line [data-line],#fix-line textarea{display:block;font:21px/1.9 Vazirmatn,sans-serif;text-align:start;color:inherit;width:100%;padding:.6rem;border:1px solid #8887;border-radius:12px;background:#8881;overflow-wrap:anywhere}
        #fix-line textarea{height:7rem}
        #fix-line [data-line][aria-pressed=true]{border-color:var(--sh-orange);background:#ff780028}
        .line-actions{position:sticky;bottom:1rem;display:flex;flex-wrap:wrap;gap:.5rem}
    </style>
    <script>
    (() => {
        const panel = document.getElementById('fix-line');
        let active;
        const lines = Array.from(panel.querySelectorAll('[data-line]'));
        if (lines.length) {
            const fields = lines[0].form.elements;
            const next = panel.querySelector('[data-next]'), stanza = panel.querySelector('[data-stanza]');
            const selection = panel.querySelector('[data-selection]'), correction = panel.querySelector('[data-correction]');
            let anchor;
            function select(first,last) {
                fields.index.value=first;
                fields.last.value=last;
                lines.forEach((line,i)=>line.setAttribute('aria-pressed',String(i>=first && i<=last)));
                next.disabled=stanza.disabled=false;
            }
            lines.forEach((line,i)=>line.onclick=()=>{
                const first=Number(fields.index.value), last=Number(fields.last.value);
                if (anchor===undefined || i<first-1 || i>last+1) anchor=i;
                if (i===first-1 && first!==last) anchor=last;
                if (i===last+1 && first!==last) anchor=first;
                select(Math.min(anchor,i),Math.max(anchor,i));
            });
            stanza.onclick=()=>{
                const group=lines.filter(line=>line.dataset.group===lines[anchor].dataset.group);
                select(lines.indexOf(group[0]),lines.indexOf(group.at(-1)));
            };
            next.onclick=()=>{
                fields.words.value=lines.slice(+fields.index.value,+fields.last.value+1).map(line=>line.textContent).join('\n');
                selection.hidden=true;
                correction.hidden=false;
                fields.words.dispatchEvent(new Event('input'));
                fields.words.focus();
            };
            fields.words.oninput=()=>{
                const values=fields.words.value.trim().split(/\r\n|[\n\r\u2028\u2029]/);
                const valid=values.length===Number(fields.last.value)-Number(fields.index.value)+1
                    && values.every(value=>/[\p{L}\p{N}]/u.test(value) && !/[\[\]]/.test(value) && value.length<=1000);
                fields.words.setCustomValidity(valid?'':@json(__('song_edit.correction')));
            };
            panel.querySelector('[data-panel-back]').addEventListener('click',event=>{
                if (!correction.hidden) {
                    event.stopImmediatePropagation();
                    correction.hidden=true;
                    selection.hidden=false;
                }
            });
        }
        for (const button of panel.querySelectorAll('[data-from]')) button.onclick = () => {
            if (active === button && !button.parentElement.querySelector('audio').paused) {
                button.parentElement.querySelector('audio').pause();
                return;
            }
            document.querySelectorAll('audio,video').forEach(player => player.pause());
            active = button;
            const audio = button.parentElement.querySelector('audio');
            audio.currentTime = Number(button.dataset.from);
            audio.ontimeupdate = () => { if (button.dataset.to && audio.currentTime >= Number(button.dataset.to)) audio.pause(); };
            audio.play();
        };
        panel.addEventListener('submit', event => {
            if (panel.dataset.sent) event.preventDefault();
            else panel.dataset.sent = '1';
        });
    })();
    </script>
@endif
