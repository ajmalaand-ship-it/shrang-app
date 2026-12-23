@extends('layouts.admin')
@section('title', __('narration.name'))
@section('content')
<style>
#reader-settings{max-width:46rem;display:grid;gap:12px;margin:auto}
#reader-settings section[hidden]{display:none}
#reader-settings button,#reader-settings select,#reader-settings input:not([type=checkbox]){color:inherit;background:#302922;border:1px solid #867565;min-height:44px;border-radius:10px;padding:6px;min-width:0;max-width:100%;font:inherit}
#reader-settings button{cursor:pointer}
#reader-settings button[aria-pressed=true]{color:#24160e;background:#ff973d}
#reader-settings nav{display:flex;gap:6px}
#reader-settings nav button{flex:1}
#reader-settings .voice-line,#reader-settings .say-line{display:grid;grid-template-columns:minmax(0,1fr) 46px minmax(80px,32%);gap:7px;align-items:center;padding:7px 0;border-top:1px solid #584b40}
#reader-settings .say-line{grid-template-columns:1fr 1fr 44px}
#reader-settings small{display:block;color:#d7ccc1;overflow-wrap:anywhere}
#reader-settings output{color:#ffc587;min-height:1.5em}
#reader-settings label{display:inline-block;padding:5px}
</style>
<form id="reader-settings" action="{{ route('admin.narration.save') }}" method="post">
    @csrf
    <h1>{{ __('narration.name') }}</h1>
    <select name="everyone" aria-label="{{ __('narration.name') }}">
        <option value="0">{{ __('steps.admins') }}</option>
        <option value="1" @selected($settings['everyone'] ?? false)>{{ __('steps.everyone') }}</option>
    </select>
    <nav>
        @foreach($languages as $language)
            <button type="button" data-tab="{{ $language }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ ['ps'=>'پښتو','fa_af'=>'دری','fa_ir'=>'فارسی'][$language] }}</button>
        @endforeach
    </nav>
    <audio preload="none"></audio>
    <output></output>
    <button type="button" hidden id="again">{{ __('narration.retry') }}</button>
    @foreach($languages as $language)
        <section data-lang="{{ $language }}" @if(!$loop->first) hidden @endif>
            @if($language === 'ps')
                <label>{{ __('narration.method') }}
                    <select name="method">
                        @foreach(\App\Support\SpokenText::METHODS as $method)
                            <option @selected($settings['method'] === $method)>{{ $method }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <details>
                <summary>{{ __('narration.readings') }}</summary>
                @foreach(($settings['readings'][$language] ?? []) + [''=>''] as $word => $say)
                    <div class="say-line">
                        @foreach(['word'=>$word, 'say'=>$say] as $key=>$value)
                            <input dir="auto" name="words[{{ $language }}][{{ $loop->parent->index }}][{{ $key }}]" value="{{ $value }}" aria-label="{{ __('narration.'.$key) }}" placeholder="{{ __('narration.'.$key) }}" maxlength="{{ $key==='word' ? 60 : 120 }}">
                        @endforeach
                        <button type="button" data-remove aria-label="{{ __('narration.remove') }}">×</button>
                    </div>
                @endforeach
                <button type="button" data-add>{{ __('narration.add') }}</button>
            </details>
            <h3>{{ __('narration.types') }}</h3>
            @foreach($types as $type)
                <label><input type="checkbox" name="types[{{ $language }}][]" value="{{ $type }}" @checked(in_array($type, $settings['types'][$language] ?? [], true))> {{ __('narration.'.$type) }}</label>
            @endforeach
            @foreach($voices as $voice)
                @if($loop->first || $voice==='bright')
                    <h3>{{ __('narration.'.($loop->first ? 'male':'female')) }}</h3>
                @endif
                <div class="voice-line">
                    <div>{{ __('narration.'.$voice) }}<small>{{ \App\Services\Narration::VOICES[$voice] }}</small></div>
                    <button type="button" data-play="{{ route('narration.sample', [$language,$voice]) }}" aria-label="{{ __('narration.playing').' '.__('narration.'.$voice) }}">▶</button>
                    <select name="voices[{{ $language }}][]" aria-label="{{ __('narration.'.$voice) }}">
                        <option value="">{{ __('narration.remove') }}</option>
                        <option value="{{ $voice }}" @selected(in_array($voice, $settings['voices'][$language] ?? [], true))>{{ __('narration.keep') }}</option>
                    </select>
                </div>
            @endforeach
        </section>
    @endforeach
</form>
<script>
(() => {
    const form=document.getElementById('reader-settings'), audio=form.querySelector('audio');
    const status=form.querySelector('output'), retry=form.querySelector('#again');
    let current, pending=false, saving=false, id=100;
    function stop(){
        audio.pause();
        if(current){current.textContent='▶';current.setAttribute('aria-pressed','false');}
        current=null;
    }
    audio.onended=stop;
    form.onsubmit=e=>e.preventDefault();
    form.onclick=e=>{
        const b=e.target.closest('button');
        if(!b)return;
        if(b.dataset.tab){
            stop();
            form.querySelectorAll('[data-tab]').forEach(t=>t.setAttribute('aria-pressed',String(t===b)));
            form.querySelectorAll('[data-lang]').forEach(t=>t.hidden=t.dataset.lang!==b.dataset.tab);
        }
        if(b.dataset.play){
            const pause=b===current;
            stop();
            if(pause)return;
            current=b;
            audio.src=b.dataset.play;
            b.textContent='Ⅱ';
            b.setAttribute('aria-pressed','true');
            audio.play().catch(()=>{if(current===b){stop();status.textContent=@js(__('narration.error'));}});
        }
        if(b.hasAttribute('data-add')){
            const row=b.parentElement.querySelector('.say-line').cloneNode(true);
            row.querySelectorAll('input').forEach(i=>{i.value='';i.name=i.name.replace(/\[\d+\]/,'['+id+']');});
            id++;
            b.before(row);
            row.querySelector('input').focus();
        }
        if(b.hasAttribute('data-remove')){
            const row=b.parentElement;
            if(row.parentElement.querySelectorAll('.say-line').length===1)row.querySelectorAll('input').forEach(i=>i.value='');
            else row.remove();
            save();
        }
    };
    async function save(){
        pending=true;
        if(saving)return;
        saving=true;
        retry.hidden=true;
        status.textContent='';
        try{
            while(pending){
                pending=false;
                const result=await fetch(form.action,{method:'POST',body:new FormData(form),headers:{Accept:'application/json'},keepalive:true});
                if(result.status!==204)throw Error();
            }
            status.textContent=@js(__('narration.saved'));
        }catch{
            retry.hidden=false;
            retry.scrollIntoView({block:'center'});
        }finally{saving=false;}
    }
    form.onchange=save;
    retry.onclick=save;
})();
</script>
@endsection
