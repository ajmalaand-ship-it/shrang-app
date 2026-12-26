@php
    $previewCover = isset($coverAsset) ? \App\Services\CardCover::url($coverAsset, 480) : ($coverUrl ?? asset('images/default-reel-bg.png'));
    $previewLine = \App\Services\Reels\ReelTemplates::hasLyrics($clip, $audioAsset)
        ? (\App\Services\Reels\LyricTiming::lines(\App\Services\Reels\ClipLyricTiming::lyrics($clip))[0]['text'] ?? '') : '';
    $previewLang = str_replace('_', '-', $clip->language);
    $previewDirection = \App\Services\Reels\LyricTiming::direction((string) $clip->language);
@endphp
@foreach($lyricTemplates as $template => $label)
    @php
        $special = isset(\App\Services\Reels\ReelScenes::PRICES[$template]);
        $price = $special ? \App\Services\Reels\ReelScenes::price($template) : $pricing['credit_cost_reel'];
        $saved = $special && $coverAsset && \App\Services\Reels\ReelScenes::saved($clip, $template, $coverAsset->id, $audioAsset->id);
    @endphp
    <label data-cost="{{ $saved ? 0 : $price }}" data-price="{{ $creditLabel($saved ? 0 : $price) }}"
        @if($saved) data-new-cost="{{ $price }}" data-new-price="{{ $creditLabel($price) }}" data-new-label="{{ __('scenes.new_'.$template) }}" @endif
        class="sh-radio studio-reel-option" data-reel-template="{{ $template }}">
        <input type="radio" name="template" value="{{ $template }}" @checked(!$videoSelected && old('template', array_key_first($lyricTemplates)) === $template)>
        <span class="studio-reel-tile" aria-hidden="true">
            <img class="studio-reel-tile__cover" src="{{ $previewCover }}" @if(isset($coverAsset)) srcset="{{ $previewCover }} 480w, {{ $coverUrl }} 960w" sizes="108px" @endif alt="" width="108" height="192" loading="lazy">
            @if(in_array($template, ['full_picture', 'vinyl_spin', 'now_playing', 'photo_card'], true))
                <img class="studio-reel-tile__art" src="{{ $previewCover }}" @if(isset($coverAsset)) srcset="{{ $previewCover }} 480w, {{ $coverUrl }} 960w" sizes="108px" @endif alt="" width="72" height="72" loading="lazy">
            @endif
            <span class="studio-reel-tile__text sh-song-text" lang="{{ $previewLang }}" dir="{{ $previewDirection }}">
                <strong>{{ $displayTitle }}</strong>
                @if($previewLine !== '')<span>{{ $previewLine }}</span>@endif
            </span>
            <span class="studio-reel-tile__check"></span>
        </span>
        <span class="studio-reel-tile__name">{{ $special ? $label : (isset(\App\Services\Reels\ReelTemplates::PHOTO[$template]) ? __('reel_photo.'.$template) : \App\Services\InterfaceFormat::named('ui.reel_template_labels.'.$template, $label)) }} · {{ $creditLabel($saved ? 0 : $price) }}</span>
    </label>
@endforeach
