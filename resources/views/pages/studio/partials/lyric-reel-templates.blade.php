@foreach($lyricTemplates as $template => $label)
    @php
        $special = isset(\App\Services\Reels\ReelScenes::PRICES[$template]);
        $price = $special ? \App\Services\Reels\ReelScenes::price($template) : $pricing['credit_cost_reel'];
        $quote = $special && $coverAsset
            ? \App\Services\Reels\ReelScenes::quote($clip, $template, $coverAsset->id, $audioAsset->id) : [];
        $cost = $quote['scene_quote'] ?? $price;
        $saved = $special && !$cost && $template !== 'music_video';
        $reuse = $template === 'music_video' ? ($quote['scene_parts'] ?? []) : [];
    @endphp
    <label @if(($newStudio ?? false) && $special) data-premium hidden @endif data-cost="{{ $cost }}" data-price="{{ $creditLabel($cost) }}"
        @if($saved) data-new-cost="{{ $price }}" data-new-price="{{ $creditLabel($price) }}" data-new-label="{{ __('scenes.new_'.$template) }}" @endif
        class="sh-radio studio-reel-option" data-reel-template="{{ $template }}">
        <input type="radio" name="template" value="{{ $template }}" @checked(!($special && $awaitingScenes) && !$videoSelected && old('template', array_key_first($lyricTemplates)) === $template) @disabled($special && $awaitingScenes)>
        <span class="studio-reel-tile" aria-hidden="true">
            @if(($newStudio ?? false) && $special)
                <video muted loop playsinline preload="none" data-sample="{{ route('studio.sample', [$clip,$template]) }}"></video>
            @else
            <img class="studio-reel-tile__cover" src="{{ $previewCover }}" @if(isset($coverAsset)) srcset="{{ $previewCover }} 480w, {{ $coverUrl }} 960w" sizes="108px" @endif alt="" width="108" height="192" loading="lazy">
            @if(in_array($template, ['full_picture', 'vinyl_spin', 'now_playing', 'photo_card'], true))
                <img class="studio-reel-tile__art" src="{{ $previewCover }}" @if(isset($coverAsset)) srcset="{{ $previewCover }} 480w, {{ $coverUrl }} 960w" sizes="108px" @endif alt="" width="72" height="72" loading="lazy">
            @endif
            <span class="studio-reel-tile__text sh-song-text" lang="{{ $previewLang }}" dir="{{ $previewDirection }}">
                <strong>{{ $displayTitle }}</strong>
                @if($previewLine !== '')<span>{{ $previewLine }}</span>@endif
            </span>
            @endif
            <span class="studio-reel-tile__check"></span>
        </span>
        <span class="studio-reel-tile__name">{{ $special ? $label : (isset(\App\Services\Reels\ReelTemplates::PHOTO[$template]) ? __('reel_photo.'.$template) : \App\Services\InterfaceFormat::named('ui.reel_template_labels.'.$template, $label)) }} · {{ $creditLabel($cost) }}
            @if(($newStudio ?? false) && $special)
                @if($cost < $price)<s>{{ $creditLabel($price) }}</s>@endif
                <small>{{ $template === 'youtube_video' ? __('scenes.wide_description') : __('workspace.'.$template) }}</small>
            @endif
            @if($reuse)
                <small style="display:block">{{ __('scenes.'.(count($reuse) === 2 ? 'reuse_both' : (isset($reuse['story_reel']) ? 'only_clip' : 'only_pictures'))) }}</small>
            @endif
        </span>
    </label>
@endforeach
