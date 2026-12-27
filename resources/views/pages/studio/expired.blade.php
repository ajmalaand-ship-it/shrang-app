@extends('layouts.app')
@section('title', __('seo.titles.studio_title', ['title' => $clip->display_title]))
@section('content')
@include('pages.studio.partials.actions-assets')
<div class="sh-page-wrap sh-page-wrap--narrow">
    <p><a data-song-back class="song-back" href="{{ \App\Services\InterfaceLinks::route('dashboard') }}">@include('pages.studio.partials.icon', ['icon' => 'back']) <span>{{ __('workspace.songs') }}</span></a></p>
    <h1 class="sh-heading{{ ($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true)) ? ' sh-song-text' : '' }}"@if(($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true))) lang="{{ str_replace('_', '-', $clip->language) }}"@endif dir="auto">{{ $clip->display_title }}</h1>
    <x-clip-file-expiry :clip="$clip" />
    @if($clip->lyrics_input)
        <h2 class="sh-heading--sm">{{ __('ui.studio.timeline_lyrics') }}</h2>
        <p class="sh-song-text" lang="{{ str_replace('_', '-', $clip->language) }}" dir="auto" style="white-space:pre-wrap;">{{ $clip->lyrics_input }}</p>
    @endif
    @if(session('success'))<p class="sh-notice sh-notice--success">{{ session('success') }}</p>@endif
    @if(session('error'))<p class="sh-notice sh-notice--danger">{{ session('error') }}</p>@endif
    <form class="sh-field" method="POST" action="{{ route('studio.rename', $clip) }}">
        @csrf
        @method('PATCH')
        <label class="sh-label" for="expired-clip-title">{{ __('ui.studio.clip_name_label') }}</label>
        <input class="sh-input" id="expired-clip-title" name="title" maxlength="200" required value="{{ old('title', $clip->title) }}">
        @error('title')<p class="sh-field-error">{{ $message }}</p>@enderror
        <button class="sh-btn sh-btn--primary" type="submit">{{ __('ui.studio.save_name') }}</button>
    </form>
    <form method="POST" action="{{ route('studio.delete', $clip) }}"
        onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, @js(__('ui.studio.delete_clip_confirm')))">
        @csrf
        @method('DELETE')
        <button class="sh-btn sh-btn--danger" type="submit">{{ __('ui.studio.delete_clip_btn') }}</button>
    </form>
</div>
@endsection
