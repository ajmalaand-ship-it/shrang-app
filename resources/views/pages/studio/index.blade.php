@extends('layouts.app')
@section('title', __('seo.titles.studio_title', ['title' => $clip->display_title]))

@section('head_extra')
<script defer src="{{ asset('js/studio-credit-return.js') }}?v={{ filemtime(public_path('js/studio-credit-return.js')) }}"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="{{ asset('css/studio.css') }}?v={{ filemtime(public_path('css/studio.css')) }}">
<link rel="stylesheet" href="{{ asset('css/song-covers.css') }}?v={{ filemtime(public_path('css/song-covers.css')) }}">
<script src="{{ asset('js/song-covers.js') }}?v={{ filemtime(public_path('js/song-covers.js')) }}" defer></script>
<script src="{{ asset('js/reel-upgrade.js') }}?v={{ filemtime(public_path('js/reel-upgrade.js')) }}" defer></script>
<script src="{{ asset('js/song-studio.js') }}?v={{ filemtime(public_path('js/song-studio.js')) }}" defer></script>
@endsection

@section('content')
@if($errors->has('accept_legal'))
    <p class="sh-notice sh-notice--danger" role="alert">{{ $errors->first('accept_legal') }}</p>
@endif
@php
$langNames = app(\App\Services\LanguageService::class)->generationLanguages();
$langLabel = $langNames[$clip->language === 'fa' ? 'fa_af' : $clip->language]['english'] ?? strtoupper($clip->language);
$typeLabel    = $clip->isNarration() ? __('narration.name') : __('ui.media_display.song');
if ($audioAsset) {
    if ($audioAsset->type === 'bed_audio')          $typeLabel = __('ui.product.background_music');
    elseif ($audioAsset->type === 'uploaded_audio') $typeLabel = __('ui.media_display.uploaded_audio');
}
$isRtl        = in_array($clip->language, ['ps','fa','fa_af','fa_ir','ur','ar']);
$displayTitle = $clip->display_title;
@endphp

@php
$coverText = array_replace_recursive(__('ui.covers', [], 'en'), __('ui.covers'), ['no_cover' => __('ui.studio.no_cover_yet')]);
if ($pointForms = \App\Services\ArabicCount::browserForms('points')) {
    $coverText['point_forms'] = $pointForms;
}
$automaticPending = $songCoverState['automatic_pending'];
$freeRetry = $songCoverState['automatic_failed'] && $songCoverState['can_make_free'];
$coverDefaults = session('progress_cover', []);
@endphp
<div class="studio-wrap song-studio" data-song-page
    @if($clip->status === 'ready') data-cover-widget data-status-url="{{ route('studio.clip.status', $clip) }}"
    data-state='@json([...$songCoverState, 'cost' => $coverNewCost, 'spendable' => $coverSpendable])'
    data-labels='@json($coverText)' @endif>
@if($showGooglePasswordReminder ?? false)
    @include('partials.google-password-reminder', ['dismissible' => true])
@endif

{{-- Studio context --}}
<div class="studio-context">
    <a href="{{ \App\Services\InterfaceLinks::route('dashboard') }}" class="studio-context__back">@include('pages.studio.partials.icon', ['icon' => 'back']) {{ trim(str_replace(['←', '→'], '', __('ui.studio.back_my_clips'))) }}</a>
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
        <div class="studio-failed__icon">@include('pages.studio.partials.icon', ['icon' => 'warning'])</div>
        <h2 class="studio-failed__heading">{{ __('ui.studio.failed_heading') }}</h2>
        @unless(isset($failurePresentation['known_work_job']))
        <p class="studio-failed__body">{{ __('ui.studio.failed_body') }}</p>
        @endunless
        <p class="studio-failed__reason">{{ __($failurePresentation['reason_key']) }}</p>
        <a href="{{ $failurePresentation['help_url'] }}">{{ __('ui.help.how_to_fix') }}</a>
        @if($failurePresentation['billing_key'])
        <p class="studio-failed__billing">{{ $failurePresentation['billing_key'] }}</p>
        @endif
        @php $offer = $failurePresentation['recovery'] ?? null; @endphp
        @if(isset($failurePresentation['known_work_job']))
            @include('pages.progress.known-work', ['jobId' => $failurePresentation['known_work_job']])
        @elseif(!$offer)
        <p class="studio-failed__suggestion">{{ __('ui.studio.failed_suggestion') }}</p>
        @endif
        <div class="studio-failed__actions" @if($offer) style="flex-direction:column;align-items:center;gap:.5rem" @endif>
            @if(($offer['action'] ?? '') === 'clips')
                <a data-recovery-clips class="sh-btn sh-btn--primary" href="{{ \App\Services\InterfaceLinks::route('dashboard') }}">{{ __('ui.progress.my_clips') }}</a>
            @endif
            @if(!empty($offer['valid']) && !isset($failurePresentation['known_work_job']))
                <a data-recovery-edit class="sh-btn {{ $offer['action']==='clips' ? 'sh-btn--secondary' : 'sh-btn--primary' }}"
                   style="white-space:normal;height:auto;min-height:44px;line-height:1.45;padding:.7rem"
                   href="{{ route('progress.edit', $failurePresentation['edit_job']) }}">{{ $offer['edit'] }}</a>
            @endif
            @if(!empty($offer['short']))
                @include('pages.progress.shortfall', ['jobId'=>$failurePresentation['edit_job'] ?? $failurePresentation['known_work_job']])
            @endif
            <a href="{{ \App\Services\InterfaceLinks::route('create') }}" class="sh-btn {{ $offer ? 'sh-btn--secondary' : 'sh-btn--primary' }}">{{ __('ui.studio.failed_create_new') }}</a>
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
@php
    $audioUrl = $audioAsset?->delivery_url;
    $coverUrl = $coverAsset ? \App\Services\CardCover::url($coverAsset, 960) : null;
    $original = !($reelWatermarkPaid ?? false) && $reel?->generation_job_id
        ? $clip->generationJobs()->find($reel->generation_job_id)?->retry_request['input'] ?? []
        : [];
    $originalTemplate = $reel?->metadata['template'] ?? $original['template'] ?? null;
    $priorReel = $reel && isset($clip->ai_metadata['kept_words']) && $audioAsset && ($reel->metadata['audio_asset_id'] ?? null) !== $audioAsset->id;
    $reelUrl = $priorReel ? null : $reel?->delivery_url;
    $reelPending = $reelJob && in_array($reelJob->status, ['pending', 'running']);
    $reelPrice = $pricing['credit_cost_reel'] === 0 ? __('ui.pricing_live.free') : \App\Services\ArabicCount::label('ui.pricing_live.credits', ['credits' => $pricing['credit_cost_reel']]);
    $makeReelLabel = __('ui.song_studio.make_reel', ['price' => $reelPrice]);
    $songLength = !$clip->isNarration() && $audioAsset?->type === 'song_audio' ? app(\App\Services\SongLengthResolver::class)->forAudio($audioAsset) : null;
    $seconds = (int) round($audioAsset?->duration_seconds ?? 0);
    $durationLabel = $songLength
        ? (($clip->ai_metadata['owner_seconds'] ?? 0) === 300 ? __('music_lab.five') : __('ui.song_studio.lengths.'.$songLength))
        : ($seconds > 0 ? __('ui.song_studio.audio_time', ['minutes' => intdiv($seconds, 60), 'seconds' => sprintf('%02d', $seconds % 60)]) : null);
    $canRegenerate = !$clip->isNarration() && $audioAsset && $audioAsset->type !== 'uploaded_audio' && !$reel && !$reelPending;
    $creditLabel = fn ($cost) => $cost === null ? ''
        : ($cost === 0 ? __('ui.pricing_live.free') : \App\Services\ArabicCount::label('ui.pricing_live.credits', ['credits' => $cost]));
    $audioDownload = $clip->allow_download ? $audioAsset?->download_url : null;
    $reelDownload = $clip->allow_download ? $reel?->download_url : null;
    $sendAsset = $clip->allow_download ? ($reel ?: $audioAsset) : null;
    $sendExtension = $reel ? 'mp4' : ($sendAsset?->mime_type === 'audio/wav' ? 'wav' : 'mp3');
@endphp
<div class="song-studio-grid" id="studio-main-asset">
    @include('pages.studio.partials.studio-player')
    <div>
        @if($audioAsset && \App\Services\OwnerSongs::enabled(auth()->user(), \App\Services\OwnerSongs::FIX))
            @include('pages.studio.partials.line-fix')
        @endif
        @if($priorReel)
            <details><summary class="sh-btn">{{ __('studio_design.reel_format') }}</summary>
                <video controls playsinline preload="none" style="width:100%" src="{{ $reel->delivery_url }}"></video>
            </details>
        @endif
        <div class="studio-badges">
            @if(isset($clip->ai_metadata['owner_pronounce']) && \App\Services\OwnerSongs::enabled(auth()->user()))
                <span class="studio-badge">{{ __('song_edit.'.($clip->ai_metadata['owner_pronounce'] ? 'on' : 'off')) }}</span>
            @endif
            @if($clip->status === 'ready')<span class="studio-badge studio-badge--ready">{{ __('studio_design.ready') }}</span>@endif
        </div>
        <div class="song-studio-identity">
            <h1 class="studio-hero__title{{ ($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true)) ? ' sh-song-text' : '' }}"@if(($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true))) lang="{{ str_replace('_', '-', $clip->language) }}"@endif dir="auto">{{ $displayTitle }}</h1>
            <button type="button" class="sh-btn sh-btn--ghost sh-btn--sm" data-song-edit aria-controls="song-title-form" aria-expanded="{{ $errors->has('title') ? 'true' : 'false' }}" aria-label="{{ __('ui.song_studio.rename') }}">@include('pages.studio.partials.icon', ['icon' => 'pencil'])</button>
        </div>
        <form id="song-title-form" method="POST" action="{{ route('studio.rename', $clip) }}" data-song-rename @if(!$errors->has('title')) hidden @endif>
            @csrf
            @method('PATCH')
            <label class="sh-label" for="song-title">{{ __('ui.studio.clip_name_label') }}</label>
            <input class="sh-input{{ ($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true)) ? ' sh-song-text' : '' }}"@if(($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true))) lang="{{ str_replace('_', '-', $clip->language) }}"@endif id="song-title" name="title" maxlength="200" required value="{{ old('title', $clip->title) }}">
            @error('title')<p class="sh-field-error">{{ $message }}</p>@enderror
            <button class="sh-btn sh-btn--ghost" type="submit">{{ __('ui.studio.save_name') }}</button>
        </form>
        <ul class="studio-detail-labels">
            <li>{{ $langLabel }}</li>
            @if($typeLabel !== __('ui.media_display.song')) <li>{{ $typeLabel }}</li> @endif
            @if($durationLabel) <li>{{ $durationLabel }}</li> @endif
            @if($songStyle) <li>{{ $songStyle }}</li> @endif
            @if($songVoice) <li>{{ $songVoice }}</li> @endif
            @if($clip->created_at) <li>{{ \App\Services\InterfaceFormat::date($clip->created_at, 'M j, Y') }}</li> @endif
        </ul>
        <div class="song-studio-actions">
            @if($reelPending)
                <p role="status">{{ __('ui.studio.creating_reel') }} <a href="{{ route('progress.show', $reelJob) }}">{{ __('ui.progress.view') }}</a></p>
            @elseif(!$reel && $reelJob?->status === 'failed')
                <p class="sh-text-muted">{{ __('ui.errors.error_render_failed') }}</p>
            @endif
            <section aria-labelledby="studio-next-title" data-credit-owner="{{ hash('sha256', auth()->id().'|'.$clip->id) }}">
                <h2 id="studio-next-title">{{ __($reel && !$reelPending ? 'reel_photo.done' : 'reel_photo.next') }}</h2>
                <div class="studio-next">
                    @if(!$reelPending && $audioAsset)
                        <a href="#studio-reel-creation" class="studio-next-action" data-open-reel aria-label="{{ $makeReelLabel }}">
                            @include('pages.studio.partials.icon', ['icon' => 'video']) {{ __('reel_photo.make') }}
                        </a>
                    @endif
                    @if($songLength === 60 && $reuseCost !== null && app(\App\Services\AdminSettingsService::class)->threeMinuteAllowed($clip->language === 'fa' ? 'fa_af' : $clip->language))
                        <form method="POST" action="{{ route('studio.reuse-lyrics', $clip) }}">
                            @csrf
                            <button name="full_song" value="1" class="studio-next-action">@include('pages.studio.partials.icon', ['icon' => 'plus']) {{ __('checkout.make_full') }}</button>
                        </form>
                    @endif
                    <a href="#studio-cover" class="studio-next-action" data-open-cover data-change-kind="studio-cover" data-charge="{{ $freeRetry ? 0 : $coverNewCost }}">
                        @include('pages.studio.partials.icon', ['icon' => 'picture']) {{ __('reel_photo.cover') }}
                    </a>
                    @if($sendAsset)
                        <button type="button" class="studio-next-action" data-send-file="{{ $sendAsset->delivery_url }}" data-send-fallback data-filename="{{ $displayTitle }}.{{ $sendExtension }}" data-mime="{{ $sendAsset->mime_type ?? ($reel ? 'video/mp4' : 'audio/mpeg') }}" data-ready-label="{{ __('ui.song_studio.send_ready') }}">@include('pages.studio.partials.icon', ['icon' => 'upload']) {{ __('reel_photo.share') }}</button>
                    @endif
                </div>
            </section>
            <div class="studio-secondary-actions">
                @if($reelDownload)
                    <a href="{{ $reelDownload }}" class="sh-btn sh-btn--primary" download data-download-reel>{{ __('studio_design.download_video') }}</a>
                @endif
                @if($audioDownload)
                    <a href="{{ $audioDownload }}" class="sh-btn sh-btn--ghost" download>{{ $clip->isNarration() || $audioAsset->mime_type === 'audio/wav' ? __('ui.common.download') : __('ui.song_studio.download_song') }}</a>
                @endif
            </div>
            @if($reel && !$reelPending && $audioAsset)
                @if($inShowcase && $clip->visibility === 'public' && $clip->slug)
                    @php $playerLink = \App\Services\InterfaceLinks::route('player.show', $clip->slug); @endphp
                    <div class="studio-secondary-actions">
                        <a class="sh-btn sh-btn--ghost" href="https://wa.me/?text={{ rawurlencode($playerLink) }}" target="_blank" rel="noopener noreferrer">WhatsApp</a>
                        <button class="sh-btn sh-btn--ghost" type="button" data-copy-player="{{ $playerLink }}" data-copied="{{ __('ui.player_javascript.copied') }}">{{ __('ui.dialog_messages.copy_link') }}</button>
                    </div>
                @endif
                @unless($reelWatermarkPaid)
                    <div class="reel-invite">
                        {{ __('reel_photo.gentle') }}
                        <button type="button" class="sh-btn sh-btn--ghost" data-clean-download data-template="{{ $originalTemplate }}"
                            data-first="{{ $original['opening_line_1'] ?? '' }}" data-second="{{ $original['opening_line_2'] ?? '' }}">{{ __('offer.packs') }}</button>
                    </div>
                @endunless
            @endif
                @if(!$clip->isNarration() && $clip->status === 'ready' && $audioAsset?->type === 'song_audio')
                    @include('pages.studio.partials.another-song', ['song' => $clip, 'available' => $coverSpendable])
                @endif
            @if($reel && !$reelPending)
                <details class="reel-menu">
                    <summary>{{ __('reel_photo.menu') }} ···</summary>
                    <form method="POST" action="{{ route('studio.reel.delete', $clip) }}" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, this.dataset.confirm);" data-confirm="{{ __('ui.studio.delete_reel_confirm') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="sh-btn sh-btn--ghost sh-btn--sm studio-cover-delete-btn">
                            {{ __('ui.studio.delete_reel_btn') }}
                        </button>
                    </form>
                </details>
            @endif
            @if($sendAsset)<p role="alert" data-send-error hidden>{{ __('ui.song_studio.send_failed') }}</p>@endif
        </div>
        @if($clip->moderation_status === 'hidden')
            <p role="status">{{ __('publication.removed') }}</p>
        @endif
        @php
            $retention = app(\App\Services\FileRetention::class);
            $deadline = $retention->availableUntil($clip);
        @endphp
        @if($deadline && !$clip->file_expiry_started_at && $retention->options()['enabled'] && !$retention->protectedOwner($clip->user))
            @php $days = max(0, (int) ceil(now()->diffInDays($deadline, false))); @endphp
            <div class="sh-card studio-saving-card"><div class="sh-card__body">
                <p>{{ trans_choice('studio_design.private_countdown', $days, ['days' => $days]) }}</p>
            </div></div>
        @endif
    </div>
</div>
<div class="song-studio-below">
    @if($audioAsset?->type === 'song_audio')
        @php
            $tagLanguage = [
                'ps' => 'Pashto', 'fa' => 'Dari', 'fa_af' => 'Dari', 'fa_ir' => 'Farsi',
                'ur' => 'Urdu', 'ar' => 'Arabic', 'hi' => 'Hindi', 'en' => 'English',
                'es' => 'Spanish', 'pt' => 'Portuguese', 'fr' => 'French', 'de' => 'German',
                'ja' => 'Japanese', 'ko' => 'Korean',
            ][$clip->language] ?? null;
        @endphp
        <section class="studio-post-section" aria-labelledby="studio-post-heading">
            <h2 id="studio-post-heading">{{ __('studio_design.ready_to_post') }}</h2>
            <div class="sh-card studio-caption-card"><div class="sh-card__body">
                <div data-studio-caption data-ph-sensitive>
                    <p class="studio-caption-title sh-song-text" lang="{{ str_replace('_', '-', $clip->language) }}" dir="auto">{{ $displayTitle }}</p>
                    <p>{{ $clip->isNarration() ? __('narration.name').' · shrang.com' : __('studio_design.caption') }}</p>
                    <p class="studio-caption-tags" dir="ltr">#{{ in_array(app()->getLocale(), ['fa', 'fa-ir'], true) ? __('ui.home.brand') : 'Shrang' }}{{ $clip->isNarration() ? ' #Narration' : ($tagLanguage ? ' #'.$tagLanguage.'Music' : ' #Music') }}</p>
                </div>
                <div class="studio-caption-actions">
                    @if($reel)
                        <ul class="studio-detail-labels">
                            <li>{{ __('studio_design.vertical') }}</li>
                            <li>{{ __('studio_design.fits') }}</li>
                        </ul>
                    @endif
                    <button class="sh-btn sh-btn--ghost" type="button" data-copy-caption data-copied-label="{{ __('ui.player_javascript.copied') }}">{{ __('studio_design.copy_caption') }}</button>
                    <span class="studio-caption-status" role="status" data-caption-status></span>
                </div>
            </div></div>
        </section>
    @endif
    <h2>{{ __($clip->isNarration() ? 'ui.song_studio.more' : 'studio_design.make_more') }}</h2>
    <div class="song-studio-change-cards">
        @if($reel)
            @include('pages.studio.partials.change-card', [
                'panel' => 'studio-reel-creation', 'title' => __('studio_design.new_reel_style'), 'icon' => 'video',
                'description' => __('ui.song_studio.reel_options'), 'price' => $reelPrice,
            ])
        @endif
        @include('pages.studio.partials.change-card', [
            'charge' => $freeRetry ? 0 : $coverNewCost, 'panel' => 'studio-cover', 'title' => __('ui.covers.new_cover'), 'icon' => 'picture',
            'description' => __('ui.song_studio.cover_options'),
            'price' => $creditLabel($freeRetry ? 0 : $coverNewCost),
        ])
        @if($canRegenerate)
            @include('pages.studio.partials.change-card', [
                'charge' => $regenerationCost, 'panel' => 'studio-audio-regenerate', 'title' => __('ui.song_studio.new_version'), 'icon' => 'refresh',
                'description' => __('ui.song_studio.version_options'), 'price' => $creditLabel($regenerationCost),
            ])
        @endif
        @if(!$clip->isNarration() && $reuseCost !== null)
            <form id="studio-reuse-lyrics" hidden method="POST" action="{{ route('studio.reuse-lyrics', $clip) }}">@csrf</form>
            @include('pages.studio.partials.change-card', [
                'title' => __('studio_design.reuse_title'), 'icon' => 'plus',
                'description' => __('studio_design.reuse_description'),
                'price' => '',
            ])
        @endif
    </div>
    @include('pages.studio.partials.covers')
@if($audioAsset)
    @php
        $cheapest = ($reelWatermarkPaid ?? false) ? null : \App\Models\CreditPackage::where('is_active', true)->orderBy('price_cents')->first();
        $brandingOffer = $cheapest ? __('reel_photo.offer', [
            'price' => \App\Services\InterfaceFormat::price($cheapest->price_cents, $cheapest->currency),
        ]) : null;
    @endphp
    @include('pages.studio.partials.reel-upgrade')
@endif
@if($audioAsset)
<dialog aria-labelledby="reel-builder-title" class="studio-reel-card" id="studio-reel-creation" data-change-panel
    @if(!session('reel_video_selected') && !$errors->has('reel') && !$errors->hasAny(\App\Services\Reels\ReelHeader::FIELDS) && !$errors->has('video_file') && !$errors->has(\App\Services\Reels\ReelWatermark::CHOICE) && !$errors->has(\App\Services\Reels\ReelWatermark::NAME)) hidden @endif>
    <div class="sh-card__body">
        <header class="reel-top">
            <h2 id="reel-builder-title">{{ __('reel_photo.make') }}</h2>
            <button type="button" data-close-reel aria-label="{{ __('ui.common.close') }}" autofocus>×</button>
        </header>
        @if($reel && $coverAsset?->updated_at?->gt($reel->created_at))
            <p>{{ __('ui.song_studio.cover_changed') }}</p>
        @endif
        <p class="sh-text-muted" data-reel-price>{{ $reelDailyLimit === null ? __('ui.pricing_live.reels_unlimited') : \App\Services\ArabicCount::label('ui.pricing_live.daily', ['limit' => $reelDailyLimit]) }}</p>
        @if(isset($reelJob) && $reelJob && in_array($reelJob->status, ['pending', 'running']))
            <div class="sh-notice sh-notice--info studio-notice">{{ __('ui.progress.processing') }} <a href="{{ route('progress.show', $reelJob) }}">{{ __('ui.progress.view') }}</a></div>
        @else
            @if(!$coverAsset)
                <div class="sh-notice sh-notice--info studio-notice studio-reel-no-cover">{{ __('ui.studio.no_cover_notice') }}</div>
            @endif
            @include('pages.studio.partials.reel-steps')
            <div data-video-tools id="reel-upload" @unless($errors->has('video_file')) hidden @endunless>
@if($uploadedVideoEnabled)
<h3 tabindex="-1">{{ __('ui.song_studio.use_video') }}</h3>
<div class="sh-card studio-video-card studio-video-card--upload-zone" id="studio-video">
    <div class="sh-card__body">
        <p class="studio-video-help">{{ __($clip->isNarration() ? 'narration.video' : 'ui.studio.reel_uses_song_audio') }}</p>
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
                                <span class="studio-video-upload-icon">@include('pages.studio.partials.icon', ['icon' => 'upload'])</span>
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
                    <span class="studio-video-upload-icon">@include('pages.studio.partials.icon', ['icon' => 'upload'])</span>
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
            </div>
        @endif
    </div>
</dialog>
@endif
@if($canRegenerate)
{{-- AUDIO REGENERATION --}}
<div class="sh-card studio-audio-regenerate-card" id="studio-audio-regenerate" data-change-panel @if(!$errors->has('credits') && !$errors->has('accept_legal') && !$errors->has('lyrics') && !$errors->has('voice') && !$errors->has('style') && !$errors->has('creative_direction')) hidden @endif>
    <div class="sh-card__header studio-section-header">
        <span class="studio-section-title">
            <svg class="studio-section-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="17" height="17"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
            {{ __('ui.song_studio.new_version') }}
        </span>
    </div>
    <div class="sh-card__body">
        @if(isset($audioJob) && $audioJob)
            <div class="sh-notice sh-notice--info studio-notice">{{ __('ui.progress.processing') }} <a href="{{ route('progress.show', $audioJob) }}">{{ __('ui.progress.view') }}</a></div>
        @else
            <p class="studio-video-help" style="margin-top:0;">{{ __('pages.studio.regen_help') }}</p>

            @php
                $styleOptions = [
                    'ps' => array_slice(app(\App\Services\PromptService::class)->pashtoOptions(), 1),
                    'fa' => ['classical_persian'=>__('ui.music_style_labels.classical_persian'),'afghan_folk'=>__('ui.music_style_labels.afghan_folk'),'ghazal'=>__('ui.music_style_labels.ghazal'),'pop'=>__('ui.music_style_labels.modern_pop'),'romantic'=>__('ui.music_style_labels.romantic'),'sad'=>__('ui.music_style_labels.sad_and_reflective')],
                    'ur' => ['ghazal'=>__('ui.music_style_labels.ghazal'),'qawwali'=>__('ui.music_style_labels.qawwali'),'classical'=>__('ui.music_style_labels.classical'),'romantic'=>__('ui.music_style_labels.romantic'),'sad'=>__('ui.covers.moods.sad'),'pop'=>__('ui.music_style_labels.modern_pop')],
                    'ar' => ['arabic_classical'=>__('ui.music_style_labels.arabic_classical'),'khaleeji'=>__('ui.music_style_labels.khaleeji'),'romantic'=>__('ui.music_style_labels.romantic'),'sad'=>__('ui.covers.moods.sad'),'pop'=>__('ui.music_style_labels.modern_pop')],
                    'hi' => ['bollywood'=>__('ui.music_style_labels.bollywood'),'classical'=>__('ui.music_style_labels.hindustani_classical'),'folk'=>__('ui.music_style_labels.indian_folk'),'romantic'=>__('ui.music_style_labels.romantic'),'sad'=>__('ui.music_style_labels.sad_and_emotional'),'devotional'=>__('ui.music_style_labels.devotional')],
                    'en' => ['pop'=>__('ui.music_style_labels.pop'),'folk'=>__('ui.music_style_labels.folk'),'rnb'=>__('ui.music_style_labels.r_b_soul'),'cinematic'=>__('ui.create.mood_cinematic'),'acoustic'=>__('ui.music_style_labels.acoustic'),'sad'=>__('ui.music_style_labels.sad_and_emotional')],
                ];
                $currentStyleOptions = $styleOptions[$clip->language] ?? $styleOptions['en'];
                if ($clip->language !== 'ps' && $audioAsset->type === 'song_audio' && \App\Services\PromptService::canRecite(auth()->user(), $clip->language)) {
                    $currentStyleOptions['recitation'] = __('ui.music_style_labels.ps_recitation');
                } else {
                    unset($currentStyleOptions['recitation']);
                }
            @endphp

            @if(isset($currentStyleOptions['recitation']))
                <script type="module">
                    const form = document.getElementById('audio-regeneration-form');
                    let prior;
                    function syncVoices() {
                        const spoken = form.elements.style.value === 'recitation';
                        if (spoken) prior ??= form.elements.voice.value;
                        for (const input of form.querySelectorAll('[name="voice"]')) {
                            input.disabled = spoken && !['male', 'female'].includes(input.value);
                            input.closest('label').style.display = input.disabled ? 'none' : '';
                        }
                        if (spoken && !['male', 'female'].includes(form.elements.voice.value)) form.elements.voice.value = 'male';
                        if (!spoken && prior) { form.elements.voice.value = prior; prior = null; }
                    }
                    form.querySelectorAll('[name="style"]').forEach(input => input.addEventListener('change', syncVoices));
                    syncVoices();
                </script>
            @endif
            <form id="audio-regeneration-form" method="POST" action="{{ route('studio.audio.regenerate', $clip) }}"
                  data-regeneration-cost="{{ $regenerationCost }}"
                  data-spendable-balance="{{ $regenerationSpendable }}">
                @csrf
                <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                <div class="sh-field" style="margin-bottom:0.75rem;">
                    <label class="sh-label studio-regen-lyrics-label">{{ __('ui.studio.regen_lyrics_label') }}</label>
                    <textarea name="lyrics" class="sh-textarea {{ $isRtl ? 'sh-textarea--rtl' : 'sh-textarea--ltr' }}{{ ($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true)) ? ' sh-song-text' : '' }}"@if(($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true))) lang="{{ str_replace('_', '-', $clip->language) }}"@endif dir="{{ $isRtl ? 'rtl' : 'ltr' }}" rows="6">{{ old('lyrics', $clip->lyrics_input) }}</textarea>
                </div>


                <div class="studio-cover-grid">
                    <div class="sh-field">
                        <label class="sh-label">{{ __('ui.studio.music_style_label') }}</label>
                        <div class="sh-radio-group sh-radio-group--pills">
                            <label class="sh-radio">
                                <input type="radio" name="style" value="" checked>
                                <span>{{ $clip->language === 'ps' ? __('ui.music_style_labels.ps_automatic') : __('ui.studio.keep_flexible') }}</span>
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
                            && $songLength === 180
                            && ! app(\App\Services\AdminSettingsService::class)->threeMinuteAllowed((string) $clip->language);
                    @endphp
                    <button data-charge="{{ $regenerationCost }}" id="audio-regeneration-open" @disabled($regenerationCost===null || $threeMinuteRestricted) type="button" class="sh-btn sh-btn--primary sh-btn--sm" onclick="studioOpenRegenerationDialog()">{{ __('ui.studio.start_regen') }} @if($regenerationCost!==null) · {{ $regenerationCost===0 ? __('ui.pricing_live.free') : \App\Services\ArabicCount::label('ui.pricing_live.credits', ['credits'=>$regenerationCost]) }} @endif</button>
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
                        <p id="audio-regeneration-dialog-description" class="studio-dialog__text">@if(app()->isLocale('ar')){{ \App\Services\ArabicCount::label('counts.studio_regeneration_cost', ['cost' => $regenerationCost, 'balance' => $regenerationSpendable]) }}@else{{ __('ui.studio_text_labels.regenerating_this_audio_requires') }} {{ $regenerationCost }} {{ __('ui.studio_text_labels.credits_you_currently_have') }} {{ $regenerationSpendable }} {{ __('ui.studio_text_labels.credits') }}@endif</p>
                        <p class="studio-dialog__text">{{ __('ui.studio_text_labels.add_credits_to_continue_creating_music') }}</p>
                    @endif

                    <dl class="studio-dialog__credit-summary">
                        <div><dt>{{ __('ui.studio_text_labels.cost') }}</dt><dd>{{ \App\Services\ArabicCount::points($regenerationCost, 'ui.home.credits_word') }}</dd></div>
                        <div><dt>{{ __('ui.credits.balance') }}</dt><dd>{{ \App\Services\ArabicCount::points($regenerationSpendable, 'ui.home.credits_word') }}</dd></div>
                    </dl>

                    <div class="studio-dialog__actions">
                        @if($regenerationSpendable >= $regenerationCost)
                            <x-legal-acceptance form="audio-regeneration-form" :action="__('ui.studio.regenerate_audio')" />
                            <button type="submit" form="audio-regeneration-form" class="sh-btn sh-btn--primary">{{ __('ui.studio.regenerate_audio') }}</button>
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
    @if($clip->lyrics_input && $audioAsset?->type !== 'bed_audio')
        <details id="studio-lyrics" class="sh-card" open>
            <summary>{{ __($clip->isNarration() ? 'narration.body' : 'ui.studio.lyrics_heading') }}</summary>
            <div class="studio-lyrics{{ ($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true)) ? ' sh-song-text' : '' }}"@if(($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true))) lang="{{ str_replace('_', '-', $clip->language) }}"@endif dir="auto" data-song-lyrics>{{ $clip->lyrics_input }}</div>
            <button type="button" class="sh-btn sh-btn--ghost" data-copy-lyrics>{{ __($clip->isNarration() ? 'ui.player.copy' : 'ui.song_studio.copy_lyrics') }}</button>
            <span role="status" data-lyrics-copied hidden>{{ __('ui.common.copied') }}</span>
        </details>
    @endif
    @if($canSetAdminSongVisibility ?? false)
        @include('components.internal-visibility')
    @endif
    <details class="sh-card">
        <summary>{{ __('ui.song_studio.more') }}</summary>
        <form method="POST" action="{{ route('studio.delete', $clip) }}" data-confirm-message="{{ __('ui.studio.delete_clip_confirm') }}" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, this.dataset.confirmMessage);">
            @csrf
            @method('DELETE')
            <button type="submit" class="sh-btn sh-btn--danger">{{ __($clip->isNarration() ? 'narration.delete' : 'ui.song_studio.delete') }}</button>
        </form>
    </details>
</div>
@endif
</div>
<script>
(function () {
    var MAX_MB = @js(app(\App\Services\UploadPolicy::class)->videoMaxMb());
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


</script>
<script>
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
@endsection
