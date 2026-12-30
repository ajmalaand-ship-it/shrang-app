@php
    // Prepare inert samples for the first cover. Submission still requires a ready cover.
    $awaitingScenes = !$coverAsset && ($newStudio ?? false) && auth()->user()->isAdmin()
        && $audioAsset->type === 'song_audio' && ($automaticPending || $songCoverState['current']);
    if ($awaitingScenes) {
        $lyricTemplates += \App\Services\Reels\ReelScenes::styles($clip, true, app(\App\Services\AdminSettingsService::class));
    }
    $previewCover = isset($coverAsset) ? \App\Services\CardCover::url($coverAsset, 480) : ($coverUrl ?? asset('images/default-reel-bg.png'));
    $previewLine = \App\Services\Reels\ReelTemplates::hasLyrics($clip, $audioAsset)
        ? (\App\Services\Reels\LyricTiming::lines(\App\Services\Reels\ClipLyricTiming::lyrics($clip))[0]['text'] ?? '') : '';
    if (($newStudio ?? false) && trim($previewLine) === trim($displayTitle)) {
        $previewLine = '';
    }
    $previewLang = str_replace('_', '-', $clip->language);
    $previewDirection = \App\Services\Reels\LyricTiming::direction((string) $clip->language);
@endphp
@php
    $mark = \App\Services\Reels\ReelWatermark::class;
    $videoSelected = $uploadedVideoEnabled && $uploadedVideo && (session('reel_video_selected') || old('source') === 'uploaded_video' || empty($lyricTemplates));
    $paid = $reelWatermarkPaid ?? false;
    $step = $errors->hasAny([$mark::CHOICE, $mark::NAME]) ? 3 : ($errors->hasAny(\App\Services\Reels\ReelHeader::FIELDS) ? 2 : 1);
@endphp
<form method="POST" action="{{ route('studio.reel', $clip) }}" data-reel-flow data-step="{{ $step }}">
    @csrf
    <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
    <input type="hidden" name="source" value="cover">
    <div class="reel-track">
        @foreach(['style', 'words', 'branding', 'ready'] as $stage)
            <span>{{ __('reel_photo.step_'.$stage) }}</span>
        @endforeach
    </div>
    <section data-screen="1">
        <h3>{{ __('ui.song_studio.reel_style') }}</h3>
        @if(($newStudio ?? false) && array_intersect_key($lyricTemplates,\App\Services\Reels\ReelScenes::PRICES))
            <div @if($awaitingScenes) data-await-cover hidden @endif>
            <div class="ws-tabs">
                <button type="button" data-tier="free" aria-pressed="true">{{ __('ui.pricing_live.free') }}</button>
                <button type="button" data-tier="premium" aria-pressed="false">{{ __('workspace.premium') }}</button>
            </div>
            </div>
        @endif
        <div class="sh-radio-group studio-reel-style studio-reel-style--cards">
            @if($uploadedVideoEnabled && $uploadedVideo)
                <label class="sh-radio studio-reel-option" data-video-card aria-controls="reel-upload" data-price="{{ $reelPrice }}" data-cost="{{ $pricing['credit_cost_reel'] }}" data-reel-template="uploaded_video_basic">
                    <input type="radio" name="template" value="uploaded_video_basic" @checked($videoSelected)>
                    <span class="studio-reel-tile">
                        @if($newStudio ?? false)
                            <img src="{{ $previewCover }}" alt="" class="studio-reel-tile__cover">
                            <span class="studio-reel-tile__text sh-song-text" lang="{{ $previewLang }}" dir="{{ $previewDirection }}">
                                <strong>{{ $displayTitle }}</strong>@if($previewLine !== '')<span>{{ $previewLine }}</span>@endif
                            </span>
                        @else
                            <video src="{{ $uploadedVideo->delivery_url }}" muted playsinline preload="metadata" loop></video>
                        @endif
                        <span class="studio-reel-tile__check"></span>
                    </span>
                    <span class="studio-reel-tile__name">{{ __('ui.song_studio.use_video') }} · {{ $reelPrice }}</span>
                </label>
            @elseif($uploadedVideoEnabled)
                <button type="button" class="sh-radio studio-reel-option" data-video-card aria-controls="reel-upload" aria-expanded="false">
                    <span class="studio-reel-tile reel-upload-tile">
                        @if($newStudio ?? false)
                            <img src="{{ $previewCover }}" alt="" class="studio-reel-tile__cover">
                            <span class="studio-reel-tile__text sh-song-text" lang="{{ $previewLang }}" dir="{{ $previewDirection }}">
                                <strong>{{ $displayTitle }}</strong>@if($previewLine !== '')<span>{{ $previewLine }}</span>@endif
                            </span>
                        @endif
                        @include('pages.studio.partials.icon', ['icon' => 'upload'])
                    </span>
                    <span class="studio-reel-tile__name">{{ __('ui.song_studio.use_video') }} · {{ $reelPrice }}</span>
                </button>
            @endif
            @include('pages.studio.partials.lyric-reel-templates')
        </div>
        <label data-renew hidden><input type="checkbox" name="new_scenes" value="1"> <span></span></label>
        <input type="hidden" name="scene_quote">
    </section>
    <section data-screen="2" hidden>
        <h3>{{ __('reel_photo.words') }}</h3>
        @include('pages.studio.partials.reel-opening')
        <button type="button" class="sh-btn sh-btn--ghost" data-skip>{{ __('reel_photo.skip') }}</button>
    </section>
    <section data-screen="3" hidden>
        <h3>{{ __('reel_photo.branding') }}</h3>
        @include('pages.studio.partials.reel-watermark')
    </section>
    <section data-screen="4" hidden>
        <h3>{{ __('reel_photo.ready') }}</h3>
        <div class="reel-summary" data-summary></div>
    </section>
    <div class="reel-nav">
        <button type="button" class="sh-btn sh-btn--ghost" data-prev>{{ __('ui.common.back') }}</button>
        <button type="button" class="sh-btn sh-btn--primary" data-next>{{ __('ui.common.next') }}</button>
        <button type="submit" data-original-price="{{ $reelPrice }}" data-label="{{ __('reel_photo.submit') }}" class="sh-btn sh-btn--primary" hidden>{{ __('reel_photo.submit') }} · {{ $reelPrice }}</button>
    </div>
</form>
