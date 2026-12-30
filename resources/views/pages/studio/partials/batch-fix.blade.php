<section id="fix-line" class="sh-card sh-card__body" data-change-panel @unless($errors->hasAny(['changes*','mark_*'])) hidden @endunless>
    <button type="button" class="song-back" data-panel-back>{{ __('workspace.back') }}</button>
    <h2>{{ __('changes.fix') }}</h2>
    <p>{{ __('studio_change.tap') }}</p>
    <form method="post" action="{{ route('studio.line.sing',$clip) }}" data-edits>
        @csrf
        <input type="hidden" name="token" value="{{ (string)\Illuminate\Support\Str::uuid() }}">
        <input type="hidden" name="audio" value="{{ $audioAsset->id }}">
        <div style="max-height:45dvh;overflow:auto;overscroll-behavior:contain">
        @php
            $restore = session('studio_restore');
            if (!$restore) {
                $last = \App\Models\GenerationJob::where('user_id',$clip->user_id)
                    ->where('request_metadata->studio_change->source',$clip->id)->latest()->first();
                $draft = $last?->request_metadata['studio_change'] ?? [];
                if ($last?->status === 'failed' && ($draft['action'] ?? null) === 'fix' && $draft['old'] === $audioAsset->id) {
                    $restore = ['source'=>$clip->id,'audio'=>$draft['old'],'changes'=>array_column($draft['lines'],'new','index'),'readings'=>array_column($draft['lines'],'reading','index')];
                }
            }
            $saved = ($restore['source'] ?? null) === $clip->id && $restore['audio'] === $audioAsset->id ? $restore['changes'] : [];
        @endphp
        @foreach($editor['lines'] as $index=>$line)
            @php($reading = isset($saved[$index]) ? ($restore['readings'][$index] ?? null) : null)
            @php($value = old('changes.'.$index,$reading ?? $saved[$index] ?? null))
            <div style="display:grid;grid-template-columns:48px minmax(0,1fr);align-items:center;margin-block:6px">
                <label style="display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:52px;cursor:pointer">
                    <input type="checkbox" name="pronounce[{{ $index }}]" value="1" data-pronounce style="width:22px;height:22px;accent-color:var(--sh-primary,#ed6600)" aria-label="{{ __('studio_change.pronounce') }} {{ $index+1 }}" @checked(old('pronounce.'.$index,$reading !== null || $value === $line['text']))>
                    {{ $index+1 }}
                </label>
                <textarea aria-label="{{ __('changes.fix') }} {{ $index+1 }}" class="sh-input sh-song-text" lang="{{ str_replace('_','-',$clip->language) }}" data-song-copy style="width:100%;min-height:52px;font-size:17px" rows="2" maxlength="1000" dir="auto" data-index="{{ $index }}" data-original="{{ $line['text'] }}">{{ $value ?? $line['text'] }}</textarea>
            </div>
        @endforeach
        </div>
        <div aria-live="polite" class="sh-song-text edit-difference" lang="{{ str_replace('_','-',$clip->language) }}" data-song-copy data-diff style="overflow-wrap:anywhere"></div>
        <input type="hidden" name="join_lines" value="1">
        @if(!empty($editor['joined']))<p>{{ __('changes.joined') }}</p>@endif
        <details data-word-range @if(old('mark_line') || $errors->has('mark_*')) open @endif>
            <summary class="sh-btn sh-btn--ghost">{{ __('changes.mark') }}</summary>
            <p>{{ __('changes.mark_help') }}</p>
            <style>
                #fix-line [data-word-range] svg[hidden] { display:none!important }
                #fix-line [data-mark] { min-height:44px;height:auto;line-height:1.4 }
                #fix-line [data-listen] { margin-block:10px }
            </style>
            <select class="sh-input" name="mark_line" aria-label="{{ __('changes.mark') }}" data-old="{{ old('mark_line') }}"></select>
                @include('pages.studio.partials.media-controls',['mediaId'=>'studioAudio','studioIcons'=>true,'isReel'=>false])
                <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px">
                    @foreach(['from'=>'from_second','to'=>'to_second'] as $edge=>$label)
                        <div>
                            <button type="button" class="sh-btn sh-btn--ghost" style="white-space:normal;width:100%" data-mark="{{ $edge }}">{{ __('changes.mark_'.$edge) }}</button>
                            <label>{{ __('changes.'.$label) }}
                                <input class="sh-input" style="width:100%" type="number" min="0" step="0.01" max="{{ $audioAsset->duration_seconds }}" name="mark_{{ $edge }}" value="{{ old('mark_'.$edge) }}">
                            </label>
                            @error('mark_'.$edge)<p role="alert">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
                <button class="sh-btn sh-btn--ghost" type="button" data-listen disabled>{{ __('changes.play_range') }}</button>
                <output dir="ltr" data-range-time></output>
            <button type="button" class="sh-btn sh-btn--ghost" data-reset-range>{{ __('changes.clear_marks') }}</button>
            @error('mark_line')<p role="alert">{{ $message }}</p>@enderror
        </details>
        @error('changes')<p role="alert">{{ $message }}</p>@enderror
        <p role="status" data-estimate></p>
        <x-legal-acceptance />
        <div class="edit-submit">
            <span role="status" class="sh-text-muted" data-unchanged>{{ __('studio_change.unchanged') }}</span>
            <button class="sh-btn sh-btn--primary" disabled type="submit">{{ __('song_edit.sing') }} · {{ __('ui.pricing_live.free') }}</button>
        </div>
    </form>
</section>
<script>
(() => {
    const form = document.querySelector('[data-edits]');
    const preview = form.querySelector('[data-diff]');
    const range = form.querySelector('[data-word-range]');

    const audio = document.getElementById('studioAudio');
    let stopPreview = () => {};
    if (audio) {
        const start = form.elements.mark_from, end = form.elements.mark_to;
        const listen = range.querySelector('[data-listen]');
        const clock = n => Math.floor(n/60)+':'+(n%60).toFixed(2).padStart(5,'0');
        let previewing = false;
        stopPreview = () => {
            if (previewing) audio.pause();
            previewing = false;
        };
        function limits() {
            const a = start.valueAsNumber, b = end.valueAsNumber;
            end.min = Number.isFinite(a) ? (a+.01).toFixed(2) : .01;
            listen.disabled = !(b>a && start.validity.valid && end.validity.valid && b<=audio.duration);
            range.querySelector('[data-range-time]').textContent = listen.disabled ? '' : clock(a)+' – '+clock(b);
        }
        range.querySelectorAll('[data-mark]').forEach(button => button.addEventListener('click', () => {
            stopPreview();
            const first = button.dataset.mark === 'from';
            (first ? start : end).value = audio.currentTime.toFixed(2);
            limits();
        }));
        listen.addEventListener('click', () => {
            audio.currentTime = start.valueAsNumber;
            previewing = true;
            audio.play().catch(stopPreview);
        });
        audio.addEventListener('pause', () => previewing = false);
        audio.addEventListener('timeupdate', () => {
            if (previewing && audio.currentTime >= end.valueAsNumber) stopPreview();
        });
        audio.addEventListener('loadedmetadata', limits);
        form.elements.mark_line.addEventListener('change', () => {
            stopPreview(); start.value=end.value=''; limits();
        });
        range.addEventListener('input', () => { stopPreview(); limits(); });
        range.querySelector('[data-reset-range]').addEventListener('click', () => {
            stopPreview(); start.value=end.value=''; limits(); range.open=false;
        });
        new MutationObserver(() => { if (form.closest('section').hidden) stopPreview(); })
            .observe(form.closest('section'), {attributes:true,attributeFilter:['hidden']});
        limits();
    }
    function update(){
        preview.replaceChildren();
        for (const field of form.querySelectorAll('[data-index]')){
            const {index,original} = field.dataset;
            const value = field.value.trim();
            field.removeAttribute('name');
            field.setCustomValidity('');
            const selection = field.parentElement.querySelector('[data-pronounce]');
            if(value === original && !selection.checked) continue;
            field.name = 'changes['+index+']';
            if(!/[\p{L}\p{N}]/u.test(value) || /[\r\n\[\]]/.test(value)) field.setCustomValidity(@json(__('song_edit.correction')));
            const row = document.createElement('p');
            row.textContent = (Number(index)+1)+' · '+(selection.checked ? @json(__('studio_change.pronounce'))+' · '+value : original+' → '+value);
            row.dir='auto';
            preview.append(row);
        }
        form.querySelector('[data-unchanged]').hidden = preview.children.length > 0;
        const rows = Array.from(form.querySelectorAll('[data-index][name]'), field => Number(field.dataset.index));
        const requests = rows.filter((line,i) => !i || line !== rows[i-1]+1).length;
        form.querySelector('[data-estimate]').textContent = @json(__('changes.requests'))
            .replace(':count',requests).replace(':cost','$'+(requests/10).toFixed(2));
        const select=form.elements.mark_line;
        const selected=select.value || select.dataset.old;
        if (select.dataset.rows!==rows.join(',')) {
            select.dataset.rows=rows.join(',');
            select.replaceChildren(...rows.map(n=>new Option(String(n+1),String(n+1))));
            if (selected && rows.includes(Number(selected)-1)) select.value=selected;
            else if (selected) range.querySelector('[data-reset-range]').click();
            select.dataset.old='';
        }
        form.querySelector('[type=submit]').disabled = !rows.length;
    }
    form.addEventListener('input',update);
    update();
})();
</script>
