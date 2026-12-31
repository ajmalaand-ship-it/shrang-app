@extends('layouts.app')
@section('title', $state['title'])
@section('head_extra')
@include('pages.studio.partials.actions-assets')
<link rel="stylesheet" href="{{ asset('css/progress.css') }}?v={{ filemtime(public_path('css/progress.css')) }}">
@endsection
@section('content')
@php
$kind = isset($generationJob->request_metadata['narration']) ? 'narration' : $state['kind'];
$duration = $generationJob->request_metadata['requested_duration'] ?? null;
$language = $generationJob->clip->language === 'fa' ? 'fa_af' : $generationJob->clip->language;
@endphp
<section class="shrang-progress" id="shrang-progress" data-private data-status-url="{{ route('studio.job.status', $generationJob) }}" data-state='@json($state)' data-labels="{{ json_encode(array_replace_recursive(__('ui.progress', [], 'en'), __('ui.progress')), JSON_THROW_ON_ERROR) }}">
    @php
        $studioUrl = \App\Services\InterfaceLinks::route('studio.show', $generationJob->request_metadata['studio_change']['source'] ?? $generationJob->clip);
        $ready = isset($generationJob->request_metadata['studio_change']) || $generationJob->clip->status === 'ready' || ($state['status'] === 'done' && !empty($state['result_url']));
    @endphp
    <header class="shrang-progress__header">
        <a class="song-back" data-song-back data-leave data-studio="{{ $studioUrl }}" data-ready-label="{{ __('workspace.back') }}"
           href="{{ $ready ? $studioUrl : \App\Services\InterfaceLinks::route('dashboard') }}">@include('pages.studio.partials.icon', ['icon' => 'back']) <span>{{ __($ready ? 'workspace.back' : 'workspace.songs') }}</span></a>
        <span>{{ $kind === 'narration' ? __('narration.name') : __('ui.progress.kind.'.$kind) }}</span>
    </header>
    <div class="shrang-progress__symbol" data-symbol aria-hidden="true"><div class="shrang-progress__ring"></div><div class="shrang-progress__equalizer">@for($i=0;$i<5;$i++)<i></i>@endfor</div><span data-icon></span></div>
    <h1 data-title>{{ $state['title'] }}</h1>
    <p class="shrang-progress__subtitle" data-ph-sensitive><bdi class="sh-song-text" lang="{{ str_replace('_', '-', $generationJob->clip->language) }}" dir="auto">{{ $generationJob->clip->display_title }}</bdi> · {{ __('ui.progress.languages.'.$language) }}@if($duration && in_array($generationJob->request_metadata['scene_style'] ?? '', ['story_reel','music_video','youtube_video'],true)) · <bdi dir="ltr">{{ sprintf('%d:%02d',intdiv((int)$duration,60),(int)$duration%60) }}</bdi>@elseif($duration) · {{ ($duration >= 60 && (! app()->isLocale('ar') || $duration % 60 === 0)) ? \App\Services\ArabicCount::label('ui.progress.minutes', ['minutes' => $duration / 60]) : \App\Services\ArabicCount::label('ui.progress.length', ['seconds' => $duration]) }}@endif</p>
    <div data-busy>
        @if(isset($generationJob->request_metadata['scene_style']))
            <p>{{ __('scenes.'.$generationJob->request_metadata['scene_style']) }}</p>
        @endif
        <div class="shrang-progress__status"><span data-status role="status">{{ $state['status_text'] }}</span><time data-timer aria-label="{{ __('ui.progress.elapsed') }}">00:00</time></div>
        <div class="shrang-progress__bar" aria-hidden="true"><span></span></div>
    </div>
    <ol class="shrang-progress__stages" aria-label="{{ __('ui.progress.view') }}">
        @if($state['steps'])
            @foreach($state['steps'] as $step)<li data-stage="{{ $step['id'] }}"><span class="shrang-progress__dot"></span>{{ $step['label'] }}</li>@endforeach
        @else
        <li data-stage="queued"><span class="shrang-progress__dot"></span>{{ __('ui.progress.stages.queued') }}</li>
        <li data-stage="generating"><span class="shrang-progress__dot"></span>{{ $state['studio_task'] ?? __($kind === 'narration' ? 'narration.working' : 'ui.progress.composing.'.$kind) }}</li>
        <li data-stage="saving"><span class="shrang-progress__dot"></span>{{ __('ui.progress.stages.saving') }}</li>
        <li data-stage="done"><span class="shrang-progress__dot"></span>{{ __('ui.progress.stages.done') }}</li>
        @endif
    </ol>
    <p data-typical class="shrang-progress__typical" hidden></p>
    <p data-delayed class="shrang-progress__delayed" role="status" hidden>{{ __('ui.progress.delayed') }}</p>
    <div data-failure hidden><p data-failure-message role="alert"></p><a data-failure-help hidden>{{ __('ui.help.how_to_fix') }}</a>@if($state['included_cover'])<p>{{ __('ui.covers.included') }}</p>@endif<p data-released hidden>{{ __('ui.progress.released') }}</p>
        @if($generationJob->user_id === auth()->id())
        @if(isset($generationJob->request_metadata['studio_change']))
            <a class="sh-btn sh-btn--primary sh-btn--full" href="{{ route('progress.edit',$generationJob) }}">{{ __('ui.progress.retry') }}</a>
            <a class="sh-btn sh-btn--ghost sh-btn--full" href="{{ $studioUrl }}">{{ __('workspace.back') }}</a>
        @else
        @if(in_array($kind, ['song','bed'], true))
            <a data-recovery-clips hidden class="sh-btn sh-btn--primary sh-btn--full" href="{{ \App\Services\InterfaceLinks::route('dashboard') }}">{{ __('ui.progress.my_clips') }}</a>
        @endif
        @if(isset($generationJob->request_metadata['scene_style']))
            <a class="sh-btn sh-btn--primary" href="{{ route('studio.show', $generationJob->clip_id) }}#studio-reel-creation">{{ __('scenes.free') }}</a>
        @endif
        <form method="POST" action="{{ route('progress.retry', $generationJob) }}" data-retry hidden>
            @csrf
            @if($kind === 'song' && in_array((int) $duration, [30,60,180], true) && ($generationJob->request_metadata['progress_kind'] ?? 'song') === 'song')
                @php($retryPrice = app(\App\Services\AdminSettingsService::class)->songCreditCost((int) $duration))
                <input type="hidden" name="quoted_cost" value="{{ $retryPrice }}">
                <p>{{ __('recovery.price', ['cost'=>\App\Services\ArabicCount::points($retryPrice, 'ui.home.credits_word')]) }}</p>
            @elseif(in_array($kind, ['song','bed'], true))
                <p>{{ __('recovery.new') }}</p>
            @endif
            <button class="sh-btn sh-btn--primary sh-btn--full" type="submit">{{ __('ui.progress.retry') }}@if(isset($generationJob->request_metadata['scene_style'])) · {{ (int)$generationJob->credits_reserved ? \App\Services\ArabicCount::label('ui.pricing_live.credits', ['credits' => (int)$generationJob->credits_reserved]) : __('ui.pricing_live.free') }}@endif</button></form>
        @if($kind === 'song')
            <div data-known-work hidden>
                @include('pages.progress.known-work', ['jobId' => $generationJob->id])
            </div>
        @endif
        @if($kind === 'narration')
            <a class="sh-btn sh-btn--ghost sh-btn--full" href="{{ \App\Services\InterfaceLinks::route('dashboard') }}">{{ __('ui.progress.my_clips') }}</a>
        @else
            <a data-default-edit style="white-space:normal;height:auto;min-height:44px;line-height:1.45;padding:.7rem" class="sh-btn sh-btn--ghost sh-btn--full" href="{{ route('progress.edit', $generationJob) }}">{{ __('ui.progress.edit.'.$kind) }}</a>
        @endif
        @if(in_array($kind, ['song','bed'], true))
            @include('pages.progress.shortfall', ['jobId'=>$generationJob->id, 'offer'=>$state['failure_presentation']['recovery'] ?? null])
        @endif
        @endif
        @endif
    </div>
    @if($kind === 'song' && $generationJob->user_id === auth()->id() && $state['status'] !== 'failed' && $generationJob->clip->status !== 'failed')
        @include('pages.studio.partials.another-song', ['song' => $generationJob->clip, 'waiting' => $state['status'] !== 'done'])
    @endif
    <a data-open class="sh-btn sh-btn--primary sh-btn--full" hidden>{{ __($kind === 'narration' ? 'ui.dashboard.open_studio' : 'ui.progress.open.'.$kind) }}</a>
    <footer data-busy><p>{{ __('ui.progress.footer') }}</p><a data-leave href="{{ \App\Services\InterfaceLinks::route('dashboard') }}">{{ __('ui.progress.my_clips') }}</a></footer>
    <noscript><a href="{{ route('progress.show', $generationJob) }}">{{ __('ui.progress.view') }}</a></noscript>
</section>
<script src="{{ asset('js/generation-progress.js') }}?v={{ filemtime(public_path('js/generation-progress.js')) }}" defer></script>
@endsection
