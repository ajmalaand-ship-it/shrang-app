@extends('layouts.app')
@section('title', __('create_start.song_question'))
@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow">
    <div class="sh-card">
        <form method="POST" action="{{ route('song-language.store') }}" class="sh-card__body sh-stack">
            @csrf
            <h1 class="sh-heading">{{ __('create_start.song_question') }}</h1>
            <p class="sh-text-muted">{{ __('create_start.song_default_help') }}</p>
            @include('pages.account.song-select')
            <button type="submit" class="sh-btn sh-btn--primary">{{ __('create_start.continue') }}</button>
        </form>
    </div>
</div>
@endsection
