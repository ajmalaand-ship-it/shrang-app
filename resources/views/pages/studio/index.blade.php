@extends('layouts.app')
@section('title', __('seo.titles.studio_title', ['title' => $clip->display_title]))

@section('head_extra')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="{{ asset('css/studio.css') }}?v={{ filemtime(public_path('css/studio.css')) }}">
<link rel="stylesheet" href="{{ asset('css/song-covers.css') }}?v={{ filemtime(public_path('css/song-covers.css')) }}">
<script src="{{ asset('js/song-covers.js') }}?v={{ filemtime(public_path('js/song-covers.js')) }}" defer></script>
@endsection

@section('content')
@if($errors->has('accept_legal'))
    <p class="sh-notice sh-notice--danger" role="alert">{{ $errors->first('accept_legal') }}</p>
@endif
@php
$langNames    = ['ps'=>__('ui.progress.languages.ps'),'fa_af'=>__('ui.progress.languages.fa_af'),'fa_ir'=>__('ui.progress.languages.fa_ir'),'fa'=>__('ui.progress.languages.fa_af'),'ur'=>__('ui.progress.languages.ur'),'ar'=>__('ui.progress.languages.ar'),'hi'=>__('ui.progress.languages.hi'),'en'=>__('ui.progress.languages.en')];
$langLabel    = $langNames[$clip->language] ?? strtoupper($clip->language);
$typeLabel    = __('ui.media_display.song');
if ($audioAsset) {
    if ($audioAsset->type === 'bed_audio')          $typeLabel = __('ui.product.background_music');
    elseif ($audioAsset->type === 'uploaded_audio') $typeLabel = __('ui.media_display.uploaded_audio');
}
$isRtl        = in_array($clip->language, ['ps','fa','fa_af','fa_ir','ur','ar']);
$displayTitle = $clip->display_title;
@endphp

<div class="studio-wrap">
@if($showGooglePasswordReminder ?? false)
    @include('partials.google-password-reminder', ['dismissible' => true])
@endif

{{-- Studio context --}}
<div class="studio-context">
    <a href="{{ route('dashboard') }}" class="sh-btn sh-btn--ghost sh-btn--sm">{{ __('ui.studio.back_my_clips') }}</a>
    <div class="studio-context__text">
        <span class="studio-context__label">{{ __('ui.studio.heading') }}</span>
        <span class="studio-context__sub">{{ __('ui.studio.context_sub') }}</span>
    </div>
</div>

{{-- ═══════════════════ NOTIFICATIONS (unified) ═══════════════════ --}}
<div id="studio-notifications" class="studio-notifications">
    @if(session('success'))
        <div id="studio-flash-success" class="sh-notice sh-notice--success studio-notice">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="sh-notice sh-notice--danger studio-notice">{{ session('error') }}</div>
    @endif
    @if(session('warning'))
        <div class="sh-notice sh-notice--warning studio-notice">{{ session('warning') }}</div>
    @endif
    @if(session('info'))
        <div class="sh-notice sh-notice--info studio-notice">{{ session('info') }}</div>
    @endif
    @if($errors->has('credits'))
        <div class="sh-notice sh-notice--danger studio-notice">{{ $errors->first('credits') }}
            @if(session('generation_error_help')) <a href="{{ session('generation_error_help') }}">{{ __('ui.help.how_to_fix') }}</a> @endif
        </div>
    @endif
    @if($errors->has('reel'))<p class="sh-notice sh-notice--warning" role="alert">{{ $errors->first('reel') }}</p>@endif
    <x-clip-file-expiry :clip="$clip" :retention="$fileRetention"
        :download="$clip->allow_download ? $audioAsset?->download_url : null" />
    <div id="audio-regeneration-ready" class="sh-notice sh-notice--success studio-notice" style="display:none;">{{ __('ui.studio_text_labels.your_regenerated_audio_is_ready') }}</div>
    <div id="audio-regeneration-failed" class="sh-notice sh-notice--danger studio-notice" style="display:none;">{{ __('ui.studio_text_labels.audio_regeneration_could_not_be_completed_your') }}</div>
    {{-- cover generation error (shown by polling JS) lives here so errors are not buried --}}
    <div id="cover-gen-error" class="sh-notice sh-notice--danger studio-notice" style="display:none;">{{ __('ui.studio.cover_gen_error') }}</div>
</div>
<script>
(function(){
    var key = 'shrang.audio-regeneration-result.{{ $clip->id }}';
    var result = null;
    try {
        result = window.sessionStorage.getItem(key);
        window.sessionStorage.removeItem(key);
    } catch (e) {}
    var notice = result === 'done'
        ? document.getElementById('audio-regeneration-ready')
        : (result === 'failed' ? document.getElementById('audio-regeneration-failed') : null);
    if (notice) notice.style.display = '';
})();
</script>

{{-- ═══════════════════ PROCESSING ═══════════════════ --}}
@if($clip->status === 'processing')
<p class="sh-text-muted">{{ __('ui.progress.processing') }} @if($latestJob)<a href="{{ route('progress.show', $latestJob) }}">{{ __('ui.progress.view') }}</a>@endif</p>

{{-- ═══════════════════ FAILED ═══════════════════ --}}
@elseif($clip->status === 'failed')
<div class="sh-card">
    <div class="sh-card__body studio-failed">
        <div class="studio-failed__icon">&#9888;</div>
        <h2 class="studio-failed__heading">{{ __('ui.studio.failed_heading') }}</h2>
        <p class="studio-failed__body">{{ __('ui.studio.failed_body') }}</p>
        <p class="studio-failed__reason">{{ __($failurePresentation['reason_key']) }}</p>
        <a href="{{ $failurePresentation['help_url'] }}">{{ __('ui.help.how_to_fix') }}</a>
        @if($failurePresentation['billing_key'])
        <p class="studio-failed__billing">{{ $failurePresentation['billing_key'] }}</p>
        @endif
        <p class="studio-failed__suggestion">{{ __('ui.studio.failed_suggestion') }}</p>
        <div class="studio-failed__actions">
            <a href="{{ route('create') }}" class="sh-btn sh-btn--primary">{{ __('ui.studio.failed_create_new') }}</a>
            <form method="POST" action="{{ route('studio.delete', $clip) }}" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, '{{ __('ui.studio.delete_clip_confirm') }}')">
                @csrf
                @method('DELETE')
                <button type="submit" class="sh-btn sh-btn--ghost">{{ __('ui.studio.failed_delete') }}</button>
            </form>
        </div>
    </div>
</div>

{{-- ═══════════════════ READY ═══════════════════ --}}
@else


{{-- CREATION STATE TIMELINE --}}
@php
    $audioState = $audioAsset ? 'done' : ($clip->status === 'processing' ? 'processing' : 'missing');
    if ($coverAsset) { $coverState = 'done'; }
    elseif ($songCoverState['automatic_pending'] || (isset($coverJob) && $coverJob && in_array($coverJob->status, ['pending','running']))) { $coverState = 'processing'; }
    elseif (isset($coverJob) && $coverJob && $coverJob->status === 'failed' && ($coverJob->request_metadata['cover_mode'] ?? null) !== 'automatic') { $coverState = 'failed'; }
    else { $coverState = 'missing'; }
    if ($reel) { $reelState = 'done'; }
    elseif (isset($reelJob) && $reelJob && in_array($reelJob->status, ['pending','running'])) { $reelState = 'processing'; }
    elseif (isset($reelJob) && $reelJob && $reelJob->status === 'failed') { $reelState = 'failed'; }
    else { $reelState = 'missing'; }
    $stateLabels = ['done'=>__('ui.studio.state_done'),'processing'=>__('ui.studio.state_processing'),'failed'=>__('ui.studio.state_failed'),'missing'=>__('ui.studio.state_missing')];
    $videoState = ($uploadedVideoEnabled && $uploadedVideo) ? 'done' : 'missing';
    $assetStatusLabels = [
        'audio' => $audioState === 'done' ? __('ui.studio.asset_ready') : $stateLabels[$audioState],
        'cover' => $coverState === 'done' ? __('ui.studio.asset_generated') : $stateLabels[$coverState],
        'reel' => $reelState === 'done' ? __('ui.studio.asset_created') : ($reelState === 'missing' ? __('ui.studio.asset_not_created') : $stateLabels[$reelState]),
        'video' => $videoState === 'done' ? __('ui.studio.asset_uploaded') : __('ui.studio.asset_not_uploaded'),
    ];
@endphp
<div class="studio-timeline">
    <div class="studio-timeline__step studio-timeline__step--done">
        <div class="studio-timeline__dot"></div>
        <span class="studio-timeline__label">{{ __('ui.studio.timeline_lyrics') }}</span>
        <span class="studio-timeline__state">{{ __('ui.studio.state_done') }}</span>
    </div>
    <div class="studio-timeline__line studio-timeline__line--done"></div>
    <div class="studio-timeline__step studio-timeline__step--{{ $audioState }}">
        <div class="studio-timeline__dot"></div>
        <span class="studio-timeline__label">{{ __('ui.studio.timeline_audio') }}</span>
        <span class="studio-timeline__state">{{ $stateLabels[$audioState] }}</span>
    </div>
    <div class="studio-timeline__line {{ $audioState === 'done' ? 'studio-timeline__line--done' : '' }}"></div>
    <div class="studio-timeline__step studio-timeline__step--{{ $coverState }}" data-cover-timeline>
        <div class="studio-timeline__dot"></div>
        <span class="studio-timeline__label">{{ __('ui.studio.timeline_cover') }}</span>
        <span class="studio-timeline__state">{{ $stateLabels[$coverState] }}</span>
    </div>
    <div class="studio-timeline__line {{ $coverState === 'done' ? 'studio-timeline__line--done' : '' }}" data-cover-timeline-line></div>
    <div class="studio-timeline__step studio-timeline__step--{{ $reelState }}">
        <div class="studio-timeline__dot"></div>
        <span class="studio-timeline__label">{{ __('ui.studio.timeline_reel') }}</span>
        <span class="studio-timeline__state">{{ $stateLabels[$reelState] }}</span>
    </div>
</div>
<p class="studio-video-help" style="margin-top:0.75rem;">{{ __('ui.studio.timeline_help') }}</p>

{{-- ASSET STATUS STRIP --}}
<div class="studio-asset-strip" aria-label="{{ __('ui.studio_text_labels.studio_asset_status') }}">
    <button type="button" class="studio-asset-card studio-asset-card--{{ $audioState }}" onclick="studioJumpToAsset('studio-main-asset')">
        <span class="studio-asset-card__icon"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg></span>
        <span class="studio-asset-card__dot"></span>
        <span class="studio-asset-card__body">
            <span class="studio-asset-card__label">{{ __('ui.studio.asset_audio') }}</span>
            <span class="studio-asset-card__status">{{ $assetStatusLabels['audio'] }}</span>
        </span>
    </button>

    <button type="button" class="studio-asset-card studio-asset-card--{{ $coverState }}" data-cover-asset-card onclick="studioJumpToAsset('studio-cover')">
        <span class="studio-asset-card__icon"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg></span>
        <span class="studio-asset-card__dot"></span>
        <span class="studio-asset-card__body">
            <span class="studio-asset-card__label">{{ __('ui.studio.asset_cover') }}</span>
            <span class="studio-asset-card__status">{{ $assetStatusLabels['cover'] }}</span>
        </span>
    </button>

    <button type="button" class="studio-asset-card studio-asset-card--{{ $reelState }}" onclick="studioJumpToAsset('studio-reel-creation')">
        <span class="studio-asset-card__icon"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12" y2="18.01"/><line x1="9" y1="7" x2="15" y2="7"/></svg></span>
        <span class="studio-asset-card__dot"></span>
        <span class="studio-asset-card__body">
            <span class="studio-asset-card__label">{{ __('ui.studio.asset_reel') }}</span>
            <span class="studio-asset-card__status">{{ $assetStatusLabels['reel'] }}</span>
        </span>
    </button>

    @if($uploadedVideoEnabled)
    <button type="button" class="studio-asset-card studio-asset-card--{{ $videoState }}" onclick="studioJumpToAsset('studio-video')">
        <span class="studio-asset-card__icon"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="2" y="7" width="15" height="10" rx="2"/><polygon points="23 7 17 12 23 17 23 7"/></svg></span>
        <span class="studio-asset-card__dot"></span>
        <span class="studio-asset-card__body">
            <span class="studio-asset-card__label">{{ __('ui.studio.asset_video') }}</span>
            <span class="studio-asset-card__status">{{ $assetStatusLabels['video'] }}</span>
        </span>
    </button>
    @endif
</div>




{{-- CLIP HERO --}}
@include('pages.studio.partials.covers')
<div class="studio-hero__identity">
    <h1 class="studio-hero__title" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">{{ $displayTitle }}</h1>
    <div class="studio-badge-row studio-badge-row--clean">
        <span class="studio-meta-pill">{{ $langLabel }}</span>
        <span class="studio-meta-pill">{{ $typeLabel }}</span>
        <span class="studio-meta-pill studio-meta-pill--ready">{{ __('ui.clip_status.'.$clip->status) }}</span>
    </div>
</div>
<div class="studio-hero studio-hero--figma" id="studio-main-asset">

    {{-- Visual: reel > cover > placeholder --}}
    <div class="studio-hero__cover studio-hero__visual {{ !$reel ? 'studio-hero__visual--cover-moved' : '' }}">
        @if($reel)
            <div class="studio-reel-player" id="studio-reel-player" onclick="studioReelToggle()">
                <video class="studio-hero__reel-preview" id="studioReelVideo" src="{{ $reel->delivery_url }}" preload="metadata" playsinline loop></video>
                <div class="studio-reel-badge">{{ __('ui.home.badge_reel') }}</div>
                <button class="studio-reel-play-btn" id="studioReelPlayBtn" type="button" aria-label="{{ __('ui.common.play') }}" onclick="event.stopPropagation();studioReelToggle()">
                    <svg id="studioReelIconPlay" viewBox="0 0 24 24" fill="white" width="18" height="18"><polygon points="5,3 19,12 5,21"/></svg>
                    <svg id="studioReelIconPause" viewBox="0 0 24 24" fill="white" width="18" height="18" style="display:none"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
                </button>
                <button class="studio-reel-fullscreen-btn" id="studioReelFullscreen" type="button" hidden
                    aria-label="{{ __('ui.studio.reel_fullscreen') }}" title="{{ __('ui.studio.reel_fullscreen') }}"
                    aria-controls="studioReelVideo" data-exit-label="{{ __('ui.studio.reel_exit_fullscreen') }}">
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M9 4H4v5m11-5h5v5M4 15v5h5m11-5v5h-5"/>
                    </svg>
                </button>
                <div class="studio-reel-progress-wrap">
                    <div class="studio-reel-progress-bar" id="studioReelBar">
                        <div class="studio-reel-progress-fill" id="studioReelFill" style="width:0%"></div>
                    </div>
                    <span class="studio-reel-duration" id="studioReelTime" dir="ltr">0:00</span>
                </div>
            </div>
        @elseif($coverAsset)
            <img src="{{ $coverAsset->delivery_url }}" alt="{{ $displayTitle }}" class="studio-hero__cover-img">
        @else
            <div class="studio-hero__cover-placeholder">
                <span class="studio-hero__cover-icon">&#9834;</span>
                <span class="studio-hero__cover-text">{{ __('ui.studio.no_cover_yet') }}</span>
            </div>
        @endif
    </div>

    {{-- Action card --}}
    <div class="studio-hero__panel studio-hero__panel-card">

        @if($audioAsset)
        <div class="sh-audio-player studio-hero__audio {{ $reel ? 'studio-hero__audio--hidden' : '' }}" id="studioPlayer">
            <p class="sh-audio-player__label">{{ __('ui.studio.listen_to', ['type' => __('ui.studio.type_' . ($audioAsset && $audioAsset->type === 'bed_audio' ? 'bed' : 'song'))]) }}</p>
            <div class="sh-audio-player__ui">
                <button class="sh-audio-player__playbtn" id="studioPlayBtn" aria-label="{{ __('ui.common.play') }}">
                    <svg id="studioIconPlay" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
                    <svg id="studioIconPause" viewBox="0 0 24 24" fill="currentColor" style="display:none;" aria-hidden="true"><path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/></svg>
                </button>
                <div class="sh-audio-player__progress-wrap">
                    <div class="sh-audio-player__bar" id="studioBar" role="slider" aria-label="{{ __('ui.player_text_labels.seek') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" tabindex="0">
                        <div class="sh-audio-player__bar-fill" id="studioFill"></div>
                        <div class="sh-audio-player__bar-thumb" id="studioThumb"></div>
                    </div>
                </div>
                <span class="sh-audio-player__time" id="studioTime" dir="ltr">0:00 / 0:00</span>
            </div>
            <audio id="studioAudio" class="sh-audio-player__native" controls>
                <source src="{{ $audioAsset->delivery_url }}" type="{{ $audioAsset->mime_type ?? 'audio/mpeg' }}">
            </audio>
        </div>
        @else
            <div class="sh-notice sh-notice--info studio-hero__no-audio">{{ __('ui.studio.no_audio_yet') }}</div>
        @endif

        <div class="studio-hero__actions studio-hero__actions--figma">
            @if(isset($reelJob) && $reelJob && in_array($reelJob->status, ['pending', 'running']))
                <span class="studio-hero-status-pill studio-hero-status-pill--processing">{{ __('ui.studio.creating_reel') }}</span>
                <button type="button" class="sh-btn sh-btn--primary studio-hero__action-primary studio-hero__action--muted" disabled>{{ __('ui.studio.creating_reel') }}</button>
                <p class="studio-hero__action-hint">{{ __('ui.studio.page_updates_auto') }}</p>

            @elseif($reel && $clip->allow_download)
                <span class="studio-hero-status-pill studio-hero-status-pill--ready">{{ __('ui.studio.reel_ready_label') }}</span>
                <a href="{{ $reel->download_url }}" download class="sh-btn sh-btn--primary studio-hero__action-primary">{{ __('ui.studio.download_reel') }}</a>
                <a href="#studio-reel-creation" class="sh-btn sh-btn--ghost studio-hero__action-secondary" onclick="studioJumpToAsset('studio-reel-creation');return false;">{{ __('ui.studio.manage_reel') }}</a>

            @elseif($coverAsset)
                <span class="studio-hero-status-pill studio-hero-status-pill--next">{{ __('ui.studio.next_create_reel') }}</span>
                <a href="#studio-reel-creation" class="sh-btn sh-btn--primary studio-hero__action-primary" onclick="studioJumpToAsset('studio-reel-creation');return false;">{{ __('ui.studio.go_to_reel') }}</a>

            @else
                <span class="studio-hero-status-pill studio-hero-status-pill--next">{{ __('ui.studio.next_prepare_cover') }}</span>
                <a href="#studio-cover" class="sh-btn sh-btn--primary studio-hero__action-primary" onclick="studioJumpToAsset('studio-cover');return false;">{{ __('ui.studio.go_to_cover') }}</a>
                <a href="#studio-reel-creation" class="sh-btn sh-btn--ghost studio-hero__action-secondary" onclick="studioJumpToAsset('studio-reel-creation');return false;">{{ __('ui.studio.skip_cover') }}</a>
            @endif

            <div class="studio-hero__secondary-grid">
                @if($audioAsset && $clip->allow_download)
                    <a href="{{ $audioAsset->download_url }}" download class="sh-btn sh-btn--ghost studio-hero__action-secondary">↓ {{ __('ui.studio.download_mp3') }}</a>

                    @if($audioAsset->type !== 'uploaded_audio')
                        @if(isset($audioJob) && $audioJob)
                            <button type="button" class="sh-btn sh-btn--ghost studio-hero__action-secondary" disabled>{{ __('ui.studio.regenerating_audio') }}</button>
                        @else
                            <a href="#studio-audio-regenerate" class="sh-btn sh-btn--ghost studio-hero__action-secondary" onclick="studioJumpToAsset('studio-audio-regenerate');return false;">↺ {{ __('ui.studio.regenerate_audio') }}</a>
                        @endif
                    @endif
                @endif

                @if($clip->status === 'ready')
                    <form method="POST" action="{{ route('studio.share', $clip) }}" class="studio-share-form" style="display:contents" target="_blank" onsubmit="return studioOpenSharedPlayer(this)">
                        @csrf
                        <button type="button" class="sh-btn sh-btn--ghost studio-hero__action-secondary" onclick="studioShare(this)" @disabled($clip->moderation_status !== 'active')>{{ __('ui.studio.copy_link') }}</button>
                        <button type="submit" class="sh-btn sh-btn--ghost studio-hero__action-secondary" @disabled($clip->moderation_status !== 'active')>{{ __('ui.studio_text_labels.open_player') }}</button>
                    </form>
                    <form id="studio-stop-sharing" method="POST" action="{{ route('studio.share.stop', $clip) }}"
                          @if($clip->moderation_status !== 'active' || (!$clip->share_token && $clip->visibility !== 'public')) hidden @endif
                          onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, @js(__('ui.sharing.confirm_stop')))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="sh-btn sh-btn--ghost studio-hero__action-secondary">{{ __('ui.sharing.stop') }}</button>
                    </form>
                    @if(app(\App\Services\LegalSettings::class)->enabled() && (string) auth()->id() === (string) $clip->user_id)
                        <form method="POST" action="{{ route('studio.feature-permission', $clip) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="allow_shrang_feature" value="0">
                            <label class="sh-text">
                                <input type="checkbox" role="switch" name="allow_shrang_feature" value="1" @checked($clip->allow_shrang_feature)>
                                {{ __('ui.legal.permission') }}
                            </label>
                            <button type="submit" class="sh-btn sh-btn--ghost sh-btn--sm">{{ __('ui.common.save') }}</button>
                        </form>
                    @endif
                @endif
            </div>


        </div>

    </div>
</div>

{{-- CLIP SETTINGS --}}
<div class="studio-settings-card" data-clip-settings-label="{{ __('ui.studio.clip_settings') }}">
    <form method="POST" action="{{ route('studio.rename', $clip) }}" class="studio-settings-form studio-settings-form--name">
        @csrf
        @method('PATCH')

        <div class="studio-settings-field">
            <label class="sh-label">
                {{ __('ui.studio.clip_name_label') }}
                <span class="studio-optional">{{ __('ui.studio.visual_dir_opt') }}</span>
            </label>
            <input type="text" name="title" class="sh-input sh-input--sm" value="{{ $clip->title }}" placeholder="{{ __('ui.studio.name_placeholder') }}">
        </div>

        <button type="submit" class="sh-btn sh-btn--primary sh-btn--sm studio-settings-save studio-settings-save--name">
            {{ __('ui.studio.save_name') }}
        </button>
    </form>

</div>

@if($audioAsset && $audioAsset->type !== 'uploaded_audio')
{{-- AUDIO REGENERATION --}}
<div class="sh-card studio-audio-regenerate-card" id="studio-audio-regenerate">
    <div class="sh-card__header studio-section-header">
        <span class="studio-section-title">
            <svg class="studio-section-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="17" height="17"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
            {{ __('ui.studio.regen_heading') }}
        </span>
    </div>
    <div class="sh-card__body">
        @if(isset($audioJob) && $audioJob)
            <div class="sh-notice sh-notice--info studio-notice">{{ __('ui.progress.processing') }} <a href="{{ route('progress.show', $audioJob) }}">{{ __('ui.progress.view') }}</a></div>
        @else
            <p class="studio-video-help" style="margin-top:0;">{{ __('pages.studio.regen_help') }}</p>

            @php
                $styleOptions = [
                    'ps' => ['pashto_folk'=>__('ui.music_style_labels.pashto_folk'),'attan_wedding'=>__('ui.music_style_labels.attan_wedding'),'rubab_tabla'=>__('ui.music_style_labels.rubab_and_tabla'),'slow_ghazal'=>__('ui.music_style_labels.slow_pashto_ghazal'),'sad_migration'=>__('ui.music_style_labels.sad_migration_song'),'romantic'=>__('ui.music_style_labels.romantic'),'patriotic'=>__('ui.music_style_labels.patriotic'),'modern_emotional'=>__('ui.music_style_labels.modern_emotional')],
                    'fa' => ['classical_persian'=>__('ui.music_style_labels.classical_persian'),'afghan_folk'=>__('ui.music_style_labels.afghan_folk'),'ghazal'=>__('ui.music_style_labels.ghazal'),'pop'=>__('ui.music_style_labels.modern_pop'),'romantic'=>__('ui.music_style_labels.romantic'),'sad'=>__('ui.music_style_labels.sad_and_reflective')],
                    'ur' => ['ghazal'=>__('ui.music_style_labels.ghazal'),'qawwali'=>__('ui.music_style_labels.qawwali'),'classical'=>__('ui.music_style_labels.classical'),'romantic'=>__('ui.music_style_labels.romantic'),'sad'=>__('ui.covers.moods.sad'),'pop'=>__('ui.music_style_labels.modern_pop')],
                    'ar' => ['arabic_classical'=>__('ui.music_style_labels.arabic_classical'),'khaleeji'=>__('ui.music_style_labels.khaleeji'),'romantic'=>__('ui.music_style_labels.romantic'),'sad'=>__('ui.covers.moods.sad'),'pop'=>__('ui.music_style_labels.modern_pop')],
                    'hi' => ['bollywood'=>__('ui.music_style_labels.bollywood'),'classical'=>__('ui.music_style_labels.hindustani_classical'),'folk'=>__('ui.music_style_labels.indian_folk'),'romantic'=>__('ui.music_style_labels.romantic'),'sad'=>__('ui.music_style_labels.sad_and_emotional'),'devotional'=>__('ui.music_style_labels.devotional')],
                    'en' => ['pop'=>__('ui.music_style_labels.pop'),'folk'=>__('ui.music_style_labels.folk'),'rnb'=>__('ui.music_style_labels.r_b_soul'),'cinematic'=>__('ui.create.mood_cinematic'),'acoustic'=>__('ui.music_style_labels.acoustic'),'sad'=>__('ui.music_style_labels.sad_and_emotional')],
                ];
                $currentStyleOptions = $styleOptions[$clip->language] ?? $styleOptions['en'];
            @endphp

            @php
            @endphp
            <form id="audio-regeneration-form" method="POST" action="{{ route('studio.audio.regenerate', $clip) }}"
                  data-regeneration-cost="{{ $regenerationCost }}"
                  data-spendable-balance="{{ $regenerationSpendable }}">
                @csrf
                <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                <div class="sh-field" style="margin-bottom:0.75rem;">
                    <label class="sh-label studio-regen-lyrics-label">{{ __('ui.studio.regen_lyrics_label') }}</label>
                    <textarea name="lyrics" class="sh-textarea {{ $isRtl ? 'sh-textarea--rtl' : 'sh-textarea--ltr' }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}" rows="6">{{ old('lyrics', $clip->lyrics_input) }}</textarea>
                </div>


                <div class="studio-cover-grid">
                    <div class="sh-field">
                        <label class="sh-label">{{ __('ui.studio.music_style_label') }}</label>
                        <div class="sh-radio-group sh-radio-group--pills">
                            <label class="sh-radio">
                                <input type="radio" name="style" value="" checked>
                                <span>{{ __('ui.studio.keep_flexible') }}</span>
                            </label>
                            @foreach($currentStyleOptions as $styleValue => $styleLabel)
                            <label class="sh-radio">
                                <input type="radio" name="style" value="{{ $styleValue }}">
                                <span>{{ $styleLabel }}</span>
                            </label>
                            @endforeach
                        </div>
                    </div>

                    @if($audioAsset->type === 'song_audio')
                    <div class="sh-field">
                        <label class="sh-label">{{ __('ui.studio.voice_pref_label') }}</label>
                        @php
                            $newVoices = app(\App\Services\AdminSettingsService::class)->newVoicesEnabled(auth()->user());
                            $savedVoice = \App\Services\SongVoices::savedFor($audioAsset);
                            $choices = $newVoices ? \App\Services\SongVoices::values() : \App\Services\SongVoices::LEGACY;
                            if (!in_array($savedVoice, $choices, true)) $choices[] = $savedVoice;
                        @endphp
                        <div class="sh-radio-group sh-radio-group--pills">
                            @foreach($choices as $voice)
                                <label class="sh-radio">
                                    <input type="radio" name="voice" value="{{ $voice }}" @checked(old('voice', $savedVoice) === $voice)>
                                    <span>{{ !$newVoices && in_array($voice, \App\Services\SongVoices::LEGACY, true)
                                        ? __('ui.studio.voice_'.($voice === 'no_preference' ? 'none' : $voice))
                                        : __('ui.voices.options.'.$voice.'.0') }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                    @endif
                </div>

                <div class="sh-field" style="margin-top:0.75rem;">
                    <label class="sh-label">{{ __('ui.studio.creative_dir_label') }} <span class="studio-optional">{{ __('ui.studio.creative_dir_opt') }}</span></label>
                    <input type="text" name="creative_direction" class="sh-input sh-input--sm" placeholder="{{ __('ui.studio.creative_dir_ph') }}">
                </div>

                <div style="margin-top:0.85rem;">
                    @php
                        $threeMinuteRestricted = $audioAsset->type === 'song_audio'
                            && app(\App\Services\SongLengthResolver::class)->forAudio($audioAsset) === 180
                            && ! app(\App\Services\AdminSettingsService::class)->threeMinuteAllowed((string) $clip->language);
                    @endphp
                    <button id="audio-regeneration-open" @disabled($regenerationCost===null || $threeMinuteRestricted) type="button" class="sh-btn sh-btn--primary sh-btn--sm" onclick="studioOpenRegenerationDialog()">{{ __('ui.studio.start_regen') }} @if($regenerationCost!==null) · {{ $regenerationCost===0 ? __('ui.pricing_live.free') : __('ui.pricing_live.credits',['credits'=>$regenerationCost]) }} @endif</button>
                    @if($threeMinuteRestricted)<p role="status">{{ __('ui.studio_text_labels.three_minute_songs_are_unavailable_for_this') }}</p>@elseif($regenerationCost===null)<p role="status">{{ __('ui.pricing_live.duration_unknown') }}</p>@endif
                </div>
                @if($reel)
                <p class="studio-video-help" style="margin-top:0.5rem;font-size:0.8rem;">{{ __('ui.studio.regen_reel_warn') }}</p>
                @endif
            </form>

            <div id="audio-regeneration-dialog-backdrop" class="studio-dialog-backdrop" hidden>
                <section id="audio-regeneration-dialog" class="studio-dialog" role="dialog" aria-modal="true" aria-labelledby="audio-regeneration-dialog-title" aria-describedby="audio-regeneration-dialog-description" tabindex="-1">
                    @if($regenerationSpendable >= $regenerationCost)
                        <h2 id="audio-regeneration-dialog-title" class="studio-dialog__title">{{ __('ui.studio.regenerate_audio') }}</h2>
                        <p id="audio-regeneration-dialog-description" class="studio-dialog__text">{{ __('ui.studio_text_labels.this_will_create_a_new_audio_version') }}</p>
                    @else
                        <h2 id="audio-regeneration-dialog-title" class="studio-dialog__title">{{ __('ui.create_v2.insufficient_title') }}</h2>
                        <p id="audio-regeneration-dialog-description" class="studio-dialog__text">{{ __('ui.studio_text_labels.regenerating_this_audio_requires') }} {{ $regenerationCost }} {{ __('ui.studio_text_labels.credits_you_currently_have') }} {{ $regenerationSpendable }} {{ __('ui.studio_text_labels.credits') }}</p>
                        <p class="studio-dialog__text">{{ __('ui.studio_text_labels.add_credits_to_continue_creating_music') }}</p>
                    @endif

                    <dl class="studio-dialog__credit-summary">
                        <div><dt>{{ __('ui.studio_text_labels.cost') }}</dt><dd>{{ $regenerationCost }} {{ __('ui.home.credits_word') }}</dd></div>
                        <div><dt>{{ __('ui.credits.balance') }}</dt><dd>{{ $regenerationSpendable }} {{ __('ui.home.credits_word') }}</dd></div>
                    </dl>

                    <div class="studio-dialog__actions">
                        @if($regenerationSpendable >= $regenerationCost)
                            <x-legal-acceptance form="audio-regeneration-form" />
                            <button type="submit" form="audio-regeneration-form" class="sh-btn sh-btn--primary" @disabled(app(\App\Services\LegalSettings::class)->needsAcceptance(auth()->user()))>{{ __('ui.studio.regenerate_audio') }}</button>
                            <x-legal-creation-note />
                        @else
                            <a href="{{ route('credits') }}" class="sh-btn sh-btn--primary">{{ __('ui.studio_text_labels.get_more_credits') }}</a>
                        @endif
                        <button type="button" class="sh-btn sh-btn--ghost" onclick="studioCloseRegenerationDialog()">{{ __('ui.common.cancel') }}</button>
                    </div>
                </section>
            </div>
        @endif
    </div>
</div>
@endif


{{-- Cover controls are rendered above the clip hero. --}}
@if($uploadedVideoEnabled)
<div class="sh-card studio-video-card studio-video-card--upload-zone" id="studio-video">
    <div class="sh-card__header studio-section-header">
        <span class="studio-section-title">
            <svg class="studio-section-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="17" height="17"><path d="M23 7l-7 5 7 5V7z"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>
            <span>{{ __('ui.studio.video_heading') }}</span>
        </span>
        <span class="studio-section-status studio-section-status--{{ $videoState }}">
            {{ $assetStatusLabels['video'] }}
        </span>
    </div>

    <div class="sh-card__body">
        <p class="studio-video-help studio-video-help--compact">{{ __('pages.studio.video_help') }}</p>

        @if($uploadedVideo)
            <div class="studio-video-current-panel">
                <video class="studio-video-preview" src="{{ $uploadedVideo->delivery_url }}" controls playsinline muted></video>

                <div class="studio-video-current-info">
                    <div class="studio-cover-current-title">{{ __('ui.studio.video_current_label') }}</div>
                    <p class="studio-cover-current-help">{{ __('pages.studio.video_current_help') }}</p>

                    <div class="studio-video-actions">
                        <form method="POST" action="{{ route('studio.video.upload', $clip) }}" enctype="multipart/form-data" class="studio-video-upload-form">
                            @csrf

                            <input type="file" name="video_file" id="video_file_replace" accept=".mp4,.mov,.webm" class="studio-cover-upload-input js-video-input" data-name-target="video-file-name-replace">

                            <label for="video_file_replace" class="studio-video-upload-zone studio-video-upload-zone--compact">
                                <span class="studio-video-upload-icon">↑</span>
                                <span class="studio-video-upload-title">{{ __('ui.studio.choose_replace_video') }}</span>
                                <span class="studio-video-upload-sub" id="video-file-name-replace">{{ app(\App\Services\UploadPolicy::class)->videoHint() }}</span>
                            </label>

                            <button type="submit" class="sh-btn sh-btn--primary sh-btn--sm studio-video-upload-submit" disabled>
                                {{ __('ui.studio.replace_video_btn') }}
                            </button>
                        </form>

                        <form method="POST" action="{{ route('studio.video.delete', $clip) }}" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, '{{ __('ui.studio.remove_video_confirm') }}');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="sh-btn sh-btn--ghost sh-btn--sm studio-cover-delete-btn">
                                {{ __('ui.studio.remove_video_btn') }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @else
            <form method="POST" action="{{ route('studio.video.upload', $clip) }}" enctype="multipart/form-data" class="studio-video-upload-form studio-video-upload-form--empty">
                @csrf

                <input type="file" name="video_file" id="video_file" accept=".mp4,.mov,.webm" class="studio-cover-upload-input js-video-input" data-name-target="video-file-name">

                <label for="video_file" class="studio-video-upload-zone">
                    <span class="studio-video-upload-icon">↑</span>
                    <span class="studio-video-upload-title">{{ __('ui.studio.video_drop_title') }}</span>
                    <span class="studio-video-upload-sub">
                        {{ app(\App\Services\UploadPolicy::class)->videoHint() }} · <span id="video-file-name">{{ __('ui.studio.video_browse_hint') }}</span>
                    </span>
                </label>

                <button type="submit" class="sh-btn sh-btn--primary sh-btn--sm studio-video-upload-submit" disabled>
                    {{ __('ui.studio.upload_video_btn') }}
                </button>
            </form>
        @endif

        <p id="video-inline-error" class="sh-field-error" style="margin-top:0.5rem; display:none;"></p>
        @error("video_file")
            <p id="video-server-error" class="sh-field-error" style="margin-top:0.5rem;">{{ $message }}</p>
        @enderror
    </div>
</div>
@endif

{{-- REEL CREATION --}}
<p class="studio-video-help" data-reel-price>{{ $pricing['credit_cost_reel']===0 ? __('ui.pricing_live.free') : __('ui.pricing_live.credits',['credits'=>$pricing['credit_cost_reel']]) }} · {{ __('ui.pricing_live.daily',['limit'=>$pricing['reel_daily_limit']]) }}</p>

<style>
.studio-reel-watermark{border:0;padding:0;margin:.75rem 0}
.studio-reel-watermark-name{display:block;margin-top:.5rem}
.studio-reel-watermark:not(:has(input[value="name"]:checked)) .studio-reel-watermark-name{display:none}
.studio-reel-template-thumb{display:block;object-fit:cover;border-radius:.4rem;margin:.3rem auto}
</style>
<div class="sh-card studio-reel-card studio-reel-card--v2" id="studio-reel-creation">
    <div class="sh-card__header studio-section-header">
        <span class="studio-section-title">
            <svg class="studio-section-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="17" height="17"><rect x="6" y="3" width="12" height="18" rx="2"/><path d="M10 7h4"/><path d="M10 17h4"/><path d="M10 11l4 2-4 2v-4z"/></svg>
            {{ __('ui.studio.reel_heading') }}
        </span>
        <span class="studio-section-status studio-section-status--{{ $reelState }}">
            {{ $assetStatusLabels['reel'] }}
        </span>
    </div>

    <div class="sh-card__body">
        @if(isset($reelJob) && $reelJob && in_array($reelJob->status, ['pending', 'running']))
            <div class="sh-notice sh-notice--info studio-notice">{{ __('ui.progress.processing') }} <a href="{{ route('progress.show', $reelJob) }}">{{ __('ui.progress.view') }}</a></div>
        @else
            <p class="studio-video-help studio-reel-intro">{{ __('pages.studio.reel_source_help') }}</p>

            @if(!($reelWatermarkPaid ?? false))
                @include('pages.studio.partials.reel-watermark')
            @endif

            @if(!$coverAsset)
                <div class="sh-notice sh-notice--info studio-notice studio-reel-no-cover">{{ __('ui.studio.no_cover_notice') }}</div>
            @endif
            @if(!empty($lyricTemplates))
                <form method="POST" action="{{ route('studio.reel', $clip) }}" class="studio-hero__reel-form studio-reel-form-v2">
                    @csrf
                    <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                    <span class="studio-reel-style__label">{{ __('ui.studio.reel_from_cover') }}</span>

                    <div class="sh-radio-group studio-reel-style studio-reel-style--cards">
                        @include('pages.studio.partials.lyric-reel-templates')
                    </div>

                    @if($reelWatermarkPaid ?? false)
                        @include('pages.studio.partials.reel-watermark')
                    @endif
                    <button type="submit" class="sh-btn sh-btn--primary sh-btn--sm studio-reel-primary-action">
                        {{ $reel ? __('ui.studio.recreate_from_cover') : __('ui.studio.create_from_cover') }} · {{ $pricing['credit_cost_reel']===0 ? __('ui.pricing_live.free') : __('ui.pricing_live.credits',['credits'=>$pricing['credit_cost_reel']]) }}
                    </button>

                    @if($uploadedVideoEnabled && !$uploadedVideo)
                        <p class="studio-reel-video-note">{{ __('ui.studio.reel_video_note_short') }}</p>
                    @endif
                </form>
            @endif

            @if($uploadedVideoEnabled && $uploadedVideo)
                <form method="POST" action="{{ route('studio.reel', $clip) }}" class="studio-video-reel-form studio-reel-video-form-v2">
                    @csrf
                    <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <input type="hidden" name="source" value="uploaded_video">

                    <span class="studio-reel-style__label">{{ __('ui.studio.reel_from_video') }}</span>
                    <p class="studio-video-help studio-reel-small-help">{{ __('ui.studio.reel_uses_song_audio') }}</p>

                    @if($reelWatermarkPaid ?? false)
                        @include('pages.studio.partials.reel-watermark')
                    @endif
                    <button type="submit" class="sh-btn sh-btn--ghost sh-btn--sm">
                        {{ $reel ? __('ui.studio.recreate_from_video') : __('ui.studio.create_from_video') }} · {{ $pricing['credit_cost_reel']===0 ? __('ui.pricing_live.free') : __('ui.pricing_live.credits',['credits'=>$pricing['credit_cost_reel']]) }}
                    </button>
                </form>
            @endif

            @if($reel)
                <div class="studio-reel-manage-panel">
                    <span class="studio-reel-style__label">{{ __('ui.studio.manage_reel_label') }}</span>

                    <form method="POST" action="{{ route('studio.reel.delete', $clip) }}" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, '{{ __('ui.studio.delete_reel_confirm') }}');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="sh-btn sh-btn--ghost sh-btn--sm studio-cover-delete-btn">
                            {{ __('ui.studio.delete_reel_btn') }}
                        </button>
                    </form>
                </div>
            @endif
        @endif
    </div>
</div>

{{-- LYRICS --}}
@if($clip->lyrics_input && $audioAsset?->type !== 'bed_audio')
<div class="sh-card studio-lyrics-card" id="studio-lyrics">
    <div class="sh-card__header studio-section-header">
        <span class="studio-section-title">
            <svg class="studio-section-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="17" height="17"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
            {{ $isRtl ? __('ui.studio.lyrics_poem_heading') : __('ui.studio.lyrics_heading') }}
        </span>
    </div>
    <div class="sh-card__body">
        <div class="studio-lyrics {{ $isRtl ? 'studio-lyrics--rtl' : 'studio-lyrics--ltr' }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
            {{ $clip->lyrics_input }}
        </div>
    </div>
</div>
@endif

{{-- DETAILS (no heading, muted) --}}
<div class="sh-card studio-details-card">
    <div class="sh-card__body">
        <div class="studio-meta-grid">
            <div class="studio-meta-item">
                <span class="studio-meta-label">{{ __('ui.studio.meta_language') }}</span>
                <span class="studio-meta-value">{{ $langLabel }}</span>
            </div>
            <div class="studio-meta-item">
                <span class="studio-meta-label">{{ __('ui.studio.meta_type') }}</span>
                <span class="studio-meta-value">{{ $typeLabel }}</span>
            </div>
            <div class="studio-meta-item">
                <span class="studio-meta-label">{{ __('ui.studio.meta_status') }}</span>
                <span class="studio-meta-value">{{ __('ui.clip_status.'.$clip->status) }}</span>
            </div>
            <div class="studio-meta-item">
                <span class="studio-meta-label">{{ __('ui.studio.meta_visibility') }}</span>
                <span class="studio-meta-value">{{ __('ui.clip_visibility.'.$clip->visibility) }}</span>
            </div>
            @if($latestJob && $latestJob->credits_charged !== null)
            <div class="studio-meta-item">
                <span class="studio-meta-label">{{ __('ui.studio.meta_credits_used') }}</span>
                <span class="studio-meta-value">{{ $latestJob->credits_charged }}</span>
            </div>
            @endif
            <div class="studio-meta-item">
                <span class="studio-meta-label">{{ __('ui.studio.meta_created') }}</span>
                <span class="studio-meta-value">{{ $clip->created_at->diffForHumans() }}</span>
            </div>
        </div>
    </div>
</div>

{{-- DANGER ZONE --}}
<div class="sh-card studio-danger-card">
    <div class="sh-card__header">{{ __('ui.studio.danger_zone') }}</div>
    <div class="sh-card__body">
        <p class="studio-danger-warning">{{ __('pages.studio.danger_warning') }}</p>
        <div id="studio-delete-wrap">
            <button type="button" class="sh-btn sh-btn--danger" onclick="studioShowDeleteConfirm()">{{ __('ui.studio.delete_clip_btn') }}</button>
        </div>
        <div id="studio-delete-confirm" style="display:none; gap:0.75rem; align-items:center; flex-wrap:wrap;">
            <span style="font-size:0.85rem; color:var(--sh-text-muted);">{{ __('ui.studio.delete_clip_confirm') }}</span>
            <form method="POST" action="{{ route('studio.delete', $clip) }}" style="display:inline;">
                @csrf
                @method('DELETE')
                <button type="submit" class="sh-btn sh-btn--danger sh-btn--sm">{{ __('ui.studio.delete_clip_btn') }}</button>
            </form>
            <button type="button" class="sh-btn sh-btn--ghost sh-btn--sm" onclick="studioHideDeleteConfirm()">{{ __('ui.studio.cancel') }}</button>
        </div>
    </div>
</div>

@endif
</div>


<script>
// ── Upload cover filename display ──────────────────────────────────
var _csub = document.querySelector(".studio-cover-upload-submit"); if(_csub){ var _ci=document.getElementById("cover_file"); if(_ci && _ci.files && _ci.files.length){ _csub.disabled=false; } }
document.getElementById("cover_file") && document.getElementById("cover_file").addEventListener("change", function() {
    var _sub = document.querySelector(".studio-cover-upload-submit");
    if (_sub && this.files && this.files.length) { _sub.classList.add("is-visible"); }
    var name = this.files[0] ? this.files[0].name : @js(__('ui.studio.cover_size_hint'));
    document.getElementById("cover-file-name").textContent = name;
});

// ── Share button ─────────────────────────────────────────────────
async function studioShare(btn) {
    var form = btn.closest('form');
    btn.disabled = true;
    try {
        var response = await fetch(form.action, {method: 'POST', body: new FormData(form), headers: {'Accept': 'application/json'}});
        if (!response.ok) return;
        var data = await response.json();
        document.getElementById('studio-stop-sharing').hidden = false;
        if (navigator.clipboard) {
            try { await navigator.clipboard.writeText(data.url); }
            catch { ShrangDialog.copyLink(data.url, btn); return; }
            var orig = btn.textContent;
            btn.textContent = @js(__('ui.common.copied'));
            setTimeout(function() { btn.textContent = orig; }, 2000);
        } else {
            ShrangDialog.copyLink(data.url, btn);
        }
    } catch { /* A failed link request must never copy an invalid URL. */ }
    finally { btn.disabled = false; }
}

function studioOpenSharedPlayer(form) {
    const player = window.open('about:blank', '_blank');
    if (!player) return true;
    player.opener = null;
    fetch(form.action, {method: 'POST', body: new FormData(form), headers: {'Accept': 'application/json'}})
        .then(async (response) => {
            if (!response.ok) throw new Error('Share link unavailable');
            const {url} = await response.json();
            document.getElementById('studio-stop-sharing').hidden = false;
            player.location.replace(url);
        })
        .catch(() => player.close());
    return false;
}

// ── Custom audio player ──────────────────────────────────────────
(function() {
    var audio   = document.getElementById('studioAudio');
    var playBtn = document.getElementById('studioPlayBtn');
    var iconPlay  = document.getElementById('studioIconPlay');
    var iconPause = document.getElementById('studioIconPause');
    var bar     = document.getElementById('studioBar');
    var fill    = document.getElementById('studioFill');
    var thumb   = document.getElementById('studioThumb');
    var timeEl  = document.getElementById('studioTime');

    if (!audio || !playBtn) return;

    function fmt(s) {
        s = Math.floor(s || 0);
        var m = Math.floor(s / 60);
        var sec = s % 60;
        return m + ':' + (sec < 10 ? '0' : '') + sec;
    }

    function updateBar() {
        var pct = audio.duration ? (audio.currentTime / audio.duration) * 100 : 0;
        fill.style.width  = pct + '%';
        thumb.style.left  = pct + '%';
        if (bar) bar.setAttribute('aria-valuenow', Math.round(pct));
        timeEl.textContent = fmt(audio.currentTime) + ' / ' + fmt(audio.duration);
    }

    function setPlaying(playing) {
        iconPlay.style.display  = playing ? 'none'  : 'block';
        iconPause.style.display = playing ? 'block' : 'none';
        playBtn.setAttribute('aria-label', playing ? @js(__('ui.common.pause')) : @js(__('ui.common.play')));
    }

    playBtn.addEventListener('click', function() {
        if (audio.paused) { audio.play(); } else { audio.pause(); }
    });

    audio.addEventListener('play',  function() { setPlaying(true);  });
    audio.addEventListener('pause', function() { setPlaying(false); });
    audio.addEventListener('ended', function() { setPlaying(false); updateBar(); });
    audio.addEventListener('timeupdate', updateBar);
    audio.addEventListener('loadedmetadata', updateBar);
    audio.addEventListener('durationchange', updateBar);
    if (audio.readyState >= 1) { updateBar(); }

    // Progress bar seeking — mouse
    function seek(e) {
        if (!audio.duration) return;
        var rect = bar.getBoundingClientRect();
        var x    = (e.touches ? e.touches[0].clientX : e.clientX) - rect.left;
        var pct  = Math.max(0, Math.min(1, x / rect.width));
        audio.currentTime = pct * audio.duration;
        updateBar();
    }
    var dragging = false;
    bar.addEventListener('mousedown',  function(e) { dragging = true; seek(e); });
    document.addEventListener('mousemove', function(e) { if (dragging) seek(e); });
    document.addEventListener('mouseup',   function()  { dragging = false; });
    // Touch
    bar.addEventListener('touchstart', function(e) { seek(e); e.preventDefault(); }, { passive: false });
    bar.addEventListener('touchmove',  function(e) { seek(e); e.preventDefault(); }, { passive: false });
    // Keyboard
    bar.addEventListener('keydown', function(e) {
        if (!audio.duration) return;
        if (e.key === 'ArrowRight') { audio.currentTime = Math.min(audio.duration, audio.currentTime + 5); }
        if (e.key === 'ArrowLeft')  { audio.currentTime = Math.max(0, audio.currentTime - 5); }
        updateBar();
    });
})();


// ── Studio expandable cards ─────────────────────────────────────────
(function () {
    var defaults = {
        "studio-audio-regenerate": false,
        "studio-cover": {{ (!$reel && !$coverAsset) ? 'true' : 'false' }},
        "studio-video": false,
        "studio-reel-creation": {{ (!$reel && $coverAsset) ? 'true' : 'false' }},
        "studio-lyrics": false
    };

    function setupCard(id) {
        var card = document.getElementById(id);
        if (!card) return;

        var header = card.querySelector('.sh-card__header');
        var body = card.querySelector('.sh-card__body');
        if (!header || !body) return;

        header.style.cursor = 'pointer';
        header.setAttribute('role', 'button');
        header.setAttribute('tabindex', '0');

        var arrow = document.createElement('span');
        arrow.className = 'studio-card-toggle-arrow';
        arrow.textContent = '›';
        arrow.style.float = 'right';
        arrow.style.transition = 'transform 0.2s ease';
        header.appendChild(arrow);

        function setOpen(open) {
              if (open) {
                  ["studio-audio-regenerate","studio-cover","studio-video","studio-reel-creation","studio-lyrics"].forEach(function(oid) {
                      if (oid === id) return;
                      var oc = document.getElementById(oid);
                      if (!oc) return;
                      var ob = oc.querySelector('.sh-card__body');
                      var oa = oc.querySelector('.studio-card-toggle-arrow');
                      if (ob) ob.style.display = 'none';
                      if (oa) oa.style.transform = '';
                      oc.classList.remove('studio-card--open');
                      var oh = oc.querySelector('.sh-card__header');
                      if (oh) oh.setAttribute('aria-expanded','false');
                  });
              }
            body.style.display = open ? '' : 'none';
            arrow.style.transform = open ? 'rotate(90deg)' : '';
            card.classList.toggle('studio-card--open', open);
            header.setAttribute('aria-expanded', open ? 'true' : 'false');
        }

        if (defaults[id] === true) { setOpen(true); } else { setOpen(false); }

        header.addEventListener('click', function () {
            setOpen(body.style.display === 'none');
        });

        header.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                setOpen(body.style.display === 'none');
            }
        });
    }

    [
        "studio-audio-regenerate",
        "studio-cover",
        "studio-video",
        "studio-reel-creation",
        "studio-lyrics"
    ].forEach(setupCard);

    window.openStudioCard = function (id) {
        var card = document.getElementById(id);
        if (!card) return;

        var header = card.querySelector('.sh-card__header');
        var body = card.querySelector('.sh-card__body');

        if (body && body.style.display === 'none' && header) {
            header.click();
        }

        card.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
})();

</script>
<script>
(function () {
    var MAX_MB = 100;
    var inputs = document.querySelectorAll('.js-video-input');
    inputs.forEach(function (input) {
        input.addEventListener('change', function () {
            var nameEl = document.getElementById(input.getAttribute('data-name-target'));
            var inlineErr = document.getElementById('video-inline-error');
            var serverErr = document.getElementById('video-server-error');
            if (serverErr) { serverErr.style.display = 'none'; }
            if (inlineErr) { inlineErr.style.display = 'none'; inlineErr.textContent = ''; }
            var btn = input.form ? input.form.querySelector('button[type=submit]') : null;
            if (!input.files || input.files.length === 0) {
                if (btn) { btn.disabled = true; }
                if (nameEl) { nameEl.textContent = @js(__('ui.studio_javascript.mp4_mov_or_webm_max_maximum')).replace(':maximum', MAX_MB) + 'MB'; }
                return;
            }
            var f = input.files[0];
            var sizeMb = f.size / (1024 * 1024);
            if (sizeMb > MAX_MB) {
                input.value = '';
                if (btn) { btn.disabled = true; }
                if (nameEl) { nameEl.textContent = @js(__('ui.studio_javascript.mp4_mov_or_webm_max_maximum')).replace(':maximum', MAX_MB) + 'MB'; }
                if (inlineErr) {
                    inlineErr.textContent = @js(__('ui.studio_javascript.this_video_is_too_large_maximum_allowed')).replace(':size', MAX_MB);
                    inlineErr.style.display = 'block';
                }
                return;
            }
            if (btn) { btn.disabled = false; }
            if (nameEl) {
                nameEl.textContent = f.name + ' \u2014 ' + Math.round(sizeMb) + ' MB';
            }
        });
    });
})();

function studioJumpToAsset(id) {
    var target = document.getElementById(id);
    if (!target) return;

    if (target.classList.contains('sh-card')) {
        if (typeof openStudioCard === 'function') {
            openStudioCard(id);
        } else {
            var header = target.querySelector('.sh-card__header');
            var body = target.querySelector('.sh-card__body');
            if (header && body && (body.hidden || window.getComputedStyle(body).display === 'none')) {
                header.click();
            }
        }
    }

    setTimeout(function () {
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, 80);
}
</script>

<script>
(function(){
  var tabs = document.querySelectorAll('.studio-cover-tab');
  var panes = document.querySelectorAll('.studio-cover-tabpane');
  tabs.forEach(function(t){
    t.addEventListener('click', function(){
      var key = t.getAttribute('data-cover-tab');
      tabs.forEach(function(x){ x.classList.toggle('is-active', x===t); });
      panes.forEach(function(p){ p.hidden = (p.getAttribute('data-cover-pane') !== key); });
    });
  });
  // reveal replace submit when a replace file is chosen
  var rep = document.getElementById('cover_file_replace');
  if(rep){ rep.addEventListener('change', function(){
    var sub = document.querySelector('.studio-cover-replace-submit');
    var nm = document.getElementById('cover-replace-name');
    if(this.files && this.files.length){ if(sub) sub.classList.add('is-visible'); if(nm) nm.textContent = this.files[0].name; }
  }); }
  // upload tab: enable submit + show filename on pick
  var up = document.getElementById('cover_file');
  if(up){ up.addEventListener('change', function(){
    var sub = document.querySelector('.studio-cover-upload-submit');
    var nm = document.getElementById('cover-file-name');
    if(this.files && this.files.length){ if(sub) sub.disabled=false; if(nm) nm.textContent = this.files[0].name; }
  }); }
})();

// ── Custom reel player ──────────────────────────────────────
function studioReelToggle() {
    var vid  = document.getElementById('studioReelVideo');
    var wrap = document.getElementById('studio-reel-player');
    var iPlay  = document.getElementById('studioReelIconPlay');
    var iPause = document.getElementById('studioReelIconPause');
    if (!vid) return;
    if (vid.paused) {
        vid.play();
        wrap.classList.add('is-playing');
        iPlay.style.display  = 'none';
        iPause.style.display = 'block';
    } else {
        vid.pause();
        wrap.classList.remove('is-playing');
        iPlay.style.display  = 'block';
        iPause.style.display = 'none';
    }
}
(function() {
    var vid  = document.getElementById('studioReelVideo');
    var fill = document.getElementById('studioReelFill');
    var bar  = document.getElementById('studioReelBar');
    var time = document.getElementById('studioReelTime');
    var wrap = document.getElementById('studio-reel-player');
    var iPlay  = document.getElementById('studioReelIconPlay');
    var iPause = document.getElementById('studioReelIconPause');
    if (!vid) return;
    function fmt(s) { s=Math.floor(s||0); return Math.floor(s/60)+':'+(s%60<10?'0':'')+s%60; }
    vid.addEventListener('timeupdate', function() {
        var pct = vid.duration ? (vid.currentTime/vid.duration)*100 : 0;
        fill.style.width = pct + '%';
        time.textContent = fmt(vid.currentTime) + ' / ' + fmt(vid.duration);
    });
    function showReelDuration() {
        if (vid.duration && isFinite(vid.duration)) {
            time.textContent = fmt(vid.currentTime) + ' / ' + fmt(vid.duration);
        }
    }
    vid.addEventListener('loadedmetadata', showReelDuration);
    vid.addEventListener('durationchange', showReelDuration);
    if (vid.readyState >= 1) { showReelDuration(); }
    vid.addEventListener('ended', function() {
        wrap.classList.remove('is-playing');
        iPlay.style.display  = 'block';
        iPause.style.display = 'none';
    });
    function studioSetReelPlayingUi(isPlaying) {
        if (!wrap) return;

        if (isPlaying) {
            wrap.classList.add('is-playing');
            if (iPlay) iPlay.style.display = 'none';
            if (iPause) iPause.style.display = 'block';
        } else {
            wrap.classList.remove('is-playing');
            if (iPlay) iPlay.style.display = 'block';
            if (iPause) iPause.style.display = 'none';
        }
    }

    function studioSeekReel(clientX) {
        if (!vid.duration || !bar) return;

        var r = bar.getBoundingClientRect();
        var pct = Math.max(0, Math.min(1, (clientX - r.left) / r.width));

        vid.currentTime = pct * vid.duration;

        if (fill) {
            fill.style.width = (pct * 100) + '%';
        }

        if (time) {
            time.textContent = fmt(vid.currentTime) + ' / ' + fmt(vid.duration);
        }
    }

    if (bar) {
        var reelScrubbing = false;
        var reelWasPlaying = false;

        bar.addEventListener('pointerdown', function(e) {
            e.preventDefault();
            e.stopPropagation();

            reelScrubbing = true;
            reelWasPlaying = !vid.paused;

            if (bar.setPointerCapture && e.pointerId !== undefined) {
                bar.setPointerCapture(e.pointerId);
            }

            studioSeekReel(e.clientX);
        });

        bar.addEventListener('pointermove', function(e) {
            if (!reelScrubbing) return;

            e.preventDefault();
            e.stopPropagation();

            studioSeekReel(e.clientX);
        });

        function finishReelScrub(e) {
            if (!reelScrubbing) return;

            e.preventDefault();
            e.stopPropagation();

            reelScrubbing = false;

            if (reelWasPlaying) {
                vid.play().then(function() {
                    studioSetReelPlayingUi(true);
                }).catch(function() {});
            } else {
                studioSetReelPlayingUi(false);
            }
        }

        bar.addEventListener('pointerup', finishReelScrub);
        bar.addEventListener('pointercancel', finishReelScrub);

        bar.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();

            var wasPlaying = !vid.paused;
            studioSeekReel(e.clientX);

            if (wasPlaying) {
                vid.play().then(function() {
                    studioSetReelPlayingUi(true);
                }).catch(function() {});
            }
        });
    }
})();


// Reel controls follow playback and user activity in the inline and fullscreen player.
(function() {
    var player = document.getElementById('studio-reel-player');
    var video = document.getElementById('studioReelVideo');
    if (!video) return;

    var hideTimer;
    function showControls() {
        clearTimeout(hideTimer);
        player.classList.remove('reel-controls-hidden');
        if (!video.paused && !video.ended) {
            hideTimer = setTimeout(function() {
                player.classList.add('reel-controls-hidden');
            }, 2000);
        }
    }

    player.addEventListener('pointermove', function(event) {
        if (event.pointerType !== 'touch' || event.buttons) showControls();
    });
    player.addEventListener('focusin', showControls);
    player.addEventListener('click', function(event) {
        if (player.classList.contains('reel-controls-hidden')
            && (event.target === video || event.target === player)) {
            // A tap on the hidden controls reveals them without pausing the reel.
            event.stopPropagation();
        }
        showControls();
    }, true);
    document.addEventListener('keydown', showControls);
    document.addEventListener('fullscreenchange', showControls);
    video.addEventListener('play', showControls);
    video.addEventListener('pause', showControls);
    video.addEventListener('ended', showControls);
    video.addEventListener('webkitendfullscreen', showControls);
})();

// Keep fullscreen separate from inline reel playback and the song player.
(function() {
    var button = document.getElementById('studioReelFullscreen');
    if (!button) return;

    var video = document.getElementById('studioReelVideo');
    var player = document.getElementById('studio-reel-player');
    var enterLabel = button.getAttribute('aria-label');
    var nativeFullscreen = typeof video.webkitEnterFullscreen === 'function';
    var elementFullscreen = document.fullscreenEnabled && typeof player.requestFullscreen === 'function';
    if (!nativeFullscreen && !elementFullscreen) return;

    function updateButton() {
        var label = document.fullscreenElement === player ? button.dataset.exitLabel : enterLabel;
        button.setAttribute('aria-label', label);
        button.title = label;
        button.disabled = !elementFullscreen && !video.webkitSupportsFullscreen;
    }

    button.hidden = false;
    updateButton();
    video.addEventListener('loadedmetadata', updateButton);
    document.addEventListener('fullscreenchange', updateButton);
    video.addEventListener('webkitendfullscreen', function() {
        var playing = !video.paused;
        player.classList.toggle('is-playing', playing);
        document.getElementById('studioReelIconPlay').style.display = playing ? 'none' : 'block';
        document.getElementById('studioReelIconPause').style.display = playing ? 'block' : 'none';
    });

    button.addEventListener('click', async function(event) {
        event.stopPropagation();
        try {
            if (document.fullscreenElement === player) {
                await document.exitFullscreen();
            } else if (nativeFullscreen && video.webkitSupportsFullscreen) {
                video.webkitEnterFullscreen();
            } else if (elementFullscreen) {
                await player.requestFullscreen();
            }
        } catch (error) {
            // Fullscreen can be denied by the browser while the inline player remains available.
            updateButton();
        }
    });
})();


function studioShowDeleteConfirm() {
    document.getElementById('studio-delete-wrap').style.display = 'none';
    document.getElementById('studio-delete-confirm').style.display = 'flex';
}
function studioHideDeleteConfirm() {
    document.getElementById('studio-delete-confirm').style.display = 'none';
    document.getElementById('studio-delete-wrap').style.display = '';
}

var studioRegenerationDialogReturnFocus = null;
function studioOpenRegenerationDialog() {
    var backdrop = document.getElementById('audio-regeneration-dialog-backdrop');
    var dialog = document.getElementById('audio-regeneration-dialog');
    if (!backdrop || !dialog) return;
    studioRegenerationDialogReturnFocus = document.activeElement;
    backdrop.hidden = false;
    document.body.classList.add('studio-dialog-open');
    var firstAction = dialog.querySelector('button[type="submit"], a.sh-btn--primary, button');
    (firstAction || dialog).focus();
}
function studioCloseRegenerationDialog() {
    var backdrop = document.getElementById('audio-regeneration-dialog-backdrop');
    if (!backdrop) return;
    backdrop.hidden = true;
    document.body.classList.remove('studio-dialog-open');
    if (studioRegenerationDialogReturnFocus) studioRegenerationDialogReturnFocus.focus();
}
document.getElementById('audio-regeneration-dialog-backdrop')?.addEventListener('click', function(event) {
    if (event.target === this) studioCloseRegenerationDialog();
});
document.addEventListener('keydown', function(event) {
    var backdrop = document.getElementById('audio-regeneration-dialog-backdrop');
    if (!backdrop || backdrop.hidden) return;
    if (event.key === 'Escape') {
        event.preventDefault();
        studioCloseRegenerationDialog();
        return;
    }
    if (event.key !== 'Tab') return;
    var controls = Array.from(backdrop.querySelectorAll('button:not([disabled]), a[href]'));
    if (!controls.length) return;
    var first = controls[0];
    var last = controls[controls.length - 1];
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
});
</script>

@if($clip->language === 'ps')
@endif
@endsection
