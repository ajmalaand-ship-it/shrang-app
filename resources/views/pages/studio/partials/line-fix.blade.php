@php($editor = \App\Services\SongTakes::panel($clip, $audioAsset))
@if($editor)
    @php($state = $editor['state'])
    <section id="fix-line" class="sh-song-text" style="margin-block:1rem">
        @if($priorReel)
            <p>{{ __('song_edit.reel') }}</p>
        @endif
        @if(($state['status'] ?? '') === 'working')
            <p role="status">{{ __('song_edit.wait') }}</p>
            <script>setTimeout(() => location.reload(), 8000)</script>
        @elseif($editor['new'])
            @if($state['first'] !== $state['last'])<p>{{ __('song_edit.pair') }}</p>@endif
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
                <details>
                    <summary class="sh-btn sh-btn--primary">{{ __('song_edit.fix') }}</summary>
                    <form method="post" action="{{ route('studio.line.sing',$clip) }}">
                        @csrf
                        <input type="hidden" name="audio" value="{{ $audioAsset->id }}">
                        <input type="hidden" name="token" value="{{ Str::uuid() }}">
                        <input type="hidden" name="index">
                        <p>{{ __('song_edit.tap') }}</p>
                        @foreach($editor['lines'] as $index=>$line)
                            <button type="button" dir="auto" data-line="{{ $index }}">{{ $line['text'] }}</button>
                        @endforeach
                        <div hidden data-correction>
                            <textarea class="sh-input" name="words" dir="auto" required maxlength="1000"></textarea>
                            <p>{{ __('song_edit.may_pair') }}</p>
                            <x-legal-acceptance />
                            <button class="sh-btn sh-btn--primary">{{ __('song_edit.sing') }}</button>
                        </div>
                    </form>
                </details>
            @endif
            @if($editor['history']->isNotEmpty())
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
        #fix-line [aria-pressed=true]{border-color:var(--sh-orange)}
    </style>
    <script>
    (() => {
        const panel = document.getElementById('fix-line');
        let active;
        for (const line of panel.querySelectorAll('[data-line]')) line.onclick = () => {
            const form = line.form, box = form.querySelector('[data-correction]');
            form.elements.index.value = line.dataset.line;
            form.elements.words.value = line.textContent;
            line.after(box);
            box.hidden = false;
            panel.querySelector('[aria-pressed=true]')?.removeAttribute('aria-pressed');
            line.setAttribute('aria-pressed','true');
            form.elements.words.focus();
        };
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
