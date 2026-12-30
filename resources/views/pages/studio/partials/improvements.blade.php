<div class="song-improvements">
        @if($editor)
        @include('pages.studio.partials.change-card', ['charge'=>0, 'panel'=>'fix-line', 'title'=>__('changes.fix'),
            'description'=>auth()->user()->isAdmin() ? __('studio_change.tap') : __('song_edit.tap'), 'price'=>$creditLabel(0), 'icon'=>'pencil'])
    @endif
    @if(isset($tools['reason']))
        <p>{{ __('changes.'.$tools['reason']) }}</p>
    @endif
    @foreach($tools['groups'] ?? [] as $group=>$choices)
        @include('pages.studio.partials.change-card', [
            'charge'=>$tools['price'], 'panel'=>'change-'.$group, 'title'=>__('changes.'.$group),
            'description'=> $group==='music' ? __('changes.warning') : implode(' · ',array_map(fn($item)=>__('changes.'.$item),$choices)),
            'price'=>$creditLabel($tools['price']), 'icon'=>'refresh'])
    @endforeach
        @if($canRegenerate)
            @include('pages.studio.partials.change-card', [
                'charge' => $regenerationCost, 'panel' => 'studio-audio-regenerate', 'title' => __($audioAsset->type === 'song_audio' ? 'song_edit.another' : 'ui.song_studio.new_version'), 'icon' => 'refresh',
                'description' => __('ui.song_studio.version_options'), 'price' => $creditLabel($regenerationCost),
            ])
        @endif
        @include('pages.studio.partials.change-card', [
            'charge' => $freeRetry ? 0 : $coverNewCost, 'panel' => 'studio-cover', 'title' => __('ui.covers.new_cover'), 'icon' => 'picture',
            'description' => __('ui.song_studio.cover_options'),
            'price' => $creditLabel($freeRetry ? 0 : $coverNewCost),
        ])
</div>
