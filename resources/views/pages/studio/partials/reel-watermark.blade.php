@php
    $selection = $paid ? old($mark::CHOICE, $reelWatermarkDefaults[$mark::CHOICE]) : 'brand';
    $hasLogo = $paid && \Illuminate\Support\Facades\Storage::disk(config('media.private_disk'))
        ->exists(\App\Services\Reels\ReelLogo::key(auth()->id()));
    $suggestion = mb_substr(trim((string) auth()->user()->name), 0, 24);
    $name = $reelWatermarkDefaults[$mark::NAME] ?? ($mark::validName($suggestion) ? $suggestion : '');
@endphp
@unless($paid)
    @if($brandingOffer)
        <div class="reel-offer">
            <span>{{ $brandingOffer }}</span>
            <button type="button" class="sh-btn sh-btn--ghost" data-buy>{{ __('ui.create_v2.buy_credits') }}</button>
        </div>
    @endif
@endunless
<div class="reel-marks">
    @foreach(['clean', 'brand', 'name', 'logo'] as $mode)
        @php($locked = !$paid && $mode !== 'brand')
        <button type="button" data-mode="{{ $mode }}" aria-pressed="{{ $selection === $mode ? 'true' : 'false' }}" @if($locked) aria-haspopup="dialog" @endif>
            <span class="reel-corner" aria-hidden="true">
                @if($mode === 'brand')
                    <span class="reel-chip"><img src="{{ asset('favicons/shrang-mark-flat-2x.png') }}" alt="">{{ __('reel_photo.made') }} · <bdi>shrang.com</bdi></span>
                @elseif($mode === 'logo')
                    <span class="reel-chip reel-logo"><img alt="" @if($hasLogo) src="{{ route('studio.logo') }}" @else hidden @endif></span>
                @elseif($mode === 'name')
                    <span class="reel-chip" data-by="{{ __('reel_photo.by') }}" data-example="{{ $name }}"></span>
                @endif
            </span>
            {{ __('reel_photo.'.($mode === 'brand' ? 'badge' : $mode)) }} @if($locked)
                <svg class="reel-lock" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <rect x="4" y="10" width="16" height="12" rx="3"/><path d="M7 10V7a5 5 0 0 1 10 0v3"/>
                </svg>
            @endif
        </button>
    @endforeach
</div>
@if($paid)
    <input type="hidden" name="{{ $mark::CHOICE }}" value="{{ $selection }}">
    <label class="sh-label" data-name-field hidden>
        {{ __('reel_photo.name') }}
        <input class="sh-input" name="{{ $mark::NAME }}" maxlength="24" dir="auto" required
            value="{{ is_string(old($mark::NAME)) ? old($mark::NAME) : $name }}" data-warning="{{ __('reel_photo.invalid') }}">
    </label>
    <div data-logo-field hidden data-url="{{ route('studio.logo') }}" data-error="{{ __('reel_photo.logo_error') }}">
        <p>{{ __('reel_photo.logo_help') }}</p>
        <input type="file" accept="image/png,image/jpeg,image/webp" data-logo-file hidden>
        <button type="button" class="sh-btn sh-btn--secondary" data-logo-pick>
            <span @if($hasLogo) hidden @endif>{{ __('reel_photo.logo_upload') }}</span>
            <span @unless($hasLogo) hidden @endunless>{{ __('reel_photo.logo_replace') }}</span>
        </button>
        <button type="button" class="sh-btn sh-btn--ghost" data-logo-delete @unless($hasLogo) hidden @endunless>{{ __('reel_photo.logo_delete') }}</button>
        <p role="alert" data-logo-error></p>
    </div>
    @error($mark::CHOICE)<p role="alert">{{ $message }}</p>@enderror
    @error($mark::NAME)<p role="alert">{{ $message }}</p>@enderror
@endif
