@extends('layouts.admin')
@section('title', __('songs.title'))
@section('content')
@php
    use App\Services\SongControls;
    use App\Services\AdminSettingsService;
    $audiences = ['off'=>__('songs.off'), 'admins'=>__('scenes.only'), 'everyone'=>__('steps.everyone')];
    $lengths = [30=>__('ui.create_review.seconds',['count'=>30]),60=>__('ui.create_review.seconds',['count'=>60]),180=>__('ui.song_studio.lengths.180'),240=>__('changes.four'),300=>__('music_lab.five')];
    $parts = SongControls::parts($language);
    $audience = $songs->audience($language);
    $old = $songs->oldAudience($language);
    $hiddenShort = $songs->values()["hide_short"] ?? false;
    $target = route('admin.song-controls.update', ['language'=>$language]);
@endphp
<style>
.admin-topbar__user{flex-wrap:wrap}.admin-topbar__user .sh-badge{white-space:nowrap}
.song-settings{max-width:960px;margin:auto;overflow-wrap:anywhere;padding-bottom:4rem}
.song-settings h2,.song-settings h3{margin:0 0 .65rem}
.song-settings section,.song-settings details{padding:clamp(12px,3vw,22px);margin-block:1rem;border:1px solid #8a888642;border-radius:18px;min-width:0}
.song-settings summary{cursor:pointer;font-weight:700;min-height:44px;display:flex;align-items:center;gap:.6em}
.song-settings summary:before{content:'+'}.song-settings details[open]>summary:before{content:'−'}
.song-settings .pair{display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(min(100%,350px),1fr))}
.song-settings .row{display:flex;align-items:center;gap:.45rem;flex-wrap:wrap;margin-block:.55rem}
.song-settings button,.song-settings .link{min-height:44px;min-width:44px;padding:.55rem .7rem;border:1px solid #96857566;border-radius:.85rem;font:inherit;color:inherit;background:transparent;cursor:pointer;text-align:start}
.song-settings button[aria-pressed=true]{background:#953714;color:white;border-color:#953714}
.song-settings button[aria-pressed=true]:before{content:'✓ ';font-weight:bold}
.song-settings button:disabled{opacity:.46;cursor:default}
.song-settings small{display:block;font-size:.9em;font-weight:400;opacity:.88;line-height:1.5}
.song-settings .preset{width:100%;margin-block:.22rem;font-weight:600}
.song-settings .intro{padding-block:.7rem;border-bottom:1px solid #8884;justify-content:space-between}
.song-settings fieldset,.song-settings input,.song-settings select{min-width:0;max-width:100%}
.song-settings .row output{min-width:2ch;text-align:center;font-variant-numeric:tabular-nums}
.song-settings .status{position:fixed;inset-block-end:1rem;inset-inline-end:1rem;background:#156246;color:white;padding:.75rem 1rem;border-radius:1rem;z-index:50}
</style>
<div class="song-settings">

<form method="GET">
    <label>{{ __('ui.create.language_label') }}
        <select class="sh-input" name="language" onchange="this.form.submit()">
            @foreach($names as $code=>$name)
                <option value="{{ $code }}" @selected($language===$code)>{{ $name['native'] }} · {{ $name['english'] }}</option>
            @endforeach
        </select>
    </label>
</form>
@if(session('success'))<div class="status" role="status">{{ __('songs.saved') }}</div>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<div class="pair">
@foreach(['old','four'] as $singer)
    @php
        $four = $singer === 'four';
        $url = $target.'&singer='.$singer;
        $mix = $songs->profile($language,$four) ?? $songs->defaults($language,$four);
        $preset = array_search(array_values($mix), SongControls::PRESETS, true);
    @endphp
    <section class="sh-card">
        <h2>{{ __('songs.'.$singer) }} {{ $four ? '(Lyria 4)' : '' }}</h2>
        <h3>{{ __('songs.hears') }}</h3>
        @if($four)
            <form class="row" method="post" action="{{ $url }}&key=audience">@csrf
                @foreach($audiences as $key=>$caption)
                    <button name="value" value="{{ $key }}" aria-pressed="{{ $audience === $key ? 'true':'false' }}">{{ $caption }}</button>
                @endforeach
            </form>
        @else
            <p>{{ $audiences[$old] }} <small>{{ __('songs.fallback') }}</small></p>
        @endif
        @if($four && $language === 'ps')
            @foreach(SongControls::VERSIONS as $style)
                <h3 id="version-{{ $style }}">{{ \App\Services\Pashto\Automatic::label($style) }}</h3>
                <form class="row" method="post" action="{{ $url }}&key={{ $style }}" aria-labelledby="version-{{ $style }}">@csrf
                    @foreach(['new', 'approved'] as $version)
                        <button name="value" value="{{ $version }}" aria-pressed="{{ $songs->approved($style) === ($version === 'approved') ? 'true' : 'false' }}">{{ __('automatic.'.$version.'_version') }}</button>
                    @endforeach
                </form>
            @endforeach
        @endif
        @if(count($parts) > 1)
            <h3>{{ __('songs.help') }}</h3>
            @if(!$preset)<p>{{ __('songs.custom') }}</p>@endif
            <form method="post" action="{{ $url }}&key=preset">@csrf
                @foreach(SongControls::PRESETS as $key=>$flags)
                    <button class="preset" name="value" value="{{ $key }}" aria-pressed="{{ $preset === $key ? 'true':'false' }}">
                        {{ __('songs.'.$key) }}<small>{{ __('songs.'.$key.'_help') }}</small>
                    </button>
                @endforeach
            </form>
        @endif
        <div class="row">
            @foreach($parts as $part)
                <form method="post" action="{{ $url }}&key={{ $part }}">@csrf
                    <button name="value" value="{{ (int)!$mix[$part] }}" aria-pressed="{{ $mix[$part] ? 'true':'false' }}">{{ __('songs.'.$part) }}</button>
                </form>
            @endforeach
        </div>
        @if(count($parts)>1)<small>{{ __('songs.rules') }}</small>@endif
        <h3>{{ __('songs.length') }}</h3>
        <div class="row">
            @foreach($lengths as $seconds=>$label)
                @php($on = $songs->allowed($language,$four,$seconds))
                <form method="post" action="{{ $url }}&key=length.{{ $seconds }}">@csrf
                    <button name="value" value="{{ (int)!$on }}" aria-pressed="{{ $on ? 'true':'false' }}"
                        @disabled(($seconds>=240 && (!$four || ($seconds===300 && !$songs->feature('five')) || $audience==='off')) || ($seconds===180 && !$service->threeMinuteAllowed($language)))>{{ $label }}</button>
                </form>
            @endforeach
        </div>
        <small>{{ __('songs.five_help') }}</small>
    </section>
@endforeach
</div>
<section class="sh-card">
    <h2>{{ __('songs.intro') }}</h2>
    <small>{{ __('songs.shared') }} · {{ __('admin_pronunciation.seconds') }}</small>
    @foreach($lengths as $seconds=>$label)
        @php($n = $songs->intro($seconds))
        <form class="row intro" method="post" action="{{ $target }}&key=intro.{{ $seconds }}">@csrf
            <strong>{{ $label }} @if($n===0)<small>{{ __('songs.immediate') }}</small>@endif</strong>
            <div class="row" dir="ltr">
                <button name="value" value="{{ max(0,($n ?? 1)-1) }}" @disabled($n===0)>−</button>
                <output>{{ $n ?? '—' }}</output>
                <button name="value" value="{{ min(15,($n ?? 0)+1) }}" @disabled($n===15)>+</button>
            </div>
            <button name="value" value="style" aria-pressed="{{ is_null($n)?'true':'false' }}">{{ __('songs.style') }}</button>
        </form>
    @endforeach
</section>
<section class="sh-card">
    <h2>{{ __('scenes.only') }}</h2>
    @foreach(['five'=>__('music_lab.five'),'button'=>__('songs.button')] as $key=>$label)
        <form class="row" method="post" action="{{ $target }}&key={{ $key }}">@csrf
            <button name="value" value="{{ (int)!$songs->feature($key) }}" aria-pressed="{{ $songs->feature($key)?'true':'false' }}">{{ $label }}</button>
        </form>
    @endforeach
    <h2>{{ __('changes.functions') }}</h2>
    @foreach(['short','four','five','fix', ...\App\Services\SongChanges::actions()] as $tool)
        <form class="row" method="post" action="{{ $target }}&key=tools.{{ $tool }}">@csrf
            <strong>{{ match($tool){'short'=>$lengths[30], 'five'=>$lengths[300], default=>__('changes.'.$tool)} }}</strong>
            @foreach($audiences as $key=>$label)
                <button name="value" value="{{ $key }}" aria-pressed="{{ $songs->scope($tool)===$key?'true':'false' }}">{{ $label }}</button>
            @endforeach
        </form>
    @endforeach
    <form class="row" method="post" action="{{ $target }}&key=hide_short">@csrf
        <button name="value" value="{{ (int)!$hiddenShort }}" aria-pressed="{{ $hiddenShort?'true':'false' }}">{{ __('changes.hide') }}</button>
    </form>
    <form class="row" method="post" action="{{ $target }}&key=edit_price">@csrf
        <label>{{ __('changes.price') }} <input type="number" required min="1" max="999" name="value" value="{{ $songs->values()['edit_price'] ?? 6 }}"></label>
        <button>{{ __('admin_settings.save') }}</button>
    </form>
</section>
<nav class="row">
    @if(count($parts)>1)
        @foreach(['dictionary','letter-sounds','marking'] as $section)
            <a class="link" href="{{ route($pronunciationRoute.'index') }}#{{ $section }}">{{ __('admin_sections.'.$section) }}</a>
        @endforeach
    @endif
    <a class="link" href="#limits">{{ __('admin_sections.limits') }}</a>
    <a class="link" href="{{ count($parts)>1 ? route($pronunciationRoute.'index').'#recent-pashto-songs' : route('admin.jobs.index') }}">{{ __('admin_sections.recent-pashto-songs') }}</a>
</nav>
<details id="limits"><summary>{{ __('admin_sections.limits') }}</summary>
    @include('pages.admin.partials.song-limits')
    <form action="{{ route('admin.settings.update') }}" method="post">@csrf
        <input type="hidden" name="key" value="lyrics_max_chars">
        <label>{{ __('admin_settings.general.lyrics_max_chars.0') }} ({{ __('admin_settings.general.lyrics_max_chars.2') }})
            <input type="number" name="value" min="1" value="{{ $service->get('lyrics_max_chars',3000) }}">
        </label>
        <button>{{ __('pop.save') }}</button>
    </form>
</details>
<details id="advanced"><summary>{{ __('songs.advanced') }}</summary>
    @foreach([AdminSettingsService::CREATE_STEPS=>__('steps.switch'),AdminSettingsService::CREATE_V2_KEY=>'Create v2'] as $key=>$label)
        <form action="{{ route('admin.settings.update') }}" method="post" class="row">@csrf
            <input type="hidden" name="key" value="{{ $key }}">
            <button name="value" value="{{ (int)!$service->get($key,false) }}" aria-pressed="{{ $service->get($key,false)?'true':'false' }}">{{ $label }}</button>
            @if($key===AdminSettingsService::CREATE_STEPS){{ $service->get($key,false)?__('steps.everyone'):__('steps.admins') }}@endif
        </form>
    @endforeach
    @include('pages.admin.partials.song-advanced')
</details>
</div>
<script>
const songPage = document.querySelector('.song-settings');
songPage.querySelector('a[href="#limits"]').onclick = () => document.getElementById('limits').open = true;
songPage.addEventListener('submit', event => {
    if (event.target.method !== 'post' || event.defaultPrevented) return;
    const origin = document.createElement('input');
    origin.type = 'hidden';
    origin.name = 'from_songs';
    origin.value = '{{ $language }}';
    event.target.append(origin);
    sessionStorage.setItem('songPosition', JSON.stringify([scrollY, event.target.closest('details')?.id]));
});
const position = JSON.parse(sessionStorage.getItem('songPosition') || 'null');
if (position) {
    sessionStorage.removeItem('songPosition');
    if (position[1]) document.getElementById(position[1]).open = true;
    requestAnimationFrame(() => scrollTo(0,position[0]));
}
setTimeout(() => songPage.querySelector('.status')?.remove(), 2400);
</script>
@endsection
