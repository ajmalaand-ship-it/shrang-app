@extends('layouts.admin')
@section('title', __('showcase.title'))
@section('content')
<x-admin.side-menu :sections="['homepages', 'permissions']" section="homepages" route="admin.discover.index"
    :targets="['homepages' => 'admin.discover.index', 'permissions' => 'admin.discover.permission-emails']">
<style>
.home-editor [hidden]{display:none!important}
.home-editor select,.home-editor input{width:100%;min-height:44px}
.home-editor header,.pick-row,.pick-actions{display:flex;align-items:center;flex-wrap:wrap;gap:8px}
.home-editor header{justify-content:space-between;position:sticky;top:0;z-index:2;background:#16130f;padding-block:10px}
.home-editor h3{margin:0;font-size:1rem}
.pick-row{border-bottom:1px solid #ffffff1c;padding:10px 0}
.pick-title{flex:1 1 145px;min-width:0;overflow-wrap:anywhere}
.pick-actions{margin-inline-start:auto}
.home-editor button{min-height:40px;min-width:40px}
.home-editor .pick-actions button{font-size:16px;color:#eddfcf}
.home-editor button:disabled{opacity:.4;cursor:default}
.home-editor [data-shelf]{max-height:55vh;overflow:auto}
.home-editor [role=status]{color:var(--sh-orange-light)}
</style>
<div class="sh-stack home-editor" data-admin-media-preview data-homepage="{{ route('admin.discover.homepage') }}"
     data-current="{{ json_encode($current) }}" data-limit="{{ App\Services\HomepageContent::EXAMPLE_LIMIT }}"
     data-pending="{{ __('showcase.pending') }}" data-error="{{ __('showcase.save_error') }}"
     data-saved="{{ __('showcase.saved') }} ✓" data-search-error="{{ __('showcase.search_error') }}">
    <form method="GET" action="{{ route('admin.discover.index') }}">
        <label>{{ __('showcase.language') }}
            <select class="sh-input" name="homepage" onchange="this.form.requestSubmit()">
                @foreach($scopes as $code => $label)
                    <option value="{{ $code }}" @selected($scope === $code)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </form>
    <header>
        <h3>{{ __('showcase.current') }} <small data-count></small></h3>
        <span role="status"></span>
        <button type="button" class="sh-btn sh-btn--primary" data-save>{{ __('showcase.save') }}</button>
    </header>
    <div data-picks></div>
    <small class="sh-text-muted">{{ __('showcase.automatic') }}</small>
    <h3>{{ __('showcase.picker') }}</h3>
    <input class="sh-input" type="search" maxlength="100" placeholder="{{ __('showcase.search') }}" aria-label="{{ __('showcase.search') }}">
    <div data-shelf>
        @foreach($songs as $clip)
            <div class="pick-row" data-id="{{ $clip->id }}">
                <button type="button" class="sh-btn sh-btn--ghost" data-preview="{{ route('admin.discover.preview', $clip->mediaAssets->first()) }}"
                        data-preview-title="{{ $clip->display_title }}" aria-label="{{ __('showcase.preview_title', ['title' => $clip->display_title]) }}">▶</button>
                <div class="pick-title"><bdi>{{ $clip->display_title }}</bdi><br>
                    <small class="sh-text-muted">{{ $scopes[$clip->language === 'fa' ? 'fa_af' : $clip->language] ?? $clip->language }} ·
                        {{ in_array($clip->user->role, App\Models\User::SHOWCASE_TEAM_ROLES, true) ? __('showcase.shrang') : $clip->user->name }}</small>
                </div>
                <button type="button" class="sh-btn sh-btn--ghost" data-action="add">{{ __('showcase.add') }}</button>
                <div class="pick-actions" hidden>
                    <button type="button" class="sh-btn sh-btn--ghost" data-action="up" aria-label="{{ __('showcase.move_up') }}">↑</button>
                    <button type="button" class="sh-btn sh-btn--ghost" data-action="down" aria-label="{{ __('showcase.move_down') }}">↓</button>
                    <button type="button" class="sh-btn sh-btn--ghost" data-action="remove">{{ __('showcase.remove') }}</button>
                </div>
            </div>
        @endforeach
        <p data-empty>{{ __('showcase.empty_picker') }}</p>
    </div>
    @include('pages.admin.partials.media-preview')
</div>
</x-admin.side-menu>
<script src="{{ asset('js/admin-showcase.js') }}?v={{ filemtime(public_path('js/admin-showcase.js')) }}" defer></script>
@endsection
