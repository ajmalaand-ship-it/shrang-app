@php
    $mark = \App\Services\Reels\ReelWatermark::class;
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
        <div class="sh-radio-group studio-reel-style studio-reel-style--cards">
            @include('pages.studio.partials.lyric-reel-templates')
            @if($uploadedVideoEnabled && $uploadedVideo)
                <label class="sh-radio studio-reel-option" data-video-card aria-controls="reel-upload" data-reel-template="uploaded_video_basic">
                    <input type="radio" name="template" value="uploaded_video_basic" @checked(session('reel_video_selected') || old('source') === 'uploaded_video' || empty($lyricTemplates))>
                    <span class="studio-reel-tile">
                        <video src="{{ $uploadedVideo->delivery_url }}" muted playsinline preload="metadata" loop></video>
                        <span class="studio-reel-tile__check"></span>
                    </span>
                    <span class="studio-reel-tile__name">{{ __('ui.song_studio.use_video') }}</span>
                </label>
            @elseif($uploadedVideoEnabled)
                <button type="button" class="sh-radio studio-reel-option" data-video-card aria-controls="reel-upload" aria-expanded="false">
                    <span class="studio-reel-tile reel-upload-tile">
                        @include('pages.studio.partials.icon', ['icon' => 'upload'])
                    </span>
                    <span class="studio-reel-tile__name">{{ __('ui.song_studio.use_video') }}</span>
                </button>
            @endif
        </div>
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
        <button type="submit" class="sh-btn sh-btn--primary" hidden>{{ __('reel_photo.submit') }} · {{ $reelPrice }}</button>
    </div>
</form>
