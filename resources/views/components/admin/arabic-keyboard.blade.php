<style>
.ak-field { display:flex; align-items:center; min-width:0; gap:4px; width:100%; }
.ak-field > :is(input,textarea) { flex:1; min-width:0; }
.ak-field:has(> [hidden]) { display:none; }
.ak-toggle, #arabic-keys button { border:1px solid #687186; border-radius:8px; background:#30394a; color:#fff; cursor:pointer; touch-action:manipulation; }
.ak-toggle { flex:none; width:38px; height:40px; font-size:21px; padding:0; }
.ak-toggle[aria-expanded=true], #arabic-keys button:active { background:#ff9c52; color:#10151e; }
#arabic-keys { position:fixed; inset:auto 0 0; margin:auto; max-width:820px; z-index:9999; background:#151b26; box-shadow:0 -5px 20px #0006; padding:7px 6px max(7px,env(safe-area-inset-bottom)); }
#arabic-keys [data-keys] { display:grid; grid-template-columns:repeat(auto-fit,minmax(39px,1fr)); gap:4px; max-height:40dvh; overflow:auto; overscroll-behavior:contain; }
#arabic-keys button { min-height:44px; padding:0; font:24px/1.55 "Noto Naskh Arabic",serif; }
#arabic-keys [data-mark] { background:#30485c; color:#ffdaa1; font-size:27px; }
#arabic-keys footer { display:flex; gap:4px; margin-top:6px; }
#arabic-keys footer button { font-weight:600; font-family:inherit; font-size:14px; flex:1; padding:2px; }
#arabic-keys [data-close] { background:#ff9c52; color:#151b26; }
</style>
<template id="ak-opener"><button type="button" class="ak-toggle" aria-controls="arabic-keys" aria-expanded="false" aria-label="{{ __('keyboard.open') }}">⌨</button></template>
<div id="arabic-keys" dir="rtl" hidden role="group" aria-label="{{ __('keyboard.open') }}">
    <div data-keys>
        @foreach(mb_str_split(implode('', \App\Services\Pashto\ArabicScript::GROUPS)) as $key)
            <button type="button" data-key="{{ $key }}">{{ $key }}</button>
        @endforeach
        @foreach(mb_str_split("ًٌٍَُِّْٰٙ") as $key)
            <button type="button" data-mark data-key="{{ $key }}">ب{{ $key }}</button>
        @endforeach
        @foreach(mb_str_split('،؛؟۔') as $key)
            <button type="button" data-key="{{ $key }}">{{ $key }}</button>
        @endforeach
    </div>
    <footer>
        <button type="button" data-key="&#8204;">{{ __('keyboard.half') }}</button>
        <button type="button" data-key=" ">{{ __('keyboard.space') }}</button>
        <button type="button" data-back>{{ __('keyboard.back') }}</button>
        <button type="button" data-close>{{ __('keyboard.close') }}</button>
    </footer>
</div>
<script src="{{ asset('js/admin-arabic-keyboard.js') }}?v={{ filemtime(public_path('js/admin-arabic-keyboard.js')) }}" defer></script>
