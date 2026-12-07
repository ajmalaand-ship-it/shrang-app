@php
    $watermarkService = \App\Services\Reels\ReelWatermark::class;
    $available = $reelWatermarkPaid ?? false;
    $selection = $available ? old($watermarkService::CHOICE, $reelWatermarkDefaults[$watermarkService::CHOICE]) : 'brand';
@endphp
<fieldset class="studio-reel-watermark sh-field" @disabled(!$available)>
    <legend class="sh-label">{{ __('ui.song_studio.reel_name') }}</legend>
    <div class="sh-radio-group">
        @foreach($watermarkService::OPTIONS as $value => $label)
            <label class="sh-radio">
                <input type="radio" name="{{ $watermarkService::CHOICE }}" value="{{ $value }}" @checked($selection === $value)>
                {{ \App\Services\InterfaceFormat::named('ui.reel_name_labels.'.$value, $label) }}
            </label>
        @endforeach
    </div>
    @if($available)
        <label class="sh-label studio-reel-watermark-name">
            {{ __('ui.studio_text_labels.my_name') }}
            <input class="sh-input" type="text" name="{{ $watermarkService::NAME }}" maxlength="30" dir="auto"
                value="{{ old($watermarkService::NAME, $reelWatermarkDefaults[$watermarkService::NAME]) }}">
        </label>
        @error($watermarkService::CHOICE)<p class="sh-notice sh-notice--warning" role="alert">{{ $message }}</p>@enderror
        @error($watermarkService::NAME)<p class="sh-notice sh-notice--warning" role="alert">{{ $message }}</p>@enderror
    @endif
</fieldset>
@if(!$available)
    <p class="studio-video-help"><a href="{{ \App\Services\InterfaceLinks::route('pricing') }}">{{ __('ui.song_studio.reel_name_purchase') }}</a></p>
@endif
