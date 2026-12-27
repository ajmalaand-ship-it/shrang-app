@extends('layouts.admin')
@section('title',__('library.title'))
@section('content')
<style>
.music-library{max-width:44rem;margin:auto;display:grid;gap:1rem;grid-template-columns:minmax(0,1fr)}
.music-library :is(form,section,details[open]){display:grid;gap:.8rem;min-width:0;overflow-wrap:anywhere}
.music-library :is(audio,input:not([type=checkbox]),select){width:100%;min-width:0;max-width:100%;box-sizing:border-box}
.music-library .actions{display:flex;flex-wrap:wrap;gap:.4rem}
.music-library .sh-btn{white-space:normal;min-height:44px;line-height:1.3}
.music-library summary{cursor:pointer;font-weight:600;padding-block:.65rem}
.music-library input[type=checkbox]{accent-color:var(--sh-orange);width:1.15rem;height:1.15rem;vertical-align:middle}
</style>
<div class="music-library">
<h1>{{ __('library.title') }}</h1>
@if($errors->any())<div class="sh-notice" role="alert">{{ $errors->first() }}</div>@endif
<form method="post" action="{{ route('admin.library.audience') }}" class="sh-card">
    @csrf
    <strong>{{ __('library.use') }}</strong>
    <div class="actions">
        @foreach(['off'=>'songs.off','admins'=>'scenes.only','everyone'=>'steps.everyone'] as $key=>$label)
        <button class="sh-btn sh-btn--{{ $audience===$key?'primary':'ghost' }}" aria-pressed="{{ $audience===$key?'true':'false' }}" name="audience" value="{{ $key }}">{{ __($label) }}</button>
        @endforeach
    </div>
</form>
<details class="sh-card" @if(!$pieces || $errors->any()) open @endif>
    <summary>{{ __('library.add') }}</summary>
    <form method="post" action="{{ route('admin.library.store') }}" enctype="multipart/form-data">
        @csrf
        <label>{{ __('library.file') }}<input class="sh-input" type="file" name="recording" required accept=".mp3,.wav"></label>
        <label>{{ __('library.name') }}<input class="sh-input" name="name" dir="auto" required maxlength="120" value="{{ old('name') }}"></label>
        <label>{{ __('ui.studio.music_style_label') }}
            <select class="sh-input" name="style">@foreach($styles as $key=>$label)<option value="{{ $key }}" @selected(old('style')===$key)>{{ $label }}@if(\App\Services\MusicGuide::locked($key)) · {{ __('library.locked') }}@endif</option>@endforeach</select>
        </label>
        <label>{{ __('library.permission') }}<input name="permission" class="sh-input" required dir="auto" maxlength="160" value="{{ old('permission') }}"></label>
        <label>{{ __('library.date') }}<input type="date" name="date" max="{{ today()->toDateString() }}" required class="sh-input" value="{{ old('date') }}"></label>
        <label><input type="checkbox" name="rights" required> {{ __('library.rights') }}</label>
        <label><input type="checkbox" name="instrumental"> {{ __('library.already') }}</label>
        <button class="sh-btn sh-btn--primary">{{ __('library.add') }}</button>
    </form>
</details>
@foreach(array_reverse($pieces,true) as $id=>$piece)
<section class="sh-card">
    <h2 dir="auto">{{ $piece['name'] }}</h2>
    @if(\App\Services\MusicGuide::locked($piece['style']))<p>{{ __('library.locked') }}</p>@endif
    <div>{{ $styles[$piece['style']] ?? '—' }} · {{ __('library.'.$piece['state']) }} @if($piece['state']==='approved') · {{ __('interface_admin.'.($piece['on']?'on':'off')) }} @endif</div>
    <small>{{ __('library.permission') }} · <bdi>{{ $piece['permission'] }}</bdi> · {{ $piece['date'] }}</small>
    <label>{{ __('library.original') }}<audio controls preload="none" src="{{ route('admin.library.audio',[$id,'original']) }}"></audio></label>
    @unless(in_array($piece['state'],['pending','failed']))
    <label>{{ __('library.music') }}<audio data-music controls preload="none" src="{{ route('admin.library.audio',[$id,'music']) }}"></audio></label>
    @if($piece['review'])<p>{{ __('library.check') }}</p>@endif
    <form method="post" action="{{ route('admin.library.update',$id) }}">
        @csrf
        <div class="actions">
        @if($piece['state']==='approved')
            <button name="action" value="{{ $piece['on']?'off':'on' }}" class="sh-btn sh-btn--ghost">{{ __('interface_admin.'.($piece['on']?'off':'on')) }}</button>
        @else
            <button name="action" value="approve" class="sh-btn sh-btn--primary">{{ __('library.good') }}</button>
        @endif
        <button name="action" value="reject" class="sh-btn sh-btn--ghost">{{ __('library.bad') }}</button>
        </div>
    </form>
    <form method="post" action="{{ route('admin.library.update',$id) }}">
        @csrf
        <label>{{ __('library.mode') }}<select name="mode" class="sh-input">
            @foreach(['style','direct'] as $mode)<option value="{{ $mode }}" @selected($piece['mode']===$mode)>{{ __('library.'.$mode) }}</option>@endforeach
        </select></label>
        <label @if($piece['mode']==='direct') hidden @endif>{{ __('library.start') }}
            <input name="start" type="number" class="sh-input" min="0" max="{{ max(0,$piece['seconds']-30) }}" required value="{{ $piece['ghazal_start'] ?? $piece['start'] }}">
        </label>
        <button name="action" value="save" class="sh-btn sh-btn--ghost">{{ __('admin_settings.save') }}</button>
    </form>
    @endunless
    <details><summary>{{ __('internal_songs.delete') }}</summary>
        <form method="post" action="{{ route('admin.library.update',$id) }}">
            @csrf
            <label><input type="checkbox" name="confirm" required> {{ __('library.confirm') }}</label>
            <button name="action" value="delete" class="sh-btn sh-btn--ghost">{{ __('internal_songs.delete') }}</button>
        </form>
    </details>
</section>
@endforeach
</div>
<script>
for (const section of document.querySelectorAll('.music-library section')) {
    const player = section.querySelector('[data-music]');
    if (!player) continue;
    const mode = section.querySelector('[name=mode]'), start = section.querySelector('[name=start]');
    mode.onchange = () => start.parentNode.hidden = mode.value === 'direct';
    start.onchange = () => { if (start.validity.valid) player.currentTime = Number(start.value); };
    player.onloadedmetadata = () => { if (mode.value === 'style') player.currentTime = Number(start.value); };
}
for (const audio of document.querySelectorAll('.music-library audio')) audio.onplay = () => {
    for (const other of document.querySelectorAll('.music-library audio')) if (other !== audio) other.pause();
};
</script>
@endsection
