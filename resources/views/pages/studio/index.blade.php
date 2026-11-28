@extends('layouts.app')
@section('title', $clip->display_title . ' — Clip Studio')

@section('head_extra')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="{{ asset('css/studio.css') }}?v={{ filemtime(public_path('css/studio.css')) }}">
@endsection

@section('content')
@php
$langNames    = ['ps'=>'Pashto','fa_af'=>'Dari','fa_ir'=>'Farsi','fa'=>'Dari','ur'=>'Urdu','ar'=>'Arabic','hi'=>'Hindi','en'=>'English'];
$langLabel    = $langNames[$clip->language] ?? strtoupper($clip->language);
$typeLabel    = 'Song';
if ($audioAsset) {
    if ($audioAsset->type === 'bed_audio')          $typeLabel = 'Bed Music';
    elseif ($audioAsset->type === 'uploaded_audio') $typeLabel = 'Uploaded Audio';
}
$isRtl        = in_array($clip->language, ['ps','fa','fa_af','fa_ir','ur','ar']);
$displayTitle = $clip->display_title;
@endphp

<div class="studio-wrap">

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
        <div class="sh-notice sh-notice--danger studio-notice">{{ $errors->first('credits') }}</div>
    @endif
    <div id="audio-regeneration-ready" class="sh-notice sh-notice--success studio-notice" style="display:none;">Your regenerated audio is ready.</div>
    <div id="audio-regeneration-failed" class="sh-notice sh-notice--danger studio-notice" style="display:none;">Audio regeneration could not be completed. Your existing audio is still available.</div>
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
<div class="sh-card">
    <div class="sh-card__body studio-processing">
        <p class="sh-heading">Generating your {{ strtolower($typeLabel) }}...</p>
        <p class="sh-text-muted" style="margin-bottom:1.5rem;">{{ __('ui.studio.processing_hint') }}</p>
        <div class="studio-progress">
            <div class="studio-progress__bar studio-progress__bar--pulse" id="progress-bar"></div>
        </div>
    </div>
</div>
<script>
(function(){
    var jobId = '{{ $latestJob ? $latestJob->id : "" }}';
    var csrf  = document.querySelector('meta[name=csrf-token]') ? document.querySelector('meta[name=csrf-token]').content : '';
    if (!jobId) { setTimeout(function(){ location.reload(); }, 5000); return; }
    var tries = 0;
    function poll() {
        tries++;
        if (tries > 80) { location.reload(); return; }
        fetch('/studio/job-status/' + jobId, {
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d.status === 'done' || d.status === 'failed') { setTimeout(function() { location.reload(); }, 500); }
            else { setTimeout(poll, 3000); }
        })
        .catch(function() { setTimeout(poll, 5000); });
    }
    setTimeout(poll, 3000);
})();
</script>

{{-- ═══════════════════ FAILED ═══════════════════ --}}
@elseif($clip->status === 'failed')
<div class="sh-card">
    <div class="sh-card__body studio-failed">
        <div class="studio-failed__icon">&#9888;</div>
        <h2 class="studio-failed__heading">{{ __('ui.studio.failed_heading') }}</h2>
        <p class="studio-failed__body">{{ __('ui.studio.failed_body') }}</p>
        <p class="studio-failed__reason">{{ __($failurePresentation['reason_key']) }}</p>
        <p class="studio-failed__billing">{{ __($failurePresentation['billing_key']) }}</p>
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
    elseif (isset($coverJob) && $coverJob && in_array($coverJob->status, ['pending','running'])) { $coverState = 'processing'; }
    elseif (isset($coverJob) && $coverJob && $coverJob->status === 'failed') { $coverState = 'failed'; }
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
    <div class="studio-timeline__step studio-timeline__step--{{ $coverState }}">
        <div class="studio-timeline__dot"></div>
        <span class="studio-timeline__label">{{ __('ui.studio.timeline_cover') }}</span>
        <span class="studio-timeline__state">{{ $stateLabels[$coverState] }}</span>
    </div>
    <div class="studio-timeline__line {{ $coverState === 'done' ? 'studio-timeline__line--done' : '' }}"></div>
    <div class="studio-timeline__step studio-timeline__step--{{ $reelState }}">
        <div class="studio-timeline__dot"></div>
        <span class="studio-timeline__label">{{ __('ui.studio.timeline_reel') }}</span>
        <span class="studio-timeline__state">{{ $stateLabels[$reelState] }}</span>
    </div>
</div>
<p class="studio-video-help" style="margin-top:0.75rem;">{{ __('ui.studio.timeline_help') }}</p>

{{-- ASSET STATUS STRIP --}}
<div class="studio-asset-strip" aria-label="Studio asset status">
    <button type="button" class="studio-asset-card studio-asset-card--{{ $audioState }}" onclick="studioJumpToAsset('studio-main-asset')">
        <span class="studio-asset-card__icon"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg></span>
        <span class="studio-asset-card__dot"></span>
        <span class="studio-asset-card__body">
            <span class="studio-asset-card__label">{{ __('ui.studio.asset_audio') }}</span>
            <span class="studio-asset-card__status">{{ $assetStatusLabels['audio'] }}</span>
        </span>
    </button>

    <button type="button" class="studio-asset-card studio-asset-card--{{ $coverState }}" onclick="studioJumpToAsset('studio-cover')">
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


@if(isset($audioJob) && $audioJob)
<script>
(function(){
    var jobId = '{{ $audioJob->id }}';
    var resultKey = 'shrang.audio-regeneration-result.{{ $clip->id }}';
    var csrf  = document.querySelector('meta[name=csrf-token]') ? document.querySelector('meta[name=csrf-token]').content : '';
    var tries = 0;

    function pollAudioJob() {
        tries++;
        if (tries > 120) { location.reload(); return; }

        fetch('/studio/job-status/' + jobId, {
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d.status === 'done' || d.status === 'failed') {
                try { window.sessionStorage.setItem(resultKey, d.status); } catch (e) {}
                setTimeout(function() { location.reload(); }, 700);
            } else {
                setTimeout(pollAudioJob, 3000);
            }
        })
        .catch(function() {
            setTimeout(pollAudioJob, 5000);
        });
    }

    setTimeout(pollAudioJob, 3000);
})();
</script>
@endif

{{-- CLIP HERO --}}
<div class="studio-hero__identity">
    <h1 class="studio-hero__title" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">{{ $displayTitle }}</h1>
    <div class="studio-badge-row studio-badge-row--clean">
        <span class="studio-meta-pill">{{ $langLabel }}</span>
        <span class="studio-meta-pill">{{ $typeLabel }}</span>
        <span class="studio-meta-pill studio-meta-pill--ready">{{ ucfirst($clip->status) }}</span>
    </div>
</div>
<div class="studio-hero studio-hero--figma" id="studio-main-asset">

    {{-- Visual: reel > cover > placeholder --}}
    <div class="studio-hero__cover studio-hero__visual">
        @if($reel)
            <div class="studio-reel-player" id="studio-reel-player" onclick="studioReelToggle()">
                <video class="studio-hero__reel-preview" id="studioReelVideo" src="{{ $reel->delivery_url }}" playsinline loop></video>
                <div class="studio-reel-badge">REEL</div>
                <button class="studio-reel-play-btn" id="studioReelPlayBtn" type="button" aria-label="Play" onclick="event.stopPropagation();studioReelToggle()">
                    <svg id="studioReelIconPlay" viewBox="0 0 24 24" fill="white" width="18" height="18"><polygon points="5,3 19,12 5,21"/></svg>
                    <svg id="studioReelIconPause" viewBox="0 0 24 24" fill="white" width="18" height="18" style="display:none"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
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
                <button class="sh-audio-player__playbtn" id="studioPlayBtn" aria-label="Play">
                    <svg id="studioIconPlay" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
                    <svg id="studioIconPause" viewBox="0 0 24 24" fill="currentColor" style="display:none;" aria-hidden="true"><path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/></svg>
                </button>
                <div class="sh-audio-player__progress-wrap">
                    <div class="sh-audio-player__bar" id="studioBar" role="slider" aria-label="Seek" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" tabindex="0">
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

                @if($clip->visibility === 'public' && $clip->moderation_status === 'active' && $clip->slug)
                    <button type="button" class="sh-btn sh-btn--ghost studio-hero__action-secondary" onclick="studioShare(this)" data-url="{{ route('player.show', $clip->slug) }}">{{ __('ui.studio.copy_link') }}</button>
                    <a href="{{ route('player.show', $clip->slug) }}" target="_blank" class="sh-btn sh-btn--ghost studio-hero__action-secondary">{{ __('ui.studio.open_public_player') }}</a>
                @endif
            </div>

            @if($clip->visibility !== 'public')
                <p class="studio-hero__action-hint">{{ __('ui.studio.set_public_hint') }}</p>
            @endif
        </div>

    </div>
</div>

{{-- CLIP SETTINGS --}}
<div class="studio-settings-card">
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

    <form method="POST" action="{{ route('studio.visibility', $clip) }}" class="studio-settings-form studio-settings-form--visibility" id="studio-visibility-form">
        @csrf
        @method('PATCH')

        <div class="studio-settings-field">
            <label class="sh-label">{{ __('ui.studio.visibility') }}</label>
            <div class="sh-radio-group sh-radio-group--pills">
                <label class="sh-radio">
                    <input type="radio" name="visibility" value="private" {{ $clip->visibility === 'private' ? 'checked' : '' }} onchange="this.form.submit()">
                    <span>{{ __('ui.studio.private') }}</span>
                </label>
                <label class="sh-radio">
                    <input type="radio" name="visibility" value="public" {{ $clip->visibility === 'public' ? 'checked' : '' }} @disabled($clip->moderation_status === 'hidden') onchange="this.form.submit()">
                    <span>{{ __('ui.studio.public') }}</span>
                </label>
            </div>
        </div>

    </form>

    <p class="studio-settings-warning" id="studio-public-warning" @if($clip->visibility !== 'public') hidden @endif>
        {{ __('ui.studio.visibility_hint') }}
    </p>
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
            <div class="sh-notice sh-notice--info studio-notice">{{ __('ui.studio.regen_running') }}</div>
        @else
            <p class="studio-video-help" style="margin-top:0;">{{ __('ui.studio.regen_help') }}</p>

            @php
                $styleOptions = [
                    'ps' => ['pashto_folk'=>'Pashto folk','attan_wedding'=>'Attan / wedding','rubab_tabla'=>'Rubab and tabla','slow_ghazal'=>'Slow Pashto ghazal','sad_migration'=>'Sad migration song','romantic'=>'Romantic','patriotic'=>'Patriotic','modern_emotional'=>'Modern emotional'],
                    'fa' => ['classical_persian'=>'Classical Persian','afghan_folk'=>'Afghan folk','ghazal'=>'Ghazal','pop'=>'Modern pop','romantic'=>'Romantic','sad'=>'Sad and reflective'],
                    'ur' => ['ghazal'=>'Ghazal','qawwali'=>'Qawwali','classical'=>'Classical','romantic'=>'Romantic','sad'=>'Sad','pop'=>'Modern pop'],
                    'ar' => ['arabic_classical'=>'Arabic classical','khaleeji'=>'Khaleeji','romantic'=>'Romantic','sad'=>'Sad','pop'=>'Modern pop'],
                    'hi' => ['bollywood'=>'Bollywood','classical'=>'Hindustani classical','folk'=>'Indian folk','romantic'=>'Romantic','sad'=>'Sad and emotional','devotional'=>'Devotional'],
                    'en' => ['pop'=>'Pop','folk'=>'Folk','rnb'=>'R&B / Soul','cinematic'=>'Cinematic','acoustic'=>'Acoustic','sad'=>'Sad and emotional'],
                ];
                $currentStyleOptions = $styleOptions[$clip->language] ?? $styleOptions['en'];
            @endphp

            @php
                $previousPronunciation = ($clip->language === 'ps' && $audioAsset->type === 'song_audio') ? ($clip->generationJobs()->whereNotNull('request_metadata')->where('job_class', 'LIKE', '%GenerateSongJob%')->latest()->first()?->request_metadata ?? []) : [];
            @endphp
            <form id="audio-regeneration-form" method="POST" action="{{ route('studio.audio.regenerate', $clip) }}"
                  data-regeneration-cost="{{ $regenerationCost }}"
                  data-spendable-balance="{{ $regenerationSpendable }}">
                @csrf
                <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                <div class="sh-field" style="margin-bottom:0.75rem;">
                    <label class="sh-label studio-regen-lyrics-label">{{ __('ui.studio.regen_lyrics_label') }}</label>
                    <textarea name="lyrics" class="sh-textarea {{ $isRtl ? 'sh-textarea--rtl' : 'sh-textarea--ltr' }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}" rows="6">{{ old('lyrics', $previousPronunciation['original_lyrics'] ?? $clip->lyrics_input) }}</textarea>
                    <small class="sh-text-muted">Original lyrics (canonical). Pronunciation processing never overwrites this with a derived version.</small>
                </div>

                @if($clip->language === 'ps' && $audioAsset->type === 'song_audio')
                @php
                    $retainedSinging = old('singing_version', $previousPronunciation['singing_version'] ?? '');
                    $retainedMode = old('pronunciation_mode', !empty($retainedSinging) && ($previousPronunciation['pronunciation_mode'] ?? 'original') !== 'original' ? 'manual' : 'original');
                @endphp
                <div class="sh-field" data-pashto-preparation>
                    <label class="sh-label" for="studio-pronunciation-mode">Pashto Singing Version</label>
                    <select data-shrang-select hidden tabindex="-1" aria-hidden="true" id="studio-pronunciation-mode" name="pronunciation_mode" class="sh-select">
                        <option value="original" @selected(($retainedMode ?? 'original') === 'original')>Use original lyrics</option>
                        <option value="automatic" @selected(($retainedMode ?? 'original') === 'automatic')>Use reviewed AI Singing Version</option>
                        <option value="manual" @selected(($retainedMode ?? 'original') === 'manual')>Use my edited Singing Version</option>
                    </select>
                    <label class="sh-label" for="studio-singing-version">Review or edit Singing Version</label>
                    <textarea id="studio-singing-version" name="singing_version" class="sh-textarea sh-textarea--rtl" dir="rtl" rows="5" maxlength="5000">{{ $retainedSinging }}</textarea>
                    <label class="sh-check-label" data-replace-label hidden><input type="checkbox" data-replace-draft> Replace current Singing Version</label>
                    <button type="button" class="sh-btn sh-btn--ghost" data-prepare>Prepare for review</button>
                    <p class="sh-text-muted" role="status" aria-live="polite" data-preparation-status>Your previous selected text is kept for review. Manual edits are never automatically rebuilt.</p>
                </div>
                @endif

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
                        <div class="sh-radio-group sh-radio-group--pills">
                            <label class="sh-radio">
                                <input type="radio" name="voice" value="no_preference" checked>
                                <span>{{ __('ui.studio.voice_none') }}</span>
                            </label>
                            <label class="sh-radio">
                                <input type="radio" name="voice" value="male">
                                <span>{{ __('ui.studio.voice_male') }}</span>
                            </label>
                            <label class="sh-radio">
                                <input type="radio" name="voice" value="female">
                                <span>{{ __('ui.studio.voice_female') }}</span>
                            </label>
                        </div>
                    </div>
                    @endif
                </div>

                <div class="sh-field" style="margin-top:0.75rem;">
                    <label class="sh-label">{{ __('ui.studio.creative_dir_label') }} <span class="studio-optional">{{ __('ui.studio.creative_dir_opt') }}</span></label>
                    <input type="text" name="creative_direction" class="sh-input sh-input--sm" placeholder="{{ __('ui.studio.creative_dir_ph') }}">
                </div>

                <div style="margin-top:0.85rem;">
                    <button id="audio-regeneration-open" type="button" class="sh-btn sh-btn--primary sh-btn--sm" onclick="studioOpenRegenerationDialog()">{{ __('ui.studio.start_regen') }}</button>
                </div>
                @if($reel)
                <p class="studio-video-help" style="margin-top:0.5rem;font-size:0.8rem;">{{ __('ui.studio.regen_reel_warn') }}</p>
                @endif
            </form>

            <div id="audio-regeneration-dialog-backdrop" class="studio-dialog-backdrop" hidden>
                <section id="audio-regeneration-dialog" class="studio-dialog" role="dialog" aria-modal="true" aria-labelledby="audio-regeneration-dialog-title" aria-describedby="audio-regeneration-dialog-description" tabindex="-1">
                    @if($regenerationSpendable >= $regenerationCost)
                        <h2 id="audio-regeneration-dialog-title" class="studio-dialog__title">Regenerate Audio</h2>
                        <p id="audio-regeneration-dialog-description" class="studio-dialog__text">This will create a new audio version of this song.</p>
                    @else
                        <h2 id="audio-regeneration-dialog-title" class="studio-dialog__title">You need more credits</h2>
                        <p id="audio-regeneration-dialog-description" class="studio-dialog__text">Regenerating this audio requires {{ $regenerationCost }} credits. You currently have {{ $regenerationSpendable }} credits.</p>
                        <p class="studio-dialog__text">Add credits to continue creating music.</p>
                    @endif

                    <dl class="studio-dialog__credit-summary">
                        <div><dt>Cost</dt><dd>{{ $regenerationCost }} credits</dd></div>
                        <div><dt>Your balance</dt><dd>{{ $regenerationSpendable }} credits</dd></div>
                    </dl>

                    <div class="studio-dialog__actions">
                        @if($regenerationSpendable >= $regenerationCost)
                            <button type="submit" form="audio-regeneration-form" class="sh-btn sh-btn--primary">Regenerate Audio</button>
                        @else
                            <a href="{{ route('credits') }}" class="sh-btn sh-btn--primary">Get More Credits</a>
                        @endif
                        <button type="button" class="sh-btn sh-btn--ghost" onclick="studioCloseRegenerationDialog()">Cancel</button>
                    </div>
                </section>
            </div>
        @endif
    </div>
</div>
@endif


{{-- COVER IMAGE --}}
<div class="sh-card studio-cover-card studio-cover-card--v2" id="studio-cover">
    <div class="sh-card__header studio-section-header">
        <span class="studio-section-title">
            <svg class="studio-section-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="17" height="17"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
            {{ __('ui.studio.cover_heading') }}
        </span>
        <span class="studio-section-status studio-section-status--{{ $coverState }}">
            {{ $assetStatusLabels['cover'] }}
        </span>
    </div>

    <div class="sh-card__body">

        @if($coverAsset)
        <div class="studio-cover-current-panel">
            <div class="studio-cover-thumb">
                <img src="{{ $coverAsset->delivery_url }}" alt="{{ $displayTitle }}">
            </div>
            <div class="studio-cover-current-info">
                <div class="studio-cover-current-title">{{ __('ui.studio.current_cover_image') }}</div>
                <p class="studio-cover-current-help">{{ __('ui.studio.cover_current_short_help') }}</p>
                <div class="studio-cover-actions-row">
                    <form method="POST" action="{{ route('studio.cover.upload', $clip) }}" enctype="multipart/form-data" class="studio-cover-quick-replace">
                        @csrf
                        <input type="file" name="cover_file" id="cover_file_replace" accept=".jpg,.jpeg,.png,.webp" class="studio-cover-upload-input js-cover-replace">
                        <label for="cover_file_replace" class="sh-btn sh-btn--ghost sh-btn--sm studio-cover-replace-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="15" height="15"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                            {{ __('ui.studio.replace_cover_btn') }}
                        </label>
                        <span class="studio-cover-upload-name" id="cover-replace-name"></span>
                        <button type="submit" class="sh-btn sh-btn--primary sh-btn--sm studio-cover-replace-submit">{{ __('ui.studio.upload_cover_btn') }}</button>
                    </form>
                    <form method="POST" action="{{ route('studio.cover.delete', $clip) }}" class="studio-cover-delete-form" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, '{{ __('ui.studio.delete_cover_confirm') }}');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="studio-cover-delete-text">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="14" height="14"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                            {{ __('ui.studio.delete_cover_btn') }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <div class="studio-cover-divider"></div>
        @endif

        {{-- Tabs --}}
        <div class="studio-cover-tabs" role="tablist">
            <button type="button" class="studio-cover-tab" data-cover-tab="upload">{{ __('ui.studio.cover_tab_upload') }}</button>
            <button type="button" class="studio-cover-tab is-active" data-cover-tab="ai">{{ __('ui.studio.cover_tab_ai') }}</button>
        </div>

        {{-- Upload Image tab --}}
        <div class="studio-cover-tabpane" data-cover-pane="upload" hidden>
            <form method="POST" action="{{ route('studio.cover.upload', $clip) }}" enctype="multipart/form-data" class="studio-cover-upload-form--empty">
                @csrf
                <input type="file" name="cover_file" id="cover_file" accept=".jpg,.jpeg,.png,.webp" class="studio-cover-upload-input js-cover-input" data-name-target="cover-file-name">
                <label for="cover_file" class="studio-video-upload-zone">
                    <span class="studio-video-upload-icon">↑</span>
                    <span class="studio-video-upload-title">{{ __('ui.studio.cover_drop_title') }}</span>
                    <span class="studio-video-upload-sub" id="cover-file-name">{{ __('ui.studio.cover_format_hint') }}</span>
                </label>
                <button type="submit" class="sh-btn sh-btn--primary sh-btn--sm studio-cover-upload-submit" disabled>
                    {{ __('ui.studio.upload_cover_btn') }}
                </button>
                @error("cover_file")
                    <p class="sh-field-error studio-cover-error">{{ $message }}</p>
                @enderror
            </form>
        </div>

        {{-- Generate With AI tab --}}
        <div class="studio-cover-tabpane" data-cover-pane="ai">
            <form method="POST" action="{{ route('studio.cover', $clip) }}">
                @csrf
                <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="text_on_cover" value="none">
                <div class="studio-cover-grid studio-cover-grid--ai">
                    <div class="sh-field">
                        <label class="sh-label">{{ __('ui.studio.cover_style_label') }}</label>
                        <div class="sh-radio-group sh-radio-group--pills">
                            <label class="sh-radio"><input type="radio" name="style" value="artistic" checked><span>Artistic music album cover</span></label>
                            <label class="sh-radio"><input type="radio" name="style" value="photo"><span>Photo-realistic scene</span></label>
                            <label class="sh-radio"><input type="radio" name="style" value="poetic"><span>Poetic / symbolic</span></label>
                            <label class="sh-radio"><input type="radio" name="style" value="cultural"><span>Traditional cultural style</span></label>
                            <label class="sh-radio"><input type="radio" name="style" value="cinematic"><span>Modern cinematic</span></label>
                            <label class="sh-radio"><input type="radio" name="style" value="minimal"><span>Minimal / clean</span></label>
                            <label class="sh-radio"><input type="radio" name="style" value="dramatic"><span>Dramatic emotional</span></label>
                        </div>
                    </div>
                    <div class="sh-field">
                        <label class="sh-label">{{ __('ui.studio.cover_mood_label') }}</label>
                        <div class="sh-radio-group sh-radio-group--pills">
                            <label class="sh-radio"><input type="radio" name="mood" value="" checked><span>Any mood</span></label>
                            <label class="sh-radio"><input type="radio" name="mood" value="calm"><span>Calm</span></label>
                            <label class="sh-radio"><input type="radio" name="mood" value="romantic"><span>Romantic</span></label>
                            <label class="sh-radio"><input type="radio" name="mood" value="sad"><span>Sad</span></label>
                            <label class="sh-radio"><input type="radio" name="mood" value="hopeful"><span>Hopeful</span></label>
                            <label class="sh-radio"><input type="radio" name="mood" value="patriotic"><span>Patriotic</span></label>
                            <label class="sh-radio"><input type="radio" name="mood" value="mystical"><span>Mystical</span></label>
                            <label class="sh-radio"><input type="radio" name="mood" value="joyful"><span>Joyful</span></label>
                            <label class="sh-radio"><input type="radio" name="mood" value="dramatic"><span>Dramatic</span></label>
                        </div>
                    </div>
                </div>
                <div class="sh-field studio-cover-visual-field">
                    <label class="sh-label">
                        {{ __('ui.studio.visual_dir_label') }}
                        <span class="studio-optional">{{ __('ui.studio.visual_dir_opt') }}</span>
                    </label>
                    <input type="text" name="visual_direction" class="sh-input sh-input--sm" placeholder="{{ __('ui.studio.visual_dir_ph') }}">
                </div>
                <div class="studio-cover-ai-actions">
                    <button type="submit" class="sh-btn sh-btn--primary sh-btn--sm studio-cover-generate-btn">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="15" height="15"><path d="M12 3l1.9 5.8L20 10.7l-5.1 3.7L17 21l-5-3.6L7 21l2.1-6.6L4 10.7l6.1-1.9z"/></svg>
                        {{ $coverAsset ? __('ui.studio.gen_new_ai_cover_btn') : __('ui.studio.gen_ai_cover_btn') }}
                    </button>
                </div>
            </form>
        </div>

    </div>
</div>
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
        <p class="studio-video-help studio-video-help--compact">{{ __('ui.studio.video_help') }}</p>

        @if($uploadedVideo)
            <div class="studio-video-current-panel">
                <video class="studio-video-preview" src="{{ $uploadedVideo->delivery_url }}" controls playsinline muted></video>

                <div class="studio-video-current-info">
                    <div class="studio-cover-current-title">{{ __('ui.studio.video_current_label') }}</div>
                    <p class="studio-cover-current-help">{{ __('ui.studio.video_current_help') }}</p>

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
            <div class="sh-notice sh-notice--info studio-notice">{{ __('ui.studio.reel_being_created') }}</div>
        @else
            <p class="studio-video-help studio-reel-intro">{{ __('ui.studio.reel_source_help') }}</p>

            @if($coverAsset)
                <form method="POST" action="{{ route('studio.reel', $clip) }}" class="studio-hero__reel-form studio-reel-form-v2">
                    @csrf
                    <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                    <span class="studio-reel-style__label">{{ __('ui.studio.reel_from_cover') }}</span>

                    <div class="sh-radio-group studio-reel-style studio-reel-style--cards">
                        <label class="sh-radio studio-reel-option">
                            <span class="studio-reel-option__preview studio-reel-option__preview--cover-glow">
                                <svg class="studio-reel-preview-svg" viewBox="0 0 220 92" aria-hidden="true" focusable="false">
                                    <rect width="220" height="92" rx="10" fill="#090604"/>
                                    <ellipse cx="110" cy="55" rx="88" ry="34" fill="#E8732A" opacity="0.28"/>
                                    <ellipse cx="110" cy="57" rx="58" ry="22" fill="#E8732A" opacity="0.30"/>
                                    <rect x="88" y="16" width="44" height="58" rx="9" fill="#22140c" stroke="#F6D6B5" stroke-opacity="0.72" stroke-width="1.5"/>
                                    <rect x="94" y="23" width="32" height="32" rx="6" fill="#2f241f"/>
                                    <circle cx="116" cy="34" r="9" fill="#E8732A" opacity="0.85"/>
                                    <circle cx="103" cy="47" r="7" fill="#F6D6B5" opacity="0.65"/>
                                    <path d="M96 64H124" stroke="#E8732A" stroke-width="3" stroke-linecap="round"/>
                                    <path d="M58 80H162" stroke="#E8732A" stroke-width="2" stroke-linecap="round" opacity="0.75"/>
                                </svg>
                            </span>
                      <input type="radio" name="template" value="cover_glow" checked>
                            <span class="studio-reel-option__body">
                                <span class="studio-reel-option__title">{{ __('ui.studio.cover_glow') }}</span>
                                <span class="studio-reel-option__desc">{{ __('ui.studio.cover_glow_desc') }}</span>
                            </span>
                        </label>

                        <label class="sh-radio studio-reel-option">
                            <span class="studio-reel-option__preview studio-reel-option__preview--minimal-dark">
                                <svg class="studio-reel-preview-svg" viewBox="0 0 220 92" aria-hidden="true" focusable="false">
                                    <rect width="220" height="92" rx="10" fill="#070604"/>
                                    <rect x="28" y="24" width="132" height="3" rx="1.5" fill="#F6D6B5" opacity="0.68"/>
                                    <rect x="28" y="39" width="104" height="3" rx="1.5" fill="#F6D6B5" opacity="0.45"/>
                                    <rect x="28" y="54" width="78" height="3" rx="1.5" fill="#F6D6B5" opacity="0.30"/>
                                    <rect x="28" y="69" width="46" height="3" rx="1.5" fill="#E8732A" opacity="0.82"/>
                                    <circle cx="178" cy="26" r="22" fill="#E8732A" opacity="0.10"/>
                                    <circle cx="184" cy="64" r="11" fill="#F6D6B5" opacity="0.12"/>
                                </svg>
                            </span>
                      <input type="radio" name="template" value="minimal_dark">
                            <span class="studio-reel-option__body">
                                <span class="studio-reel-option__title">{{ __('ui.studio.minimal_dark') }}</span>
                                <span class="studio-reel-option__desc">{{ __('ui.studio.minimal_dark_desc') }}</span>
                            </span>
                        </label>

                        <label class="sh-radio studio-reel-option">
                            <span class="studio-reel-option__preview studio-reel-option__preview--poetry-poster">
                                <svg class="studio-reel-preview-svg" viewBox="0 0 220 92" aria-hidden="true" focusable="false">
                                    <rect width="220" height="92" rx="10" fill="#0a0604"/>
                                    <rect x="30" y="14" width="160" height="64" rx="10" fill="#1b1009" stroke="#E8732A" stroke-opacity="0.55" stroke-width="1.5"/>
                                    <rect x="45" y="28" width="58" height="5" rx="2.5" fill="#E8732A" opacity="0.90"/>
                                    <rect x="45" y="44" width="116" height="3" rx="1.5" fill="#F6D6B5" opacity="0.42"/>
                                    <rect x="45" y="58" width="88" height="3" rx="1.5" fill="#F6D6B5" opacity="0.28"/>
                                    <rect x="45" y="70" width="42" height="3" rx="1.5" fill="#E8732A" opacity="0.72"/>
                                    <circle cx="166" cy="29" r="16" fill="#E8732A" opacity="0.18"/>
                                </svg>
                            </span>
                      <input type="radio" name="template" value="poetry_poster">
                            <span class="studio-reel-option__body">
                                <span class="studio-reel-option__title">{{ __('ui.studio.poetry_poster') }}</span>
                                <span class="studio-reel-option__desc">{{ __('ui.studio.poetry_poster_desc') }}</span>
                            </span>
                        </label>
                    </div>

                    <button type="submit" class="sh-btn sh-btn--primary sh-btn--sm studio-reel-primary-action">
                        {{ $reel ? __('ui.studio.recreate_from_cover') : __('ui.studio.create_from_cover') }}
                    </button>

                    @if($uploadedVideoEnabled && !$uploadedVideo)
                        <p class="studio-reel-video-note">{{ __('ui.studio.reel_video_note_short') }}</p>
                    @endif
                </form>
            @else
                <div class="sh-notice sh-notice--info studio-notice studio-reel-no-cover">{{ __('ui.studio.no_cover_notice') }}</div>
            @endif

            @if($uploadedVideoEnabled && $uploadedVideo)
                <form method="POST" action="{{ route('studio.reel', $clip) }}" class="studio-video-reel-form studio-reel-video-form-v2">
                    @csrf
                    <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <input type="hidden" name="source" value="uploaded_video">

                    <span class="studio-reel-style__label">{{ __('ui.studio.reel_from_video') }}</span>
                    <p class="studio-video-help studio-reel-small-help">{{ __('ui.studio.reel_uses_song_audio') }}</p>

                    <button type="submit" class="sh-btn sh-btn--ghost sh-btn--sm">
                        {{ $reel ? __('ui.studio.recreate_from_video') : __('ui.studio.create_from_video') }}
                    </button>
                </form>
            @endif

            @if(!$coverAsset)
                <form method="POST" action="{{ route('studio.reel', $clip) }}" class="studio-hero__reel-form studio-reel-simple-form">
                    @csrf
                    <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                    <span class="studio-reel-style__label">{{ __('ui.studio.simple_fallback') }}</span>
                    <p class="studio-video-help studio-reel-small-help">{{ __('ui.studio.simple_reel_help') }}</p>

                    <button type="submit" class="sh-btn sh-btn--ghost sh-btn--sm">
                        {{ $reel ? __('ui.studio.recreate_simple_reel') : __('ui.studio.create_simple_reel') }}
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
@if($clip->lyrics_input && $typeLabel !== 'Bed Music')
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
                <span class="studio-meta-value">{{ ucfirst($clip->status) }}</span>
            </div>
            <div class="studio-meta-item">
                <span class="studio-meta-label">{{ __('ui.studio.meta_visibility') }}</span>
                <span class="studio-meta-value">{{ ucfirst($clip->visibility) }}</span>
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
        <p class="studio-danger-warning">{{ __('ui.studio.danger_warning') }}</p>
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
    var name = this.files[0] ? this.files[0].name : "JPG, PNG, or WebP — max 5MB";
    document.getElementById("cover-file-name").textContent = name;
});

// ── Share button ─────────────────────────────────────────────────
function studioShare(btn) {
    var url = btn.getAttribute('data-url');
    if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(function() {
            var orig = btn.textContent;
            btn.textContent = 'Copied!';
            setTimeout(function() { btn.textContent = orig; }, 2000);
        });
    } else {
        ShrangDialog.copyLink(url, btn);
    }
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
        playBtn.setAttribute('aria-label', playing ? 'Pause' : 'Play');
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

// ── Reel polling ────────────────────────────────────────────────────
(function() {
    var reelJobStatus = "{{ isset($reelJob) && $reelJob ? $reelJob->status : 'none' }}";
    if (reelJobStatus === "pending" || reelJobStatus === "running") {
        var clipId = "{{ $clip->id }}";
        var csrf   = document.querySelector("meta[name=csrf-token]") ? document.querySelector("meta[name=csrf-token]").content : "";
        var tries  = 0;
        function pollReel() {
            tries++;
            if (tries > 60) return;
            fetch("/studio/clip-status/" + clipId, {
                headers: { "Accept": "application/json", "X-CSRF-TOKEN": csrf, "X-Requested-With": "XMLHttpRequest" }
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.reel_ready) { location.reload(); }
                else if (d.reel_status === "failed") { location.reload(); }
                else { setTimeout(pollReel, 5000); }
            })
            .catch(function() { setTimeout(pollReel, 7000); });
        }
        setTimeout(pollReel, 5000);
    }
})();

// ── Cover polling (TODO: replace with proper job status endpoint) ─
(function() {
    var hasCover   = {{ $coverAsset ? 'true' : 'false' }};
    var sessionMsg = '{{ addslashes(session("success") ?? "") }}';
    if (!hasCover) {
        var clipId = '{{ $clip->id }}';
        var csrf   = document.querySelector('meta[name=csrf-token]') ? document.querySelector('meta[name=csrf-token]').content : '';
        var t = 0;
        function pollCover() {
            t++;
            if (t > 40) { var gb = document.getElementById('studio-flash-success'); if (gb) gb.style.display = 'none'; return; }
            fetch('/studio/clip-status/' + clipId, {
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.cover_ready) { location.reload(); }
                else if (d.cover_status === 'failed') { var e = document.getElementById('cover-gen-error'); if (e) e.style.display = 'block'; var b = document.getElementById('studio-flash-success'); if (b) b.style.display = 'none'; }
                else { setTimeout(pollCover, 4000); }
            })
            .catch(function() { setTimeout(pollCover, 6000); });
        }
        setTimeout(pollCover, 4000);
    }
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
                if (nameEl) { nameEl.textContent = 'MP4, MOV, or WebM \u2014 max ' + MAX_MB + 'MB'; }
                return;
            }
            var f = input.files[0];
            var sizeMb = f.size / (1024 * 1024);
            if (sizeMb > MAX_MB) {
                input.value = '';
                if (btn) { btn.disabled = true; }
                if (nameEl) { nameEl.textContent = 'MP4, MOV, or WebM \u2014 max ' + MAX_MB + 'MB'; }
                if (inlineErr) {
                    inlineErr.textContent = 'This video is too large. Maximum allowed size is ' + MAX_MB + ' MB.';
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
@include('partials.pashto-singing-script')
@endif
@endsection
