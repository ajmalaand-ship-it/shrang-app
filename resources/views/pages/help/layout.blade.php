@extends('layouts.public')
@section('head_extra')
@yield('help_schema')
@if($helperEnabled ?? false)
<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700&display=swap" rel="stylesheet">
@endif
<style>
html:is([lang="ja"], [lang="ko"]) .help-center, html:is([lang="ja"], [lang="ko"]) .help-helper__message p { font-family: var(--sh-font-en); }
.help-center { max-width: 70rem; margin: auto; padding: 2rem clamp(1rem, 4vw, 3rem) 4rem; font-family: Inter, Vazirmatn, "Noto Sans JP", "Noto Sans KR", sans-serif; }
[dir="rtl"] .help-center { font-family: Vazirmatn, Inter, "Noto Sans JP", "Noto Sans KR", sans-serif; }
.help-center section { margin-block: 2rem; }
.help-center h2 { margin-block: 0 1rem; }
.help-center a:not(.sh-btn), .help-center button, .help-center input { min-height: 44px; }
.help-center a:not(.sh-btn) { display: inline-flex; align-items: center; }
.help-center .sh-btn { min-height: 44px; }
.help-search, .help-links, .help-breadcrumb { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; margin-block: 1rem; }
.help-search input { flex: 1 1 15rem; width: auto; }
.help-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); gap: 1rem; }
.help-card { flex-direction: column; align-items: flex-start !important; gap: .5rem; padding: 1rem; }
.help-list { list-style: none; margin: 0; padding: 0; }
.help-article { max-width: 48rem; }
.help-body { line-height: 1.7; overflow-wrap: anywhere; margin-block: 1.5rem; }
.help-body p, .help-body ul, .help-body ol { margin-block: 1rem; }
.help-body img { max-width: 100%; height: auto; }
.help-body pre { overflow-x: auto; }
.help-body a:not(.sh-btn) { display: inline; text-decoration: underline; }
.help-panel { padding: 1.25rem; }

.help-helper { color:#f4f4f9; background:#171820; border:1px solid #373846; border-radius:1rem; padding:0; position:fixed; inset:0 0 0 auto; margin:0; width:min(100%, 29rem); max-width:100vw; height:100dvh; max-height:100dvh; }
.help-helper::backdrop { background:rgba(0,0,0,.64); }
.help-helper__sheet { display:grid; grid-template-rows:auto minmax(0,1fr) auto auto auto; height:100%; }
.help-helper__header,.help-helper footer { display:flex; align-items:center; justify-content:space-between; gap:.75rem; padding: .8rem 1rem; }
.help-helper__header { border-bottom:1px solid #373846; }
.help-helper__header h2 { margin:0; line-height:1.35; }
.help-helper__messages { overflow-y:auto; padding:1rem; display:flex; flex-direction:column; gap:.9rem; }
.help-helper__message { align-self:flex-start; background:#242634; border:1px solid #393b4f; border-radius:.8rem; padding:.7rem .9rem; max-width:95%; overflow-wrap:anywhere; }
.help-helper__message p { margin:0; white-space:pre-wrap; font-family:Inter,Vazirmatn,"Noto Sans JP","Noto Sans KR",sans-serif; }
.help-helper__message p:dir(rtl), .help-helper input:dir(rtl) { font-family:Vazirmatn,Inter,"Noto Sans JP","Noto Sans KR",sans-serif; }
.help-helper__message--question { align-self:flex-end; background:#322850; }
.help-helper__votes { display:flex; gap:.25rem; }
.help-helper__votes button[aria-pressed=true] { outline:2px solid #ab98ff; outline-offset:-2px; }
.help-helper__ask { padding:.6rem 1rem; }
.help-helper__status { padding:0 1rem; margin:0; }
.help-helper__input { display:flex; gap:.5rem; }
.help-helper__input input { min-width:0; flex:1; }
.help-helper footer { border-top:1px solid #373846; font-size:.9rem; }
.help-helper button { min-width:44px; }
@media (max-width:600px) { .help-helper { width:100%; border-radius:0; border:0; } }
</style>
@endsection
@section('content')
<div class="help-center">
    @yield('help_content')
    @if($helperEnabled ?? false) @include('pages.help.helper-dialog') @endif
</div>
@endsection
