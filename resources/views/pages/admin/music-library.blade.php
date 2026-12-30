@extends('layouts.admin')
@section('title', __('library.title'))
@section('content')
@php
    $query = compact('language', 'section');
    $count = $counts[$section] ?? 0;
    $names = app(\App\Services\LanguageService::class)->generationLanguages();
@endphp
<style>
.music-library{line-height:1.45;--line:#453c36}
.music-library .report-menu a:before{display:none}
.music-library .report-menu a{padding:10px 12px;min-height:46px;gap:8px;overflow-wrap:anywhere}
.music-library .report-menu{max-height:calc(100vh - 40px);overflow:auto;scrollbar-width:thin}
.music-library .report-panel{min-width:0}
.music-library .tab-count{margin-inline-start:auto;font-variant-numeric:tabular-nums;font-size:14px}
.music-library small,.music-library .hint{color:var(--sh-text-muted);font-size:14px;font-weight:400}
.music-library small{display:block;font-size:12px}
.music-library .dot{flex:none;width:9px;height:9px;background:var(--sh-orange);border-radius:50%}
.music-library .picker{display:flex;align-items:center;justify-content:space-between;gap:10px;font-size:14px}
.music-library .language{padding:4px 10px 12px;border-bottom:1px solid var(--line);margin-bottom:6px}
.music-library .audience{display:flex;justify-content:end;margin-bottom:12px}
.music-library :is(input:not([type=checkbox]),select,audio){box-sizing:border-box;width:100%;min-width:0;max-width:100%}
.music-library .picker select{width:auto;min-height:44px;padding-block:6px}
.music-library .sh-btn{min-height:44px;line-height:1.3;white-space:normal}
.music-library .report-header{margin-bottom:0}
.music-library .report-header h2{font-size:1.45rem}
.music-library .hint{margin:.25rem 0 0}
.music-library summary{cursor:pointer;min-height:44px;display:flex;align-items:center;justify-content:center;font-weight:600;gap:6px;list-style:none}
.music-library summary::-webkit-details-marker{display:none}
.music-library summary.sh-btn{background:var(--sh-orange);color:#17120e}
.music-library summary.sh-btn:before{content:"+";font-size:20px}
.music-library details[open]>summary.sh-btn:before{content:"−"}
.music-library .upload:not([open]){margin-inline-start:auto}
.music-library .upload[open]{width:100%}
.music-library .fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));gap:16px;min-width:0}
.music-library .fields>*{min-width:0}
.music-library .fields label{display:grid;align-content:start;gap:6px;font-size:14px}
.music-library .fields .wide{grid-column:1/-1}
.music-library .fields .tick{display:flex;align-items:center;gap:10px;min-height:44px}
.music-library .tick input{width:20px;height:20px;flex:none;accent-color:var(--sh-orange)}
.music-library [hidden]{display:none!important}
.music-library .box form{margin-top:14px}
.music-library .actions form{margin:0}
.music-library .more summary{max-width:85px;overflow-wrap:anywhere}
.music-library progress{width:100%;accent-color:var(--sh-orange)}
.music-library .row{position:relative;border-top:1px solid var(--line);margin-top:17px;padding-top:17px;overflow-wrap:anywhere}
.music-library .line{display:grid;grid-template-columns:44px minmax(0,1fr) auto 72px;align-items:center;gap:14px}
.music-library .play{display:grid;place-items:center;border-radius:50%;border:1px solid #644327;background:#ff812416;color:var(--sh-orange);height:44px;width:44px;cursor:pointer}
.music-library .play:disabled{opacity:.4;cursor:default}
.music-library .play svg{fill:currentColor;width:20px;height:20px}
.music-library .play[aria-pressed=true] .triangle,.music-library .play[aria-pressed=false] .bars{display:none}
.music-library .state{font-size:14px;color:var(--sh-text-muted);margin-top:3px}
.music-library .state.active{color:#a2e5bd}
.music-library .state.attention,.music-library .more summary{color:var(--sh-orange-light)}
.music-library .report-toggle{min-height:44px;justify-self:end}
.music-library .more>summary{position:absolute;inset-inline-end:0;top:18px;padding-inline:6px;font-size:14px}
.music-library .more>summary:after{content:"⌄";transform:translateY(-2px)}
.music-library .more[open]>summary:after{transform:rotate(180deg)}
.music-library .box{padding:16px;background:#ffffff06;border:1px solid var(--line);border-radius:14px;margin-top:12px}
.music-library .actions{display:flex;align-items:center;flex-wrap:wrap;gap:10px;margin-top:12px}
.music-library .actions.end{justify-content:space-between}
.music-library audio{height:44px;margin-top:10px}
.music-library .message:not(:empty){pointer-events:none;position:fixed;inset-inline-end:18px;bottom:24px;z-index:1000;max-width:calc(100vw - 36px);background:#29241f;padding:12px 18px;border:1px solid #706354;border-radius:14px;box-shadow:0 4px 20px #0006}
.music-library .message[role=alert]{color:#ffb49c}
@media(max-width:1050px){
.music-library .report-menu{display:block;position:static;margin-bottom:12px;padding:6px}
.music-library .language{padding:2px 10px 6px}
.music-library .tabs{display:flex;overflow-x:auto;overscroll-behavior-inline:contain;scrollbar-width:thin;scroll-snap-type:x proximity}
.music-library .tabs a{flex:none;scroll-snap-align:start;white-space:nowrap}
}
@media(max-width:700px){
.music-library .line{grid-template-columns:44px minmax(0,1fr);gap:6px 12px}
.music-library .report-toggle{grid-column:2;justify-self:start}
.music-library .more>summary{max-width:52%;text-align:end}
.music-library .line:not(:has(.report-toggle)){padding-bottom:46px}
.music-library .more>summary{top:auto;transform:translateY(-44px)}
.music-library .box{padding:12px}
.music-library .upload{width:100%}
.music-library .actions .sh-btn{flex:1}
.music-library .picker{width:100%}
.music-library .picker select{max-width:55%}
}
</style>
<div class="music-library" data-url="{{ route('admin.library',$query) }}" data-saved="{{ __('songs.saved') }}" data-error="{{ __('library.retry') }}">
    <div role="status" class="message" aria-live="polite"></div>
    @if($errors->any())<div class="sh-notice" role="alert">{{ $errors->first() }}</div>@endif
    <form class="audience" action="{{ route('admin.library.audience') }}" method="post" data-auto>
        @csrf
        <label class="picker">{{ __('library.who') }}
            <select name="audience" class="sh-input">
                @foreach(['off'=>'songs.off','admins'=>'library.only','everyone'=>'steps.everyone'] as $key=>$label)
                    <option value="{{ $key }}" @selected($key===$audience)>{{ __($label) }}</option>
                @endforeach
            </select>
        </label>
    </form>
    <x-admin.side-menu :section="$section" :local="true">
        <x-slot:navigation>
            <div class="report-menu">
                <label class="picker language">{{ __('steps.language') }}
                    <select class="sh-input" data-language>
                        @foreach($languages as $code)
                            <option value="{{ route('admin.library',['language'=>$code]) }}" @selected($code===$language)>{{ $names[$code]['english'] }}</option>
                        @endforeach
                    </select>
                </label>
                <nav class="tabs" @if($pending) data-pending @endif aria-label="{{ __('ui.studio.music_style_label') }}">
                    @foreach($tabs as $key=>$label)
                        <a href="{{ route('admin.library',['language'=>$language,'section'=>$key]) }}" data-section="{{ $key }}" @if($section===$key) aria-current="page" @endif>
                            <span>{{ $label }}@if(!isset($available[$key]) && $key!=='unassigned')<small>{{ __('library.unavailable') }}</small>@endif</span>
                            @if(isset($waiting[$key]))<span class="dot" role="img" aria-label="{{ __('library.review') }}" title="{{ __('library.review') }}"></span>@endif
                            <span class="tab-count">{{ $counts[$key] ?? 0 }}</span>
                        </a>
                    @endforeach
                </nav>
            </div>
        </x-slot:navigation>
        <div class="report-header">
            <div>
                <h2>{{ $tabs[$section] }}</h2>
                <p class="hint" data-summary>{{ isset($available[$section]) ? __('library.'.($count===0?'none':($count===1?'one':'turns')),['count'=>$count]) : __('library.'.match($section){'automatic'=>'automatic_help','unassigned'=>'assign',default=>'locked'}) }}</p>
            </div>
            @if(isset($available[$section]))
            <details class="upload" @if($errors->has('recording')) open @endif>
                <summary class="sh-btn sh-btn--primary">{{ __('library.add') }}</summary>
                <form class="fields box" method="post" action="{{ route('admin.library.store') }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="language" value="{{ $language }}">
                    <input type="hidden" name="style" value="{{ $section }}">
                    <label class="wide">{{ __('library.file') }}<input class="sh-input" type="file" name="recording" required accept=".mp3,.wav"></label>
                    <label class="wide">{{ __('library.name') }}<input class="sh-input" name="name" lang="{{ str_replace('_','-',$language) }}" data-song-copy dir="auto" required maxlength="120"></label>
                    <label>{{ __('library.permission') }}<input name="permission" class="sh-input" required dir="auto" maxlength="160"></label>
                    <label>{{ __('library.date') }}<input type="date" name="date" max="{{ today()->toDateString() }}" required class="sh-input"></label>
                    <label class="wide tick"><input type="checkbox" name="rights" required> {{ __('library.rights') }}</label>
                    <label class="wide tick"><input type="checkbox" name="instrumental"> {{ __('library.already') }}</label>
                    <progress class="wide" hidden max="100" aria-label="{{ __('library.add') }}"></progress>
                    <button class="sh-btn sh-btn--primary wide">{{ __('library.add') }}</button>
                </form>
            </details>
            @endif
        </div>
        <div data-list>
            @foreach($pieces as $id=>$piece)
                @include('pages.admin.partials.library-recording')
            @endforeach
        </div>
    </x-admin.side-menu>
</div>
<script src="{{ asset('js/music-library.js') }}?v={{ filemtime(public_path('js/music-library.js')) }}" defer></script>
@endsection
