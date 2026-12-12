@php
    $watermarkService = \App\Services\Reels\ReelWatermark::class;
    $available = $reelWatermarkPaid ?? false;
    $selection = $available ? old($watermarkService::CHOICE, $reelWatermarkDefaults[$watermarkService::CHOICE]) : 'brand';
@endphp
@if(!$available)
    <div class="studio-badge-choice">
        <span>✓ {{ __('reel_photo.with_badge') }}</span>
        <button type="button" class="sh-btn sh-btn--ghost" data-clean-reel>{{ __('reel_photo.without_badge') }}</button>
    </div>
@else
    <fieldset class="studio-reel-watermark sh-field">
        <legend class="sh-label">{{ __('ui.song_studio.reel_name') }}</legend>
        <input type="hidden" name="{{ $watermarkService::CHOICE }}" value="clean">
        <div class="sh-radio-group">
            <label class="sh-radio">
                <input type="checkbox" role="switch" name="{{ $watermarkService::CHOICE }}" value="brand" @checked($selection === 'brand')>
                {{ __('reel_photo.show_badge') }}
            </label>
            <label class="sh-radio">
                <input type="checkbox" name="{{ $watermarkService::CHOICE }}" value="name" @checked($selection === 'name')>
                {{ __('ui.studio_text_labels.my_name') }}
            </label>
        </div>
        <label class="sh-label studio-reel-watermark-name">
            {{ __('ui.studio_text_labels.my_name') }}
            <input class="sh-input" type="text" name="{{ $watermarkService::NAME }}" maxlength="30" dir="auto"
                value="{{ old($watermarkService::NAME, $reelWatermarkDefaults[$watermarkService::NAME]) }}">
        </label>
        @error($watermarkService::CHOICE)<p class="sh-notice sh-notice--warning" role="alert">{{ $message }}</p>@enderror
        @error($watermarkService::NAME)<p class="sh-notice sh-notice--warning" role="alert">{{ $message }}</p>@enderror
    </fieldset>
@endif
